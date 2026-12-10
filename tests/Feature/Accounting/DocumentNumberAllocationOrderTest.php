<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\ERP\Casts\InvoiceDirection;
use Modules\ERP\Casts\InvoiceType;
use Modules\ERP\Models\Company;
use Modules\ERP\Models\FiscalYear;
use Modules\ERP\Models\Invoice;
use Modules\ERP\Services\Accounting\InvoicePostingService;

uses(RefreshDatabase::class);

it('writes the document sequence after the heavy work, followed only by the journal description', function (): void {
    $company = Company::query()->create([
        'slug' => 'number-order-co',
        'name' => 'Number Order Co',
        'fiscal_country' => 'IT',
        'default_currency' => 'EUR',
    ]);

    FiscalYear::query()->create([
        'company_id' => $company->id,
        'year' => (int) now()->format('Y'),
        'start_date' => now()->startOfYear()->toDateString(),
        'end_date' => now()->endOfYear()->toDateString(),
    ]);

    $invoice = Invoice::query()->create([
        'company_id' => $company->id,
        'direction' => InvoiceDirection::Sale,
        'invoice_type' => InvoiceType::Invoice,
        'currency' => 'EUR',
    ]);

    $invoice->lines()->create([
        'line_no' => 1,
        'description' => 'Consulting',
        'quantity' => 1,
        'unit_price' => 100,
    ]);

    $invoice->posted_at = now()->toImmutable();

    DB::connection($invoice->getConnectionName())->enableQueryLog();
    app(InvoicePostingService::class)->post($invoice);
    $log = DB::connection($invoice->getConnectionName())->getQueryLog();

    $writes = [];

    foreach ($log as $entry) {
        $sql = mb_strtolower((string) $entry['query']);

        if (preg_match('/^\s*(insert|update|delete)\b/', $sql) === 1 && ! str_contains($sql, 'outbox')) {
            $writes[] = $sql;
        }
    }

    $sequence_positions = array_keys(array_filter($writes, static fn (string $sql): bool => str_contains($sql, 'document_sequences')));

    expect($sequence_positions)->not->toBeEmpty()
        ->and(max($sequence_positions))->toBe(count($writes) - 2)
        ->and($writes[count($writes) - 1])->toContain('journal_entries')
        ->and($invoice->reference)->not->toBeNull();
});
