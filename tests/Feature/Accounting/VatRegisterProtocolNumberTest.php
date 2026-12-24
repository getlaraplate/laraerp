<?php

declare(strict_types=1);

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laraplate\ERP\Casts\InvoiceDirection;
use Laraplate\ERP\Casts\InvoiceType;
use Laraplate\ERP\Casts\VatRegisterType;
use Laraplate\ERP\Enums\ERPTables;
use Laraplate\ERP\Models\Company;
use Laraplate\ERP\Models\FiscalYear;
use Laraplate\ERP\Models\Invoice;
use Laraplate\ERP\Models\TaxCode;
use Laraplate\ERP\Models\VatProtocolSequence;
use Laraplate\ERP\Models\VatRegisterEntry;
use Laraplate\ERP\Services\Accounting\VatRegisterService;

uses(RefreshDatabase::class);

function protocolTestScope(): array
{
    $company = Company::query()->create([
        'slug' => 'vat-proto-' . uniqid(),
        'name' => 'VAT Protocol Co',
        'fiscal_country' => 'IT',
        'default_currency' => 'EUR',
    ]);

    $fiscal_year = FiscalYear::query()->create([
        'company_id' => $company->id,
        'year' => (int) now()->format('Y'),
        'start_date' => now()->startOfYear()->toDateString(),
        'end_date' => now()->endOfYear()->toDateString(),
    ]);

    $vat = TaxCode::query()->create([
        'company_id' => $company->id,
        'code' => 'VAT22',
        'kind' => 'vat',
        'country' => 'IT',
        'rate' => 22,
        'label' => 'IVA 22%',
        'is_active' => true,
        'effective_from' => now()->toDateString(),
    ]);

    return [$company, $fiscal_year, $vat];
}

function postTaxedInvoice(Company $company, TaxCode $vat): Invoice
{
    $invoice = Invoice::query()->create([
        'company_id' => $company->id,
        'direction' => InvoiceDirection::Sale,
        'invoice_type' => InvoiceType::Invoice,
        'currency' => 'EUR',
        'posted_at' => now(),
    ]);

    $invoice->lines()->create([
        'line_no' => 1,
        'description' => 'Test item',
        'quantity' => 1,
        'unit_price' => 100,
        'tax_code_id' => $vat->id,
        'tax_code' => $vat->code,
        'tax_rate' => (string) $vat->rate,
        'tax_label' => $vat->label,
    ]);

    app(VatRegisterService::class)->register($invoice);

    return $invoice;
}

it('allocates consecutive protocol numbers without a locking aggregate', function (): void {
    [$company, , $vat] = protocolTestScope();

    DB::enableQueryLog();
    postTaxedInvoice($company, $vat);
    postTaxedInvoice($company, $vat);
    $queries = collect(DB::getQueryLog())->pluck('query');
    DB::disableQueryLog();

    expect(VatRegisterEntry::query()->withoutGlobalScopes()->pluck('protocol_number')->sort()->values()->all())->toBe([1, 2])
        ->and($queries->filter(static fn (string $query): bool => (bool) preg_match('/max\(.*protocol_number/i', $query))->all())->toBe([])
        ->and(VatProtocolSequence::query()->withoutGlobalScopes()->firstOrFail()->last_number)->toBe(2);
});

it('seeds the counter from existing entries', function (): void {
    [$company, $fiscal_year, $vat] = protocolTestScope();
    $invoice = postTaxedInvoice($company, $vat);

    VatRegisterEntry::query()->withoutGlobalScopes()->where('invoice_id', $invoice->id)->update(['protocol_number' => 7]);
    DB::table(ERPTables::VatProtocolSequences->value)->delete();

    $migration = require module_path('ERP', 'database/migrations/2026_12_10_000100_create_erp_vat_protocol_sequences_table.php');
    $migration->seedFromExistingEntries();

    $sequence = VatProtocolSequence::query()->withoutGlobalScopes()->firstOrFail();

    expect($sequence->last_number)->toBe(7)
        ->and($sequence->register_type)->toBe(VatRegisterType::Sales)
        ->and((int) $sequence->fiscal_year_id)->toBe((int) $fiscal_year->id);

    postTaxedInvoice($company, $vat);

    expect(VatRegisterEntry::query()->withoutGlobalScopes()->max('protocol_number'))->toBe(8);
});

it('survives losing the first-use race on the counter row inside the posting transaction', function (): void {
    [$company, $fiscal_year, $vat] = protocolTestScope();
    $raced = false;

    DB::listen(static function (QueryExecuted $query) use (&$raced, $company, $fiscal_year): void {
        if ($raced || ! str_starts_with($query->sql, 'select') || ! str_contains($query->sql, ERPTables::VatProtocolSequences->value)) {
            return;
        }

        $raced = true;
        DB::table(ERPTables::VatProtocolSequences->value)->insert([
            'company_id' => $company->id,
            'register_type' => VatRegisterType::Sales->value,
            'fiscal_year_id' => $fiscal_year->id,
            'last_number' => 4,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    });

    $invoice = postTaxedInvoice($company, $vat);

    expect($raced)->toBeTrue()
        ->and(VatRegisterEntry::query()->withoutGlobalScopes()->where('invoice_id', $invoice->id)->value('protocol_number'))->toBe(5)
        ->and(VatProtocolSequence::query()->withoutGlobalScopes()->count())->toBe(1)
        ->and(VatProtocolSequence::query()->withoutGlobalScopes()->firstOrFail()->last_number)->toBe(5);
});
