<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Laraplate\Core\Database\Seeders\CoreDatabaseSeeder;
use Laraplate\ERP\Exceptions\BankStatementAlreadyImportedException;
use Laraplate\ERP\Jobs\ImportBankStatementJob;
use Laraplate\ERP\Models\BankAccount;
use Laraplate\ERP\Models\BankStatement;
use Laraplate\ERP\Models\BankStatementLine;
use Laraplate\ERP\Models\Company;
use Laraplate\ERP\Services\Banking\BankStatementCsvImporter;
use Laraplate\ERP\Services\Banking\BankStatementImportService;
use Laraplate\ERP\Services\Banking\BankStatementLineData;

uses(RefreshDatabase::class);

function bankImportJobStatement(): BankStatement
{
    $company = Company::query()->create([
        'slug' => 'bank-job-' . uniqid(),
        'name' => 'Bank Job Co',
        'fiscal_country' => 'IT',
        'default_currency' => 'EUR',
    ]);
    $account = BankAccount::query()->create([
        'company_id' => $company->id,
        'name' => 'Main bank',
        'iban' => 'IT60X0542811101000000123456',
        'currency' => 'EUR',
    ]);

    return BankStatement::query()->create([
        'company_id' => $company->id,
        'bank_account_id' => $account->id,
        'source_filename' => 'statement',
    ]);
}

it('imports lines in chunks with the same totals and versions', function (): void {
    Artisan::call('db:seed', ['--class' => CoreDatabaseSeeder::class, '--no-interaction' => true]);
    config()->set('erp.banking.import_chunk_size', 2);
    $statement = bankImportJobStatement();
    $lines = [];

    for ($i = 1; $i <= 5; $i++) {
        $lines[] = new BankStatementLineData('2026-05-01', null, 'REF-' . $i, 'Line ' . $i, '1.2500', '', ['n' => $i]);
    }

    $created = app(BankStatementImportService::class)->importLines($statement, $lines);

    $stored = BankStatementLine::query()->where('bank_statement_id', $statement->id);
    $first = (clone $stored)->orderBy('id')->firstOrFail();

    expect($created)->toBe(5)
        ->and($stored->count())->toBe(5)
        ->and((string) $stored->sum('amount_doc'))->toBe('6.25')
        ->and($first->currency_doc)->toBe('EUR')
        ->and($first->raw_payload)->toBe(['n' => 1])
        ->and($first->versions()->count())->toBeGreaterThan(0)
        ->and($statement->fresh()->imported_at)->not->toBeNull();
});

it('rolls the whole import back when a line in a later chunk fails, and a re-import works', function (): void {
    config()->set('erp.banking.import_chunk_size', 2);
    $statement = bankImportJobStatement();
    $lines = [
        new BankStatementLineData('2026-05-01', null, 'A', 'One', '1.0000', 'EUR', []),
        new BankStatementLineData('2026-05-01', null, 'B', 'Two', '1.0000', 'EUR', []),
        new BankStatementLineData('2026-05-01', null, 'C', 'Three', '1.0000', 'EUR', []),
        new BankStatementLineData('2026-13-45', null, 'D', 'Bad date', '1.0000', 'EUR', []),
    ];

    expect(fn () => app(BankStatementImportService::class)->importLines($statement, $lines))
        ->toThrow(Exception::class)
        ->and(BankStatementLine::query()->where('bank_statement_id', $statement->id)->count())->toBe(0)
        ->and($statement->fresh()->imported_at)->toBeNull();

    $lines[3] = new BankStatementLineData('2026-05-01', null, 'D', 'Fixed', '1.0000', 'EUR', []);

    expect(app(BankStatementImportService::class)->importLines($statement->fresh(), $lines))->toBe(4)
        ->and($statement->fresh()->imported_at)->not->toBeNull();
});

it('rejects an invalid line and writes nothing', function (): void {
    $statement = bankImportJobStatement();
    $lines = [
        new BankStatementLineData('2026-05-01', null, 'A', 'Ok', '1.0000', 'EUR', []),
        new BankStatementLineData('2026-05-01', null, 'B', '', '1.0000', 'EUR', []),
    ];

    expect(fn () => app(BankStatementImportService::class)->importLines($statement, $lines))
        ->toThrow(Illuminate\Validation\ValidationException::class)
        ->and(BankStatementLine::query()->where('bank_statement_id', $statement->id)->count())->toBe(0);
});

it('runs the queued import from a stored file path without carrying the contents', function (): void {
    Storage::fake('local');
    $statement = bankImportJobStatement();
    $csv = "booked_at,reference,description,amount_doc,currency_doc\n";

    for ($i = 1; $i <= 3; $i++) {
        $csv .= "2026-05-02,R{$i},Payment {$i},2.0000,EUR\n";
    }

    Storage::disk('local')->put('erp-bank-statements/big.csv', $csv);

    $user = Laraplate\Core\Models\User::factory()->create();
    $job = new ImportBankStatementJob($statement->id, 'erp-bank-statements/big.csv', 'csv', $user->id);
    $job->handle(app(BankStatementImportService::class), app(BankStatementCsvImporter::class));

    expect($job->queue)->toBe('imports')
        ->and($job->timeout)->toBe(600)
        ->and(serialize($job))->not->toContain('Payment 1')
        ->and(BankStatementLine::query()->where('bank_statement_id', $statement->id)->count())->toBe(3)
        ->and($user->notifications()->count())->toBe(1)
        ->and($user->notifications()->first()->data['status'])->toBe('success');
});

it('dispatches the import job on the imports queue', function (): void {
    Queue::fake();

    ImportBankStatementJob::dispatch(1, 'erp-bank-statements/x.xml', 'auto');

    Queue::assertPushedOn('imports', ImportBankStatementJob::class);
});

it('is unique per statement', function (): void {
    expect((new ImportBankStatementJob(5, 'x.csv'))->uniqueId())->toBe('5')
        ->and(new ImportBankStatementJob(5, 'x.csv'))->toBeInstanceOf(Illuminate\Contracts\Queue\ShouldBeUnique::class);
});

it('drops a statement that is already imported with an info notification and no failure', function (): void {
    Storage::fake('local');
    $statement = bankImportJobStatement();
    $statement->forceFill(['imported_at' => now()])->save();
    Storage::disk('local')->put('erp-bank-statements/a.csv', "booked_at,reference,description,amount_doc,currency_doc\n2026-05-02,R1,P,2.0000,EUR\n");

    $user = Laraplate\Core\Models\User::factory()->create();
    $job = new ImportBankStatementJob($statement->id, 'erp-bank-statements/a.csv', 'csv', $user->id);

    $job->handle(app(BankStatementImportService::class), app(BankStatementCsvImporter::class));

    expect(BankStatementLine::query()->where('bank_statement_id', $statement->id)->count())->toBe(0)
        ->and($user->notifications()->first()->data['status'])->toBe('info');
});

it('notifies the initiating user when the import fails', function (): void {
    $statement = bankImportJobStatement();
    $user = Laraplate\Core\Models\User::factory()->create();

    (new ImportBankStatementJob($statement->id, 'erp-bank-statements/missing.csv', 'csv', $user->id))
        ->failed(new RuntimeException('boom'));

    $notification = $user->notifications()->first();

    expect($notification)->not->toBeNull()
        ->and($notification->data['title'])->toContain('boom')
        ->and($notification->data['status'])->toBe('danger');
});

it('does nothing when a redelivered attempt imports a statement another attempt already imported', function (): void {
    $statement = bankImportJobStatement();
    $redelivered = BankStatement::query()->findOrFail($statement->id);
    $lines = [
        new BankStatementLineData('2026-05-01', null, 'A', 'One', '1.0000', 'EUR', []),
        new BankStatementLineData('2026-05-01', null, 'B', 'Two', '1.0000', 'EUR', []),
    ];

    app(BankStatementImportService::class)->importLines($statement, $lines);

    expect($redelivered->imported_at)->toBeNull()
        ->and(fn () => app(BankStatementImportService::class)->importLines($redelivered, $lines))
        ->toThrow(BankStatementAlreadyImportedException::class)
        ->and(BankStatementLine::query()->where('bank_statement_id', $statement->id)->count())->toBe(2);
});
