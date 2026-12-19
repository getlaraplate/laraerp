<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Laraplate\ERP\Casts\DeliveryNoteDirection;
use Laraplate\ERP\Casts\InvoiceDirection;
use Laraplate\ERP\Casts\InvoiceType;
use Laraplate\ERP\Casts\SalesOrderLineStatus;
use Laraplate\ERP\Casts\SalesOrderStatus;
use Laraplate\ERP\Models\Company;
use Laraplate\ERP\Models\DeliveryNote;
use Laraplate\ERP\Models\DeliveryNoteLine;
use Laraplate\ERP\Models\FiscalYear;
use Laraplate\ERP\Models\GoodsReceipt;
use Laraplate\ERP\Models\GoodsReceiptLine;
use Laraplate\ERP\Models\Invoice;
use Laraplate\ERP\Models\Item;
use Laraplate\ERP\Models\JournalEntry;
use Laraplate\ERP\Models\Party;
use Laraplate\ERP\Models\SalesOrder;
use Laraplate\ERP\Models\SalesOrderLine;
use Laraplate\ERP\Models\StockMovement;
use Laraplate\ERP\Models\Warehouse;
use Laraplate\ERP\Services\Accounting\InvoicePostingService;
use Laraplate\ERP\Services\Inventory\DeliveryNoteInventoryService;
use Laraplate\ERP\Services\Inventory\GoodsReceiptInventoryService;
use Laraplate\ERP\Services\Inventory\StockMovementService;

uses(RefreshDatabase::class);

function postingIdempotencyCompany(string $slug): Company
{
    $company = Company::query()->create([
        'slug' => $slug,
        'name' => 'Posting Idempotency Co',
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

it('posts an invoice once even when the first caller never saves the marker', function (): void {
    $company = postingIdempotencyCompany('posting-idem-invoice');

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
    app(InvoicePostingService::class)->post($invoice);

    $concurrent_caller = Invoice::query()->findOrFail($invoice->id);
    $concurrent_caller->posted_at = now()->toImmutable();
    app(InvoicePostingService::class)->post($concurrent_caller);

    $persisted = Invoice::query()->findOrFail($invoice->id);

    expect(JournalEntry::query()->withoutGlobalScopes()->count())->toBe(1)
        ->and($persisted->journal_entry_id)->not->toBeNull()
        ->and($persisted->journal_entry_id)->toBe($invoice->journal_entry_id)
        ->and($persisted->reference)->not->toBeNull()
        ->and($persisted->reference)->toBe($invoice->reference);
});

it('posts delivery note inventory once even when the first caller never saves the marker', function (): void {
    $company = postingIdempotencyCompany('posting-idem-ddt');

    $warehouse = Warehouse::query()->create([
        'company_id' => $company->id,
        'name' => 'Main WH',
        'code' => 'MAIN',
    ]);

    $item = Item::query()->create([
        'company_id' => $company->id,
        'name' => 'Widget',
        'sku' => 'WID-1',
        'uom' => 'pcs',
        'costing_method' => 'weighted_avg',
    ]);

    app(StockMovementService::class)->recordInbound($company->id, $item->id, $warehouse->id, 10, '2.0000');

    $note = DeliveryNote::query()->create([
        'company_id' => $company->id,
        'reference' => 'DDT-IDEM-1',
    ]);

    DeliveryNoteLine::query()->create([
        'company_id' => $company->id,
        'delivery_note_id' => $note->id,
        'item_id' => $item->id,
        'warehouse_id' => $warehouse->id,
        'quantity' => 3,
    ]);

    $note->posted_at = now()->toImmutable();
    app(DeliveryNoteInventoryService::class)->postInventory($note);

    $concurrent_caller = DeliveryNote::query()->findOrFail($note->id);
    $concurrent_caller->posted_at = now()->toImmutable();
    app(DeliveryNoteInventoryService::class)->postInventory($concurrent_caller);

    $note_movements = StockMovement::query()
        ->where('company_id', $company->id)
        ->where('source_type', (new DeliveryNoteLine)->getMorphClass())
        ->count();

    expect($note_movements)->toBe(1)
        ->and(DeliveryNote::query()->findOrFail($note->id)->inventory_posted_at)->not->toBeNull();
});

it('posts goods receipt inventory once even when the first caller never saves the marker', function (): void {
    $company = postingIdempotencyCompany('posting-idem-gr');

    $warehouse = Warehouse::query()->create([
        'company_id' => $company->id,
        'name' => 'Main WH',
        'code' => 'MAIN',
    ]);

    $item = Item::query()->create([
        'company_id' => $company->id,
        'name' => 'Bolt',
        'sku' => 'BOLT-1',
        'uom' => 'pcs',
        'costing_method' => 'weighted_avg',
    ]);

    $receipt = GoodsReceipt::query()->create([
        'company_id' => $company->id,
        'reference' => 'GR-IDEM-1',
    ]);

    GoodsReceiptLine::query()->create([
        'company_id' => $company->id,
        'goods_receipt_id' => $receipt->id,
        'item_id' => $item->id,
        'warehouse_id' => $warehouse->id,
        'quantity' => 5,
        'unit_cost' => '2.0000',
    ]);

    $receipt->posted_at = now()->toImmutable();
    app(GoodsReceiptInventoryService::class)->postInventory($receipt);

    $concurrent_caller = GoodsReceipt::query()->findOrFail($receipt->id);
    $concurrent_caller->posted_at = now()->toImmutable();
    app(GoodsReceiptInventoryService::class)->postInventory($concurrent_caller);

    $receipt_movements = StockMovement::query()
        ->where('company_id', $company->id)
        ->where('source_type', (new GoodsReceiptLine)->getMorphClass())
        ->count();

    expect($receipt_movements)->toBe(1)
        ->and($receipt->inventory_posted_at)->not->toBeNull()
        ->and(GoodsReceipt::query()->findOrFail($receipt->id)->inventory_posted_at)->not->toBeNull();
});

it('unposts outbound delivery note inventory once even when the first caller never saves the marker', function (): void {
    $company = postingIdempotencyCompany('posting-idem-ddt-unpost');

    $warehouse = Warehouse::query()->create([
        'company_id' => $company->id,
        'name' => 'Main WH',
        'code' => 'MAIN',
    ]);

    $item = Item::query()->create([
        'company_id' => $company->id,
        'name' => 'Widget',
        'sku' => 'WID-U',
        'uom' => 'pcs',
        'costing_method' => 'weighted_avg',
    ]);

    app(StockMovementService::class)->recordInbound($company->id, $item->id, $warehouse->id, 10, '2.0000');

    $note = DeliveryNote::query()->create([
        'company_id' => $company->id,
        'reference' => 'DDT-IDEM-U',
    ]);

    DeliveryNoteLine::query()->create([
        'company_id' => $company->id,
        'delivery_note_id' => $note->id,
        'item_id' => $item->id,
        'warehouse_id' => $warehouse->id,
        'quantity' => 3,
    ]);

    $note->update(['posted_at' => now()]);

    $first_caller = DeliveryNote::query()->findOrFail($note->id);
    $first_caller->posted_at = null;
    app(DeliveryNoteInventoryService::class)->unpostInventory($first_caller);

    $concurrent_caller = DeliveryNote::query()->findOrFail($note->id);
    $concurrent_caller->posted_at = null;
    app(DeliveryNoteInventoryService::class)->unpostInventory($concurrent_caller);

    $restoring_movements = StockMovement::query()
        ->where('company_id', $company->id)
        ->where('source_type', (new DeliveryNoteLine)->getMorphClass())
        ->where('direction', 'in')
        ->count();

    expect($restoring_movements)->toBe(1)
        ->and($first_caller->inventory_posted_at)->toBeNull()
        ->and(DeliveryNote::query()->findOrFail($note->id)->inventory_posted_at)->toBeNull();
});

it('unposts inbound delivery note inventory once even when the first caller never saves the marker', function (): void {
    $company = postingIdempotencyCompany('posting-idem-ddt-in-unpost');

    $warehouse = Warehouse::query()->create([
        'company_id' => $company->id,
        'name' => 'Returns WH',
        'code' => 'RET',
    ]);

    $item = Item::query()->create([
        'company_id' => $company->id,
        'name' => 'Returned Part',
        'sku' => 'RET-IDEM',
        'uom' => 'pcs',
        'costing_method' => 'weighted_avg',
    ]);

    app(StockMovementService::class)->recordInbound($company->id, $item->id, $warehouse->id, 10, '3.2500');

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
        'name' => 'Returned Part',
        'qty_ordered' => 4,
        'qty_delivered' => 0,
        'qty_invoiced' => 0,
        'status' => SalesOrderLineStatus::Open,
    ]);

    $outbound_note = DeliveryNote::query()->create([
        'company_id' => $company->id,
        'sales_order_id' => $order->id,
        'reference' => 'DDT-OUT-IDEM',
    ]);

    DeliveryNoteLine::query()->create([
        'company_id' => $company->id,
        'delivery_note_id' => $outbound_note->id,
        'item_id' => $item->id,
        'warehouse_id' => $warehouse->id,
        'quantity' => 4,
        'sales_order_line_id' => $so_line->id,
    ]);

    $outbound_note->update(['posted_at' => now()]);

    $note = DeliveryNote::query()->create([
        'company_id' => $company->id,
        'direction' => DeliveryNoteDirection::Inbound,
        'reference' => 'DDT-IN-IDEM',
    ]);

    DeliveryNoteLine::query()->create([
        'company_id' => $company->id,
        'delivery_note_id' => $note->id,
        'item_id' => $item->id,
        'warehouse_id' => $warehouse->id,
        'quantity' => 2,
        'sales_order_line_id' => $so_line->id,
    ]);

    $note->update(['posted_at' => now()]);

    $first_caller = DeliveryNote::query()->findOrFail($note->id);
    $first_caller->posted_at = null;
    app(DeliveryNoteInventoryService::class)->unpostInventory($first_caller);

    $concurrent_caller = DeliveryNote::query()->findOrFail($note->id);
    $concurrent_caller->posted_at = null;
    app(DeliveryNoteInventoryService::class)->unpostInventory($concurrent_caller);

    $outbound_movements = StockMovement::query()
        ->where('company_id', $company->id)
        ->where('source_type', (new DeliveryNoteLine)->getMorphClass())
        ->where('direction', 'out')
        ->count();

    expect($outbound_movements)->toBe(2)
        ->and($first_caller->inventory_posted_at)->toBeNull()
        ->and(DeliveryNote::query()->findOrFail($note->id)->inventory_posted_at)->toBeNull();
});
