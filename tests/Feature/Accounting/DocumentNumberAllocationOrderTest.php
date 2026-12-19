<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laraplate\Core\Models\Version;
use Laraplate\ERP\Casts\InvoiceDirection;
use Laraplate\ERP\Casts\InvoiceType;
use Laraplate\ERP\Models\Company;
use Laraplate\ERP\Models\FiscalYear;
use Laraplate\ERP\Models\Invoice;
use Laraplate\ERP\Models\JournalEntry;
use Laraplate\ERP\Models\TaxCode;
use Laraplate\ERP\Services\Accounting\InvoicePostingService;

uses(RefreshDatabase::class);

it('allocates the number after the heavy work, takes the VAT counter after the journal and never rewrites the posted journal', function (): void {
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

    $vat = TaxCode::query()->create([
        'company_id' => $company->id,
        'code' => 'VAT22',
        'kind' => 'vat',
        'country' => 'IT',
        'rate' => 22,
        'label' => 'IVA 22%',
        'is_active' => true,
        'effective_from' => now()->startOfYear()->toDateString(),
    ]);

    $invoice->lines()->create([
        'line_no' => 1,
        'description' => 'Consulting',
        'quantity' => 1,
        'unit_price' => 100,
        'tax_code_id' => $vat->id,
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
    $schedule_positions = array_keys(array_filter($writes, static fn (string $sql): bool => str_contains($sql, 'payment_schedule')));
    $journal_insert_positions = array_keys(array_filter($writes, static fn (string $sql): bool => str_starts_with($sql, 'insert') && str_contains($sql, 'journal_entries')));
    $vat_counter_positions = array_keys(array_filter($writes, static fn (string $sql): bool => str_contains($sql, 'vat_protocol_sequences')));
    $journal_updates = array_filter($writes, static fn (string $sql): bool => str_starts_with($sql, 'update') && str_contains($sql, 'journal_entries'));

    $entry = JournalEntry::query()->withoutGlobalScopes()->findOrFail($invoice->journal_entry_id);
    $version_description = $entry->versions()->get()
        ->map(static fn (Version $version): ?string => is_string($description = ($version->contents ?? [])['description'] ?? null) ? $description : null)
        ->filter()
        ->last();

    expect($invoice->reference)->not->toBeNull()
        ->and($sequence_positions)->not->toBeEmpty()
        ->and($schedule_positions)->not->toBeEmpty()
        ->and(max($schedule_positions))->toBeLessThan(min($sequence_positions))
        ->and($journal_insert_positions)->not->toBeEmpty()
        ->and($vat_counter_positions)->not->toBeEmpty()
        ->and(max($sequence_positions))->toBeLessThan(min($vat_counter_positions))
        ->and(min($journal_insert_positions))->toBeLessThan(min($vat_counter_positions))
        ->and($journal_updates)->toBeEmpty()
        ->and($entry->description)->toContain((string) $invoice->reference)
        ->and($version_description)->toBe($entry->description);
});
