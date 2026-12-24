<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Laraplate\Core\Models\OutboxEvent;
use Laraplate\ERP\Casts\DocumentType;
use Laraplate\ERP\Casts\InvoiceDirection;
use Laraplate\ERP\Casts\InvoiceType;
use Laraplate\ERP\Casts\MatchStatus;
use Laraplate\ERP\Casts\SalesOrderLineStatus;
use Laraplate\ERP\Casts\SalesOrderStatus;
use Laraplate\ERP\Exceptions\PostingToClosedFiscalPeriodException;
use Laraplate\ERP\Models\Company;
use Laraplate\ERP\Models\DeliveryNote;
use Laraplate\ERP\Models\DeliveryNoteLine;
use Laraplate\ERP\Models\DocumentSequence;
use Laraplate\ERP\Models\FiscalPeriod;
use Laraplate\ERP\Models\FiscalYear;
use Laraplate\ERP\Models\Invoice;
use Laraplate\ERP\Models\InvoiceLine;
use Laraplate\ERP\Models\Item;
use Laraplate\ERP\Models\JournalEntry;
use Laraplate\ERP\Models\Party;
use Laraplate\ERP\Models\PurchaseOrder;
use Laraplate\ERP\Models\PurchaseOrderLine;
use Laraplate\ERP\Models\SalesOrder;
use Laraplate\ERP\Models\SalesOrderLine;
use Laraplate\ERP\Models\TaxCode;
use Laraplate\ERP\Models\Warehouse;
use Laraplate\ERP\Services\Accounting\InvoicePostingService;
use Laraplate\ERP\Services\Inventory\StockMovementService;

uses(RefreshDatabase::class);

function createInvoicePostingCompany(string $slug): Company
{
    $company = Company::query()->create([
        'slug' => $slug,
        'name' => ucfirst(str_replace('-', ' ', $slug)),
        'fiscal_country' => 'IT',
        'default_currency' => 'EUR',
    ]);

    FiscalYear::query()->create([
        'company_id' => $company->id,
        'year' => (int) now()->format('Y'),
        'start_date' => now()->startOfYear()->toDateString(),
        'end_date' => now()->endOfYear()->toDateString(),
    ]);

    return $company;
}

/**
 * @return array{0: Company, 1: Invoice, 2: TaxCode}
 */
function erpInvoicePostingFixtureWithRepeatedTaxCode(): array
{
    $company = createInvoicePostingCompany('inv-tax-preload');

    Party::query()->create([
        'company_id' => $company->id,
        'name' => 'Tax preload customer',
    ]);

    $tax_code = TaxCode::query()->create([
        'company_id' => $company->id,
        'code' => 'VAT22-PRELOAD',
        'kind' => 'vat',
        'country' => 'IT',
        'rate' => 22,
        'label' => 'IVA 22%',
        'is_active' => true,
        'effective_from' => now()->toDateString(),
    ]);

    $invoice = Invoice::query()->create([
        'company_id' => $company->id,
        'direction' => InvoiceDirection::Sale,
        'invoice_type' => InvoiceType::Invoice->value,
        'currency' => 'EUR',
        'posted_at' => now(),
    ]);

    return [$company, $invoice, $tax_code];
}

it('preloads tax codes while posting invoices with repeated tax codes', function (): void {
    [$company, $invoice, $tax_code] = erpInvoicePostingFixtureWithRepeatedTaxCode();

    for ($i = 1; $i <= 8; $i++) {
        InvoiceLine::query()->create([
            'invoice_id' => $invoice->id,
            'line_no' => $i,
            'description' => 'Taxed line ' . $i,
            'quantity' => '1.0000',
            'unit_price' => '10.0000',
            'tax_code_id' => $tax_code->id,
        ]);
    }

    $connection = $invoice->getConnection();
    $connection->flushQueryLog();
    $connection->enableQueryLog();

    try {
        app(InvoicePostingService::class)->post($invoice);
        $query_log = $connection->getQueryLog();
    } finally {
        $connection->disableQueryLog();
        $connection->flushQueryLog();
    }

    $tax_code_queries = collect($query_log)
        ->pluck('query')
        ->filter(static fn (string $query): bool => str_contains($query, 'erp_tax_codes'))
        ->count();

    expect($company)->toBeInstanceOf(Company::class)
        ->and($tax_code_queries)->toBeLessThanOrEqual(2);
});

it('posts invoice journal, snapshots tax, and updates sales order invoiced quantities', function (): void {
    $company = createInvoicePostingCompany('inv-sale');

    $party = Party::query()->create([
        'company_id' => $company->id,
        'name' => 'Buyer',
    ]);

    $order = SalesOrder::query()->create([
        'company_id' => $company->id,
        'party_id' => $party->id,
        'currency' => 'EUR',
        'status' => SalesOrderStatus::Confirmed,
    ]);

    $so_line = SalesOrderLine::query()->create([
        'sales_order_id' => $order->id,
        'name' => 'Part',
        'qty_ordered' => 5,
        'qty_delivered' => 0,
        'qty_invoiced' => 0,
        'status' => SalesOrderLineStatus::Open,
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

    $invoice = Invoice::query()->create([
        'company_id' => $company->id,
        'direction' => InvoiceDirection::Sale,
        'invoice_type' => InvoiceType::Invoice->value,
        'currency' => 'EUR',
    ]);

    $invoice->lines()->create([
        'line_no' => 1,
        'sales_order_line_id' => $so_line->id,
        'description' => 'Part',
        'quantity' => 2,
        'unit_price' => 100,
        'tax_code_id' => $vat->id,
    ]);

    $invoice->update(['posted_at' => now()]);
    $invoice->refresh();
    $so_line->refresh();

    expect($invoice->journal_entry_id)->not->toBeNull()
        ->and($invoice->reference)->not->toBeNull()
        ->and($invoice->reference)->toBeString()
        ->and((string) $so_line->qty_invoiced)->toBe('2.0000')
        ->and($so_line->status)->toBe(SalesOrderLineStatus::PartiallyEvased);

    $line = $invoice->lines()->firstOrFail();
    expect($line->tax_code)->toBe('VAT22')
        ->and((string) $line->tax_rate)->toBe('22.0000')
        ->and($line->tax_label)->toBe('IVA 22%');

    $journal = JournalEntry::query()->withoutGlobalScopes()->findOrFail((int) $invoice->journal_entry_id);
    expect($journal->lines)->toHaveCount(3)
        ->and(OutboxEvent::query()
            ->where('event_type', 'erp.invoice.posted')
            ->where('aggregate_id', (string) $invoice->id)
            ->exists())->toBeTrue();
});

it('reverses invoice posting and rolls back invoiced quantities when unposted', function (): void {
    $company = createInvoicePostingCompany('inv-unpost');

    $party = Party::query()->create([
        'company_id' => $company->id,
        'name' => 'Buyer',
    ]);

    $order = SalesOrder::query()->create([
        'company_id' => $company->id,
        'party_id' => $party->id,
        'currency' => 'EUR',
        'status' => SalesOrderStatus::Confirmed,
    ]);

    $so_line = SalesOrderLine::query()->create([
        'sales_order_id' => $order->id,
        'name' => 'Part',
        'qty_ordered' => 3,
        'qty_delivered' => 0,
        'qty_invoiced' => 0,
        'status' => SalesOrderLineStatus::Open,
    ]);

    $invoice = Invoice::query()->create([
        'company_id' => $company->id,
        'direction' => InvoiceDirection::Sale,
        'invoice_type' => InvoiceType::Invoice->value,
        'currency' => 'EUR',
    ]);

    $invoice->lines()->create([
        'line_no' => 1,
        'sales_order_line_id' => $so_line->id,
        'description' => 'Part',
        'quantity' => 3,
        'unit_price' => 10,
    ]);

    $invoice->update(['posted_at' => now()]);
    $posted_journal_id = (int) $invoice->fresh()->journal_entry_id;

    $invoice->update(['posted_at' => null]);
    $invoice->refresh();
    $so_line->refresh();

    expect($invoice->journal_entry_id)->toBeNull()
        ->and($invoice->reference)->toBeNull()
        ->and((string) $so_line->qty_invoiced)->toBe('0.0000')
        ->and($so_line->status)->toBe(SalesOrderLineStatus::Open);

    $reversal = JournalEntry::query()->withoutGlobalScopes()
        ->where('reverses_journal_entry_id', $posted_journal_id)
        ->first();
    expect($reversal)->not->toBeNull();
});

it('allocates separate fiscal sequences for sale and purchase invoices with gap_allowed false', function (): void {
    $company = createInvoicePostingCompany('inv-seq');

    $sale = Invoice::query()->create([
        'company_id' => $company->id,
        'direction' => InvoiceDirection::Sale,
        'invoice_type' => InvoiceType::Invoice->value,
        'currency' => 'EUR',
    ]);
    $sale->lines()->create([
        'line_no' => 1,
        'description' => 'Sale',
        'quantity' => 1,
        'unit_price' => 10,
    ]);

    $purchase = Invoice::query()->create([
        'company_id' => $company->id,
        'direction' => InvoiceDirection::Purchase,
        'invoice_type' => InvoiceType::Invoice->value,
        'currency' => 'EUR',
    ]);
    $purchase->lines()->create([
        'line_no' => 1,
        'description' => 'Purchase',
        'quantity' => 1,
        'unit_price' => 5,
    ]);

    $sale->update(['posted_at' => now()]);
    $purchase->update(['posted_at' => now()]);

    expect($sale->fresh()->reference)->not->toBeNull()
        ->and($purchase->fresh()->reference)->not->toBeNull();

    $sale_row = DocumentSequence::withoutGlobalScopes()
        ->where('company_id', $company->id)
        ->where('document_type', DocumentType::SalesInvoice)
        ->first();
    $purchase_row = DocumentSequence::withoutGlobalScopes()
        ->where('company_id', $company->id)
        ->where('document_type', DocumentType::PurchaseInvoice)
        ->first();

    expect($sale_row)->not->toBeNull()
        ->and($purchase_row)->not->toBeNull()
        ->and((int) $sale_row->last_number)->toBe(1)
        ->and((int) $purchase_row->last_number)->toBe(1)
        ->and($sale_row->gap_allowed)->toBeFalse()
        ->and($purchase_row->gap_allowed)->toBeFalse();
});

it('posts a sale invoice linked to a posted delivery note line', function (): void {
    $company = createInvoicePostingCompany('inv-ddt-ok');

    $warehouse = Warehouse::query()->create([
        'company_id' => $company->id,
        'name' => 'WH',
        'code' => 'WH1',
    ]);

    $item = Item::query()->create([
        'company_id' => $company->id,
        'name' => 'Part',
        'sku' => 'P-DDT',
        'uom' => 'pcs',
        'costing_method' => 'weighted_avg',
    ]);

    app(StockMovementService::class)->recordInbound($company->id, $item->id, $warehouse->id, 50, '1.0000');

    $party = Party::query()->create([
        'company_id' => $company->id,
        'name' => 'Buyer',
    ]);

    $order = SalesOrder::query()->create([
        'company_id' => $company->id,
        'party_id' => $party->id,
        'currency' => 'EUR',
        'status' => SalesOrderStatus::Confirmed,
    ]);

    $so_line = SalesOrderLine::query()->create([
        'sales_order_id' => $order->id,
        'item_id' => $item->id,
        'name' => 'Part',
        'qty_ordered' => 10,
        'qty_delivered' => 0,
        'qty_invoiced' => 0,
        'status' => SalesOrderLineStatus::Open,
    ]);

    $note = DeliveryNote::query()->create([
        'company_id' => $company->id,
        'sales_order_id' => $order->id,
        'reference' => 'DDT-INV',
    ]);

    $dn_line = DeliveryNoteLine::query()->create([
        'company_id' => $company->id,
        'delivery_note_id' => $note->id,
        'item_id' => $item->id,
        'warehouse_id' => $warehouse->id,
        'quantity' => 10,
        'sales_order_line_id' => $so_line->id,
    ]);

    $note->update(['posted_at' => now()]);

    $invoice = Invoice::query()->create([
        'company_id' => $company->id,
        'direction' => InvoiceDirection::Sale,
        'invoice_type' => InvoiceType::Invoice->value,
        'currency' => 'EUR',
    ]);

    $invoice_line = $invoice->lines()->create([
        'line_no' => 1,
        'sales_order_line_id' => $so_line->id,
        'description' => 'Part',
        'quantity' => 4,
        'unit_price' => 20,
    ]);

    $invoice_line->delivery_note_lines()->attach($dn_line->id, ['quantity' => 4]);

    $invoice->update(['posted_at' => now()]);

    expect($invoice->fresh()->journal_entry_id)->not->toBeNull()
        ->and($invoice_line->delivery_note_lines()->count())->toBe(1);
});

it('rejects posting when delivery note link exceeds delivered quantity', function (): void {
    $company = Company::query()->create([
        'slug' => 'inv-ddt-bad',
        'name' => 'Inv DDT Bad',
        'fiscal_country' => 'IT',
        'default_currency' => 'EUR',
    ]);

    $warehouse = Warehouse::query()->create([
        'company_id' => $company->id,
        'name' => 'WH',
        'code' => 'WH2',
    ]);

    $item = Item::query()->create([
        'company_id' => $company->id,
        'name' => 'Part',
        'sku' => 'P-DDT2',
        'uom' => 'pcs',
        'costing_method' => 'weighted_avg',
    ]);

    app(StockMovementService::class)->recordInbound($company->id, $item->id, $warehouse->id, 20, '1.0000');

    $note = DeliveryNote::query()->create([
        'company_id' => $company->id,
        'reference' => 'DDT-OVER',
    ]);

    $dn_line = DeliveryNoteLine::query()->create([
        'company_id' => $company->id,
        'delivery_note_id' => $note->id,
        'item_id' => $item->id,
        'warehouse_id' => $warehouse->id,
        'quantity' => 5,
    ]);

    $note->update(['posted_at' => now()]);

    $invoice = Invoice::query()->create([
        'company_id' => $company->id,
        'direction' => InvoiceDirection::Sale,
        'invoice_type' => InvoiceType::Invoice->value,
        'currency' => 'EUR',
    ]);

    $invoice_line = $invoice->lines()->create([
        'line_no' => 1,
        'description' => 'Part',
        'quantity' => 8,
        'unit_price' => 10,
    ]);

    $invoice_line->delivery_note_lines()->attach($dn_line->id, ['quantity' => 8]);

    expect(fn () => $invoice->update(['posted_at' => now()]))
        ->toThrow(ValidationException::class);
});

it('rejects posting when delivery note is not posted yet', function (): void {
    $company = Company::query()->create([
        'slug' => 'inv-ddt-draft',
        'name' => 'Inv DDT Draft',
        'fiscal_country' => 'IT',
        'default_currency' => 'EUR',
    ]);

    $warehouse = Warehouse::query()->create([
        'company_id' => $company->id,
        'name' => 'WH',
        'code' => 'WH3',
    ]);

    $item = Item::query()->create([
        'company_id' => $company->id,
        'name' => 'Part',
        'sku' => 'P-DDT3',
        'uom' => 'pcs',
        'costing_method' => 'weighted_avg',
    ]);

    $note = DeliveryNote::query()->create([
        'company_id' => $company->id,
        'reference' => 'DDT-DRAFT',
    ]);

    $dn_line = DeliveryNoteLine::query()->create([
        'company_id' => $company->id,
        'delivery_note_id' => $note->id,
        'item_id' => $item->id,
        'warehouse_id' => $warehouse->id,
        'quantity' => 3,
    ]);

    $invoice = Invoice::query()->create([
        'company_id' => $company->id,
        'direction' => InvoiceDirection::Sale,
        'invoice_type' => InvoiceType::Invoice->value,
        'currency' => 'EUR',
    ]);

    $invoice_line = $invoice->lines()->create([
        'line_no' => 1,
        'description' => 'Part',
        'quantity' => 2,
        'unit_price' => 10,
    ]);

    $invoice_line->delivery_note_lines()->attach($dn_line->id, ['quantity' => 2]);

    expect(fn () => $invoice->update(['posted_at' => now()]))
        ->toThrow(ValidationException::class);
});

it('rejects cumulative invoicing above delivered quantity across posted invoices', function (): void {
    $company = createInvoicePostingCompany('inv-ddt-cum');

    $warehouse = Warehouse::query()->create([
        'company_id' => $company->id,
        'name' => 'WH',
        'code' => 'WH4',
    ]);

    $item = Item::query()->create([
        'company_id' => $company->id,
        'name' => 'Part',
        'sku' => 'P-DDT4',
        'uom' => 'pcs',
        'costing_method' => 'weighted_avg',
    ]);

    app(StockMovementService::class)->recordInbound($company->id, $item->id, $warehouse->id, 30, '1.0000');

    $note = DeliveryNote::query()->create([
        'company_id' => $company->id,
        'reference' => 'DDT-CUM',
    ]);

    $dn_line = DeliveryNoteLine::query()->create([
        'company_id' => $company->id,
        'delivery_note_id' => $note->id,
        'item_id' => $item->id,
        'warehouse_id' => $warehouse->id,
        'quantity' => 6,
    ]);

    $note->update(['posted_at' => now()]);

    $first = Invoice::query()->create([
        'company_id' => $company->id,
        'direction' => InvoiceDirection::Sale,
        'invoice_type' => InvoiceType::Invoice->value,
        'currency' => 'EUR',
    ]);
    $first_line = $first->lines()->create([
        'line_no' => 1,
        'description' => 'First',
        'quantity' => 4,
        'unit_price' => 10,
    ]);
    $first_line->delivery_note_lines()->attach($dn_line->id, ['quantity' => 4]);
    $first->update(['posted_at' => now()]);

    $second = Invoice::query()->create([
        'company_id' => $company->id,
        'direction' => InvoiceDirection::Sale,
        'invoice_type' => InvoiceType::Invoice->value,
        'currency' => 'EUR',
    ]);
    $second_line = $second->lines()->create([
        'line_no' => 1,
        'description' => 'Second',
        'quantity' => 3,
        'unit_price' => 10,
    ]);
    $second_line->delivery_note_lines()->attach($dn_line->id, ['quantity' => 3]);

    expect(fn () => $second->update(['posted_at' => now()]))
        ->toThrow(ValidationException::class);
});

it('persists matched status when posting a purchase invoice linked to a PO line', function (): void {
    $company = createInvoicePostingCompany('inv-3wm-ok');

    $party = Party::query()->create([
        'company_id' => $company->id,
        'name' => 'Supplier',
        'is_supplier' => true,
    ]);

    $po = PurchaseOrder::query()->create([
        'company_id' => $company->id,
        'party_id' => $party->id,
        'currency' => 'EUR',
        'status' => 'draft',
    ]);

    $po_line = PurchaseOrderLine::query()->create([
        'purchase_order_id' => $po->id,
        'name' => 'Widget',
        'qty_ordered' => 10,
        'qty_received' => 0,
        'unit_price' => 25.00,
    ]);

    $invoice = Invoice::query()->create([
        'company_id' => $company->id,
        'direction' => InvoiceDirection::Purchase,
        'invoice_type' => InvoiceType::Invoice->value,
        'currency' => 'EUR',
    ]);

    $invoice_line = $invoice->lines()->create([
        'line_no' => 1,
        'description' => 'Widget',
        'quantity' => 10,
        'unit_price' => 25.00,
        'purchase_order_line_id' => $po_line->id,
    ]);

    $invoice->update(['posted_at' => now()]);

    $invoice_line->refresh();

    expect($invoice->fresh()->journal_entry_id)->not->toBeNull()
        ->and($invoice_line->match_status)->toBe(MatchStatus::Matched)
        ->and($invoice_line->match_discrepancy)->toBeNull();
});

it('allows purchase invoice posting within company-configured three-way tolerance', function (): void {
    $company = createInvoicePostingCompany('inv-3wm-tol');
    $company->settings = [
        'erp' => [
            'three_way_match' => [
                'price_tolerance_percent' => 25,
                'qty_tolerance_percent' => 0,
            ],
        ],
    ];
    $company->save();

    $party = Party::query()->create([
        'company_id' => $company->id,
        'name' => 'Supplier',
        'is_supplier' => true,
    ]);

    $po = PurchaseOrder::query()->create([
        'company_id' => $company->id,
        'party_id' => $party->id,
        'currency' => 'EUR',
        'status' => 'draft',
    ]);

    $po_line = PurchaseOrderLine::query()->create([
        'purchase_order_id' => $po->id,
        'name' => 'Widget',
        'qty_ordered' => 10,
        'qty_received' => 0,
        'unit_price' => 100.00,
    ]);

    $invoice = Invoice::query()->create([
        'company_id' => $company->id,
        'direction' => InvoiceDirection::Purchase,
        'invoice_type' => InvoiceType::Invoice->value,
        'currency' => 'EUR',
    ]);

    $invoice_line = $invoice->lines()->create([
        'line_no' => 1,
        'description' => 'Widget',
        'quantity' => 10,
        'unit_price' => 120.00,
        'purchase_order_line_id' => $po_line->id,
    ]);

    $invoice->update(['posted_at' => now()]);

    $invoice_line->refresh();

    expect($invoice_line->match_status)->toBe(MatchStatus::Tolerance);
});

it('blocks purchase invoice posting when three-way match exceeds tolerance', function (): void {
    $company = createInvoicePostingCompany('inv-3wm-fail');

    $party = Party::query()->create([
        'company_id' => $company->id,
        'name' => 'Supplier',
        'is_supplier' => true,
    ]);

    $po = PurchaseOrder::query()->create([
        'company_id' => $company->id,
        'party_id' => $party->id,
        'currency' => 'EUR',
        'status' => 'draft',
    ]);

    $po_line = PurchaseOrderLine::query()->create([
        'purchase_order_id' => $po->id,
        'name' => 'Widget',
        'qty_ordered' => 10,
        'qty_received' => 0,
        'unit_price' => 25.00,
    ]);

    $invoice = Invoice::query()->create([
        'company_id' => $company->id,
        'direction' => InvoiceDirection::Purchase,
        'invoice_type' => InvoiceType::Invoice->value,
        'currency' => 'EUR',
    ]);

    $invoice->lines()->create([
        'line_no' => 1,
        'description' => 'Widget',
        'quantity' => 10,
        'unit_price' => 30.00,
        'purchase_order_line_id' => $po_line->id,
    ]);

    expect(fn () => $invoice->update(['posted_at' => now()]))
        ->toThrow(ValidationException::class);
});

it('allows forced three-way match when posting a purchase invoice', function (): void {
    $company = createInvoicePostingCompany('inv-3wm-force');

    $party = Party::query()->create([
        'company_id' => $company->id,
        'name' => 'Supplier',
        'is_supplier' => true,
    ]);

    $po = PurchaseOrder::query()->create([
        'company_id' => $company->id,
        'party_id' => $party->id,
        'currency' => 'EUR',
        'status' => 'draft',
    ]);

    $po_line = PurchaseOrderLine::query()->create([
        'purchase_order_id' => $po->id,
        'name' => 'Widget',
        'qty_ordered' => 10,
        'qty_received' => 0,
        'unit_price' => 25.00,
    ]);

    $invoice = Invoice::query()->create([
        'company_id' => $company->id,
        'direction' => InvoiceDirection::Purchase,
        'invoice_type' => InvoiceType::Invoice->value,
        'currency' => 'EUR',
    ]);

    $invoice_line = $invoice->lines()->create([
        'line_no' => 1,
        'description' => 'Widget',
        'quantity' => 10,
        'unit_price' => 30.00,
        'purchase_order_line_id' => $po_line->id,
    ]);

    $invoice->forceThreeWayMatchOnPosting = true;
    $invoice->update(['posted_at' => now()]);

    $invoice_line->refresh();

    expect($invoice_line->match_status)->toBe(MatchStatus::Forced)
        ->and($invoice_line->match_discrepancy)->toHaveKey('po_price');
});

it('blocks posting a sale invoice into a closed fiscal period', function (): void {
    $company = createInvoicePostingCompany('inv-closed-period');
    $fiscal_year = FiscalYear::query()->where('company_id', $company->id)->firstOrFail();

    FiscalPeriod::query()->create([
        'fiscal_year_id' => $fiscal_year->id,
        'period_no' => (int) now()->format('n'),
        'start_date' => now()->startOfMonth()->toDateString(),
        'end_date' => now()->endOfMonth()->toDateString(),
        'is_closed' => true,
    ]);

    $invoice = Invoice::query()->create([
        'company_id' => $company->id,
        'direction' => InvoiceDirection::Sale,
        'invoice_type' => InvoiceType::Invoice->value,
        'currency' => 'EUR',
    ]);
    $invoice->lines()->create([
        'line_no' => 1,
        'description' => 'Part',
        'quantity' => 1,
        'unit_price' => 10,
    ]);

    expect(fn () => $invoice->update(['posted_at' => now()]))
        ->toThrow(PostingToClosedFiscalPeriodException::class);

    expect($invoice->fresh()->journal_entry_id)->toBeNull();
});

it('blocks posting when a non-solar fiscal period covers the posting date', function (): void {
    $company = Company::query()->create([
        'slug' => 'inv-non-solar-period',
        'name' => 'Invoice Non Solar Period',
        'fiscal_country' => 'IT',
        'default_currency' => 'EUR',
    ]);
    FiscalYear::query()->create([
        'company_id' => $company->id,
        'year' => 2026,
        'start_date' => '2026-01-01',
        'end_date' => '2026-12-31',
    ]);
    $fiscal_year = FiscalYear::query()->create([
        'company_id' => $company->id,
        'year' => 2027,
        'start_date' => '2026-07-01',
        'end_date' => '2027-06-30',
    ]);

    FiscalPeriod::query()->create([
        'fiscal_year_id' => $fiscal_year->id,
        'period_no' => 2,
        'start_date' => '2026-08-01',
        'end_date' => '2026-08-31',
        'is_closed' => true,
    ]);

    $invoice = Invoice::query()->create([
        'company_id' => $company->id,
        'direction' => InvoiceDirection::Sale,
        'invoice_type' => InvoiceType::Invoice->value,
        'currency' => 'EUR',
    ]);
    $invoice->lines()->create([
        'line_no' => 1,
        'description' => 'Part',
        'quantity' => 1,
        'unit_price' => 10,
    ]);

    expect(fn () => $invoice->update(['posted_at' => '2026-08-15']))
        ->toThrow(PostingToClosedFiscalPeriodException::class);

    expect($invoice->fresh()->journal_entry_id)->toBeNull();
});

it('posts a sale invoice into an open fiscal period', function (): void {
    $company = createInvoicePostingCompany('inv-open-period');
    $fiscal_year = FiscalYear::query()->where('company_id', $company->id)->firstOrFail();

    FiscalPeriod::query()->create([
        'fiscal_year_id' => $fiscal_year->id,
        'period_no' => (int) now()->format('n'),
        'start_date' => now()->startOfMonth()->toDateString(),
        'end_date' => now()->endOfMonth()->toDateString(),
        'is_closed' => false,
    ]);

    $invoice = Invoice::query()->create([
        'company_id' => $company->id,
        'direction' => InvoiceDirection::Sale,
        'invoice_type' => InvoiceType::Invoice->value,
        'currency' => 'EUR',
    ]);
    $invoice->lines()->create([
        'line_no' => 1,
        'description' => 'Part',
        'quantity' => 1,
        'unit_price' => 10,
    ]);

    $invoice->update(['posted_at' => now()]);

    expect($invoice->fresh()->journal_entry_id)->not->toBeNull();
});

it('snapshots taxes and resolves sales order lines without a query per invoice line', function (): void {
    [$company, $invoice, $tax_code] = erpInvoicePostingFixtureWithRepeatedTaxCode();

    $order = SalesOrder::query()->create([
        'company_id' => $company->id,
        'party_id' => Party::query()->where('company_id', $company->id)->value('id'),
        'currency' => 'EUR',
        'status' => SalesOrderStatus::Confirmed,
    ]);

    $so_lines = [];

    for ($i = 1; $i <= 6; $i++) {
        $so_lines[$i] = SalesOrderLine::query()->create([
            'sales_order_id' => $order->id,
            'name' => 'Part ' . $i,
            'qty_ordered' => 5,
            'qty_delivered' => 0,
            'qty_invoiced' => 0,
            'status' => SalesOrderLineStatus::Open,
        ]);

        InvoiceLine::query()->create([
            'invoice_id' => $invoice->id,
            'line_no' => $i,
            'sales_order_line_id' => $so_lines[$i]->id,
            'description' => 'Part ' . $i,
            'quantity' => '2.0000',
            'unit_price' => '10.0000',
            'tax_code_id' => $tax_code->id,
        ]);
    }

    $connection = $invoice->getConnection();
    $connection->flushQueryLog();
    $connection->enableQueryLog();

    try {
        app(InvoicePostingService::class)->post($invoice);
        $queries = collect($connection->getQueryLog())->pluck('query');
    } finally {
        $connection->disableQueryLog();
        $connection->flushQueryLog();
    }

    $invoice_lines_table = (new InvoiceLine)->getTable();
    $so_lines_table = (new SalesOrderLine)->getTable();

    $tax_snapshot_updates = $queries->filter(
        static fn (string $query): bool => str_starts_with(mb_strtolower($query), 'update')
            && str_contains($query, $invoice_lines_table)
            && str_contains($query, 'tax_label'),
    );
    $so_line_lookups_by_key = $queries->filter(
        static fn (string $query): bool => str_starts_with(mb_strtolower($query), 'select *')
            && str_contains($query, $so_lines_table)
            && ! str_contains($query, 'sales_order_id'),
    );

    expect($tax_snapshot_updates)->toHaveCount(1)
        ->and($so_line_lookups_by_key)->toHaveCount(1)
        ->and(InvoiceLine::query()->where('invoice_id', $invoice->id)->pluck('tax_code')->unique()->all())->toBe(['VAT22-PRELOAD'])
        ->and(SalesOrderLine::query()->whereKey(collect($so_lines)->pluck('id'))->pluck('qty_invoiced')->map(static fn (mixed $qty): string => (string) $qty)->unique()->all())->toBe(['2.0000']);
});
