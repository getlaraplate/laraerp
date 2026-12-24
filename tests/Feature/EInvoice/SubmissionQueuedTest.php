<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Laraplate\ERP\Casts\EInvoiceSubmissionStatus;
use Laraplate\ERP\Casts\InvoiceDirection;
use Laraplate\ERP\Casts\InvoiceType;
use Laraplate\ERP\Contracts\EInvoiceProvider;
use Laraplate\ERP\Data\EInvoice\EInvoicePayload;
use Laraplate\ERP\Data\EInvoice\EInvoiceSubmissionResult;
use Laraplate\ERP\Jobs\SubmitEInvoiceJob;
use Laraplate\ERP\Models\Company;
use Laraplate\ERP\Models\EInvoiceSubmission;
use Laraplate\ERP\Models\Invoice;
use Laraplate\ERP\Models\Party;
use Laraplate\ERP\Services\EInvoice\EInvoiceSubmissionService;

uses(RefreshDatabase::class);

function queuedSubmissionInvoice(): Invoice
{
    $company = Company::query()->create([
        'slug' => 'queued-' . uniqid(),
        'name' => 'Queued',
        'legal_name' => 'Queued SRL',
        'tax_id' => '01234567890',
        'fiscal_country' => 'IT',
        'default_currency' => 'EUR',
        'fiscal_regime' => 'RF01',
        'legal_address_line' => 'Via Roma 1',
        'legal_postal_code' => '00100',
        'legal_city' => 'Roma',
        'legal_province' => 'RM',
        'legal_country' => 'IT',
    ]);
    $party = Party::query()->create([
        'company_id' => $company->id,
        'name' => 'Customer SRL',
        'is_customer' => true,
        'is_supplier' => false,
        'vat_number' => 'IT' . fake()->unique()->numerify('###########'),
        'fiscal_country' => 'IT',
        'address_line' => 'Via Milano 10',
        'postal_code' => '20100',
        'city' => 'Milano',
        'province' => 'MI',
        'country' => 'IT',
        'einvoice_recipient_code' => 'ABCDEFG',
    ]);

    return Invoice::query()->create([
        'company_id' => $company->id,
        'party_id' => $party->id,
        'direction' => InvoiceDirection::Sale,
        'invoice_type' => InvoiceType::Invoice->value,
        'reference' => 'INV-001',
        'currency' => 'EUR',
        'posted_at' => now(),
        'einvoice_transmission_format' => 'FPR12',
        'einvoice_recipient_code' => 'ABCDEFG',
    ]);
}

function bindProviderDouble(Closure $configure): void
{
    $provider = Mockery::mock(EInvoiceProvider::class);
    $provider->shouldReceive('code')->andReturn('double');
    $configure($provider);

    app()->instance(EInvoiceProvider::class, $provider);
    app()->forgetInstance(EInvoiceSubmissionService::class);
}

it('records a queued submission and pushes one job without calling the provider', function (): void {
    Queue::fake();
    bindProviderDouble(function (Mockery\MockInterface $provider): void {
        $provider->shouldNotReceive('prepare');
        $provider->shouldNotReceive('submit');
    });
    $invoice = queuedSubmissionInvoice();

    $submission = app(EInvoiceSubmissionService::class)->submit($invoice);

    expect($submission->status)->toBe(EInvoiceSubmissionStatus::Queued)
        ->and($submission->external_id)->toBeNull()
        ->and($submission->provider_code)->toBe('double');

    Queue::assertPushed(SubmitEInvoiceJob::class, 1);
    Queue::assertPushed(SubmitEInvoiceJob::class, fn (SubmitEInvoiceJob $job): bool => $job->submissionId === $submission->id
        && $job->queue === 'default'
        && $job->timeout < 1000);
});

it('refuses a second submission while one is queued', function (): void {
    Queue::fake();
    $invoice = queuedSubmissionInvoice();
    app(EInvoiceSubmissionService::class)->submit($invoice);

    expect(fn () => app(EInvoiceSubmissionService::class)->submit($invoice))
        ->toThrow(Illuminate\Validation\ValidationException::class);
});

it('marks the submission submitted and stores the external id when the job runs', function (): void {
    Queue::fake();
    $invoice = queuedSubmissionInvoice();
    $submission = app(EInvoiceSubmissionService::class)->submit($invoice);

    (new SubmitEInvoiceJob($submission->id))->handle(app(EInvoiceSubmissionService::class));

    $submission->refresh();

    expect($submission->status)->toBe(EInvoiceSubmissionStatus::Submitted)
        ->and($submission->external_id)->toBe('STUB-' . $invoice->id)
        ->and($submission->submitted_at)->not->toBeNull();
});

it('does not submit twice when the job is delivered again', function (): void {
    Queue::fake();
    $invoice = queuedSubmissionInvoice();
    $submission = app(EInvoiceSubmissionService::class)->submit($invoice);
    $calls = 0;
    bindProviderDouble(function (Mockery\MockInterface $provider) use (&$calls): void {
        $provider->shouldReceive('prepare')->andReturn(new EInvoicePayload([], 'application/json'));
        $provider->shouldReceive('submit')->andReturnUsing(function () use (&$calls): EInvoiceSubmissionResult {
            $calls++;

            return new EInvoiceSubmissionResult('EXT-1', true);
        });
    });

    $job = new SubmitEInvoiceJob($submission->id);
    $job->handle(app(EInvoiceSubmissionService::class));
    $job->handle(app(EInvoiceSubmissionService::class));

    expect($calls)->toBe(1);
});

it('leaves an error row when the provider throws in the job', function (): void {
    Queue::fake();
    $invoice = queuedSubmissionInvoice();
    $submission = app(EInvoiceSubmissionService::class)->submit($invoice);
    bindProviderDouble(function (Mockery\MockInterface $provider): void {
        $provider->shouldReceive('prepare')->andReturn(new EInvoicePayload([], 'application/json'));
        $provider->shouldReceive('submit')->andThrow(new RuntimeException('provider timeout'));
    });

    (new SubmitEInvoiceJob($submission->id))->handle(app(EInvoiceSubmissionService::class));

    $row = EInvoiceSubmission::query()->findOrFail($submission->id);

    expect($row->status)->toBe(EInvoiceSubmissionStatus::Error)
        ->and($row->invoice_id)->toBe($invoice->id)
        ->and($row->response_payload['message'])->toBe('provider timeout');
});

it('leaves an error row when the provider reports a failure', function (): void {
    Queue::fake();
    $invoice = queuedSubmissionInvoice();
    $submission = app(EInvoiceSubmissionService::class)->submit($invoice);
    bindProviderDouble(function (Mockery\MockInterface $provider): void {
        $provider->shouldReceive('prepare')->andReturn(new EInvoicePayload([], 'application/json'));
        $provider->shouldReceive('submit')->andReturn(new EInvoiceSubmissionResult('', false, 'rejected upstream'));
    });

    (new SubmitEInvoiceJob($submission->id))->handle(app(EInvoiceSubmissionService::class));

    expect($submission->refresh()->status)->toBe(EInvoiceSubmissionStatus::Error);
});

it('gives the Aruba provider bounded connect and total timeouts', function (): void {
    config()->set('erp.einvoice.driver', 'aruba');
    config()->set('erp.einvoice.aruba.base_url', 'https://aruba.test');
    config()->set('erp.einvoice.aruba.notifications_path', '/api/v2/invoices-out/notifications');
    config()->set('erp.einvoice.aruba.token', 'secret-token');
    config()->set('erp.einvoice.http_timeout_seconds', 7);
    $timeouts = [];
    Http::fake(function (Illuminate\Http\Client\Request $request, array $options) use (&$timeouts) {
        $timeouts = [$options['timeout'] ?? null, $options['connect_timeout'] ?? null];

        return Http::response(['status' => 'ok']);
    });

    app(EInvoiceProvider::class)->remotePayload('FILE.xml');

    expect($timeouts)->toBe([7, 5]);
});

it('does not call the provider when a claimed submission is processed again', function (): void {
    Queue::fake();
    $invoice = queuedSubmissionInvoice();
    $submission = app(EInvoiceSubmissionService::class)->submit($invoice);
    $submission->forceFill(['status' => EInvoiceSubmissionStatus::Submitted])->save();
    bindProviderDouble(function (Mockery\MockInterface $provider): void {
        $provider->shouldNotReceive('prepare');
        $provider->shouldNotReceive('submit');
    });

    (new SubmitEInvoiceJob($submission->id))->handle(app(EInvoiceSubmissionService::class));

    expect($submission->refresh()->status)->toBe(EInvoiceSubmissionStatus::Submitted)
        ->and($submission->external_id)->toBeNull();
});

it('marks a claimed submission as error when the job fails', function (): void {
    Queue::fake();
    $invoice = queuedSubmissionInvoice();
    $submission = app(EInvoiceSubmissionService::class)->submit($invoice);
    $submission->forceFill(['status' => EInvoiceSubmissionStatus::Submitted])->save();

    (new SubmitEInvoiceJob($submission->id))->failed(new RuntimeException('killed'));

    $submission->refresh();

    expect($submission->status)->toBe(EInvoiceSubmissionStatus::Error)
        ->and($submission->response_payload['message'])->toContain('verify on the provider');
});

it('does not touch a submission that already has an outcome when the job fails', function (): void {
    Queue::fake();
    $submission = app(EInvoiceSubmissionService::class)->submit(queuedSubmissionInvoice());
    (new SubmitEInvoiceJob($submission->id))->handle(app(EInvoiceSubmissionService::class));

    (new SubmitEInvoiceJob($submission->id))->failed(new RuntimeException('late'));

    expect($submission->refresh()->status)->toBe(EInvoiceSubmissionStatus::Submitted);
});

it('refuses to transmit an invoice that was unposted after queuing', function (): void {
    Queue::fake();
    $invoice = queuedSubmissionInvoice();
    $submission = app(EInvoiceSubmissionService::class)->submit($invoice);
    $invoice->forceFill(['posted_at' => null])->save();
    bindProviderDouble(function (Mockery\MockInterface $provider): void {
        $provider->shouldNotReceive('prepare');
        $provider->shouldNotReceive('submit');
    });

    (new SubmitEInvoiceJob($submission->id))->handle(app(EInvoiceSubmissionService::class));

    $submission->refresh();

    expect($submission->status)->toBe(EInvoiceSubmissionStatus::Error)
        ->and($submission->response_payload['message'])->toContain('posted');
});

it('leaves queued and claimed submissions out of the status refresh command', function (): void {
    Queue::fake();
    $invoice = queuedSubmissionInvoice();
    $submission = app(EInvoiceSubmissionService::class)->submit($invoice);

    $this->artisan('erp:einvoice:refresh-statuses', ['--provider' => $submission->provider_code, '--dry-run' => true])
        ->expectsOutputToContain('Matched 0 open')
        ->assertSuccessful();

    $submission->forceFill(['status' => EInvoiceSubmissionStatus::Submitted])->save();

    $this->artisan('erp:einvoice:refresh-statuses', ['--provider' => $submission->provider_code, '--dry-run' => true])
        ->expectsOutputToContain('Matched 0 open')
        ->assertSuccessful();
});

it('moves a still queued submission to error when the job fails, since nothing was transmitted', function (): void {
    Queue::fake();
    $submission = app(EInvoiceSubmissionService::class)->submit(queuedSubmissionInvoice());

    (new SubmitEInvoiceJob($submission->id))->failed(new RuntimeException('worker died'));

    expect($submission->refresh()->status)->toBe(EInvoiceSubmissionStatus::Error);
});

it('re-dispatches the submission job for rows queued longer than the configured minutes', function (): void {
    Queue::fake();
    config()->set('erp.einvoice.requeue_queued_after_minutes', 30);
    $queue_without_job = static function (Invoice $invoice): EInvoiceSubmission {
        return EInvoiceSubmission::query()->create([
            'company_id' => $invoice->company_id,
            'invoice_id' => $invoice->id,
            'provider_code' => 'stub',
            'status' => EInvoiceSubmissionStatus::Queued,
        ]);
    };
    $stale = $queue_without_job(queuedSubmissionInvoice());

    $this->travel(31)->minutes();

    $fresh = $queue_without_job(queuedSubmissionInvoice());

    $this->artisan('erp:einvoice:refresh-statuses', ['--provider' => 'stub'])
        ->expectsOutputToContain('Dispatch attempted for 1 e-invoice submissions')
        ->assertSuccessful();

    Queue::assertPushed(SubmitEInvoiceJob::class, 1);
    Queue::assertPushed(SubmitEInvoiceJob::class, fn (SubmitEInvoiceJob $job): bool => $job->submissionId === $stale->id);

    expect($stale->refresh()->status)->toBe(EInvoiceSubmissionStatus::Queued)
        ->and($fresh->refresh()->status)->toBe(EInvoiceSubmissionStatus::Queued);
});

it('only counts stale queued submissions on a dry run without dispatching them', function (): void {
    Queue::fake();
    $stale = app(EInvoiceSubmissionService::class)->submit(queuedSubmissionInvoice());

    $this->travel(31)->minutes();

    $this->artisan('erp:einvoice:refresh-statuses', ['--provider' => $stale->provider_code, '--dry-run' => true])
        ->expectsOutputToContain('Matched 1 stale queued')
        ->assertSuccessful();

    Queue::assertPushed(SubmitEInvoiceJob::class, 1);
});

it('lets the uniqueness lock of a submission job expire when a stuck queued row may be dispatched again', function (): void {
    config()->set('erp.einvoice.requeue_queued_after_minutes', 30);

    expect((new SubmitEInvoiceJob(1))->uniqueFor())->toBe(1800);

    config()->set('erp.einvoice.requeue_queued_after_minutes', 0);

    expect((new SubmitEInvoiceJob(1))->uniqueFor())->toBe(60);
});
