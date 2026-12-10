<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Modules\ERP\Enums\ERPTables;
use Modules\ERP\Jobs\ImportBankStatementJob;
use Modules\ERP\Models\BankAccount;
use Modules\ERP\Models\BankStatement;
use Modules\ERP\Models\BankStatementLine;
use Modules\ERP\Models\Company;
use Modules\ERP\Services\Banking\BankStatementCsvImporter;
use Modules\ERP\Services\Banking\BankStatementImportService;
use Modules\ERP\Services\Banking\BankStatementLineData;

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

it('imports a 2000-line statement with at most five insert statements and the same totals', function (): void {
    $statement = bankImportJobStatement();
    $lines = [];

    for ($i = 1; $i <= 2000; $i++) {
        $lines[] = new BankStatementLineData('2026-05-01', null, 'REF-' . $i, 'Line ' . $i, '1.2500', '', ['n' => $i]);
    }

    $inserts = 0;
    DB::listen(function (Illuminate\Database\Events\QueryExecuted $query) use (&$inserts): void {
        if (str_starts_with(mb_strtolower($query->sql), 'insert into "' . ERPTables::BankStatementLines->value . '"')) {
            $inserts++;
        }
    });

    $created = app(BankStatementImportService::class)->importLines($statement, $lines);

    $stored = BankStatementLine::query()->where('bank_statement_id', $statement->id);

    expect($created)->toBe(2000)
        ->and($inserts)->toBeGreaterThan(0)->toBeLessThanOrEqual(5)
        ->and($stored->count())->toBe(2000)
        ->and((string) $stored->sum('amount_doc'))->toBe('2500')
        ->and($stored->first()->currency_doc)->toBe('EUR')
        ->and($stored->first()->raw_payload)->toBe(['n' => 1])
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

    for ($i = 1; $i <= 1200; $i++) {
        $csv .= "2026-05-02,R{$i},Payment {$i},2.0000,EUR\n";
    }

    Storage::disk('local')->put('erp-bank-statements/big.csv', $csv);

    $job = new ImportBankStatementJob($statement->id, 'erp-bank-statements/big.csv', 'csv');
    $job->handle(app(BankStatementImportService::class), app(BankStatementCsvImporter::class));

    expect($job->queue)->toBe('imports')
        ->and($job->timeout)->toBe(600)
        ->and(serialize($job))->not->toContain('Payment 1')
        ->and(BankStatementLine::query()->where('bank_statement_id', $statement->id)->count())->toBe(1200);
});

it('dispatches the import job on the imports queue', function (): void {
    Queue::fake();

    ImportBankStatementJob::dispatch(1, 'erp-bank-statements/x.xml', 'auto');

    Queue::assertPushedOn('imports', ImportBankStatementJob::class);
});
