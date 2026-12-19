<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Laraplate\Core\Models\OutboxEvent;
use Laraplate\ERP\Casts\DeliveryNoteDirection;
use Laraplate\ERP\Casts\InvoiceDirection;
use Laraplate\ERP\Casts\InvoiceType;
use Laraplate\ERP\Casts\ReturnStatus;
use Laraplate\ERP\Casts\StockMovementDirection;
use Laraplate\ERP\Models\Company;
use Laraplate\ERP\Models\DeliveryNoteLine;
use Laraplate\ERP\Models\GoodsReceipt;
use Laraplate\ERP\Models\GoodsReceiptLine;
use Laraplate\ERP\Models\Invoice;
use Laraplate\ERP\Models\Item;
use Laraplate\ERP\Models\Party;
use Laraplate\ERP\Models\PurchaseOrder;
use Laraplate\ERP\Models\PurchaseOrderLine;
use Laraplate\ERP\Models\StockLevel;
use Laraplate\ERP\Models\StockMovement;
use Laraplate\ERP\Models\SupplierReturn;
use Laraplate\ERP\Models\Warehouse;
use Laraplate\ERP\Services\Company\ErpCompanySettings;
use Laraplate\ERP\Services\Inventory\StockMovementService;
use Laraplate\ERP\Services\Returns\SupplierReturnService;

uses(RefreshDatabase::class);

function createSupplierReturnFixtures(): array
{
    $company = Company::query()->create([
        'slug' => 'supplier-return',
        'name' => 'Supplier Return',
        'fiscal_country' => 'IT',
        'default_currency' => 'EUR',
    ]);
    $party = Party::query()->create([
        'company_id' => $company->id,
        'name' => 'Supplier',
        'is_supplier' => true,
    ]);
    $warehouse = Warehouse::query()->create([
        'company_id' => $company->id,
        'name' => 'Main',
        'code' => 'MAIN',
    ]);
    $item = Item::query()->create([
        'company_id' => $company->id,
        'name' => 'Supplier item',
        'sku' => 'SUP-1',
        'uom' => 'pcs',
        'costing_method' => 'weighted_avg',
    ]);

    app(StockMovementService::class)->recordInbound($company->id, $item->id, $warehouse->id, 5, '10.0000');

    return [$company, $party, $warehouse, $item];
}

it('approves supplier returns from draft', function (): void {
    [$company, $party, $warehouse, $item] = createSupplierReturnFixtures();

    $supplier_return = SupplierReturn::query()->create([
        'company_id' => $company->id,
        'party_id' => $party->id,
        'status' => ReturnStatus::Draft,
    ]);
    $supplier_return->lines()->create([
        'company_id' => $company->id,
        'item_id' => $item->id,
        'warehouse_id' => $warehouse->id,
        'quantity' => 1,
    ]);

    $approved = app(SupplierReturnService::class)->approve($supplier_return);

    expect($approved->status)->toBe(ReturnStatus::Approved);
});

it('rejects approval when return party is not a supplier', function (): void {
    [$company, , $warehouse, $item] = createSupplierReturnFixtures();
    $party = Party::query()->create([
        'company_id' => $company->id,
        'name' => 'Customer only',
        'is_customer' => true,
    ]);

    $supplier_return = SupplierReturn::query()->create([
        'company_id' => $company->id,
        'party_id' => $party->id,
        'status' => ReturnStatus::Draft,
    ]);
    $supplier_return->lines()->create([
        'company_id' => $company->id,
        'item_id' => $item->id,
        'warehouse_id' => $warehouse->id,
        'quantity' => 1,
    ]);

    expect(fn () => app(SupplierReturnService::class)->approve($supplier_return))
        ->toThrow(ValidationException::class);
});

it('records outbound stock when completing approved supplier returns', function (): void {
    [$company, $party, $warehouse, $item] = createSupplierReturnFixtures();

    $supplier_return = SupplierReturn::query()->create([
        'company_id' => $company->id,
        'party_id' => $party->id,
        'status' => ReturnStatus::Approved,
    ]);
    $supplier_return_line = $supplier_return->lines()->create([
        'company_id' => $company->id,
        'item_id' => $item->id,
        'warehouse_id' => $warehouse->id,
        'quantity' => 2,
    ]);

    $processed = app(SupplierReturnService::class)->complete($supplier_return);

    $level = StockLevel::query()
        ->where('company_id', $company->id)
        ->where('item_id', $item->id)
        ->where('warehouse_id', $warehouse->id)
        ->firstOrFail();

    expect($processed->status)->toBe(ReturnStatus::Processed)
        ->and($processed->processed_at)->not->toBeNull()
        ->and($processed->delivery_note_id)->not->toBeNull()
        ->and((string) $level->quantity)->toBe('3.0000');

    $delivery_note = $processed->delivery_note()->firstOrFail();
    $delivery_note_line = $delivery_note->lines()->firstOrFail();
    $movement = StockMovement::query()
        ->where('source_type', (new DeliveryNoteLine)->getMorphClass())
        ->where('source_id', $delivery_note_line->id)
        ->where('direction', StockMovementDirection::Out)
        ->firstOrFail();

    expect($delivery_note->direction)->toBe(DeliveryNoteDirection::Outbound)
        ->and($delivery_note->posted_at)->not->toBeNull()
        ->and($delivery_note->inventory_posted_at)->not->toBeNull()
        ->and($delivery_note->cogs_journal_entry_id)->toBeNull()
        ->and(OutboxEvent::query()
            ->where('event_type', 'erp.supplier-return.completed')
            ->where('aggregate_id', (string) $supplier_return->id)
            ->exists())->toBeTrue()
        ->and($supplier_return_line->fresh()->delivery_note_line_id)->toBe($delivery_note_line->id)
        ->and((string) $movement->quantity)->toBe('2.0000');
});

it('tracks returned quantities on supplier source lines', function (): void {
    [$company, $party, $warehouse, $item] = createSupplierReturnFixtures();

    $purchase_order = PurchaseOrder::query()->create([
        'company_id' => $company->id,
        'party_id' => $party->id,
        'currency' => 'EUR',
        'status' => 'received',
    ]);
    $purchase_order_line = PurchaseOrderLine::query()->create([
        'purchase_order_id' => $purchase_order->id,
        'item_id' => $item->id,
        'name' => 'Supplier item',
        'qty_ordered' => 5,
        'qty_received' => 5,
    ]);
    $goods_receipt = GoodsReceipt::query()->create([
        'company_id' => $company->id,
        'purchase_order_id' => $purchase_order->id,
        'reference' => 'GR-RET-1',
    ]);
    $goods_receipt_line = GoodsReceiptLine::query()->create([
        'company_id' => $company->id,
        'goods_receipt_id' => $goods_receipt->id,
        'item_id' => $item->id,
        'warehouse_id' => $warehouse->id,
        'quantity' => 5,
        'unit_cost' => '10.0000',
        'purchase_order_line_id' => $purchase_order_line->id,
    ]);
    $supplier_return = SupplierReturn::query()->create([
        'company_id' => $company->id,
        'party_id' => $party->id,
        'purchase_order_id' => $purchase_order->id,
        'status' => ReturnStatus::Approved,
    ]);
    $supplier_return->lines()->create([
        'company_id' => $company->id,
        'purchase_order_line_id' => $purchase_order_line->id,
        'goods_receipt_line_id' => $goods_receipt_line->id,
        'item_id' => $item->id,
        'warehouse_id' => $warehouse->id,
        'quantity' => 2,
    ]);

    app(SupplierReturnService::class)->complete($supplier_return);

    expect((string) $purchase_order_line->fresh()->qty_returned)->toBe('2.0000')
        ->and((string) $goods_receipt_line->fresh()->qty_returned)->toBe('2.0000');
});

it('reverses processed supplier returns before fiscal note creation', function (): void {
    [$company, $party, $warehouse, $item] = createSupplierReturnFixtures();

    $purchase_order = PurchaseOrder::query()->create([
        'company_id' => $company->id,
        'party_id' => $party->id,
        'currency' => 'EUR',
        'status' => 'received',
    ]);
    $purchase_order_line = PurchaseOrderLine::query()->create([
        'purchase_order_id' => $purchase_order->id,
        'item_id' => $item->id,
        'name' => 'Supplier item',
        'qty_ordered' => 5,
        'qty_received' => 5,
    ]);
    $goods_receipt = GoodsReceipt::query()->create([
        'company_id' => $company->id,
        'purchase_order_id' => $purchase_order->id,
        'reference' => 'GR-REV-1',
    ]);
    $goods_receipt_line = GoodsReceiptLine::query()->create([
        'company_id' => $company->id,
        'goods_receipt_id' => $goods_receipt->id,
        'item_id' => $item->id,
        'warehouse_id' => $warehouse->id,
        'quantity' => 5,
        'unit_cost' => '10.0000',
        'purchase_order_line_id' => $purchase_order_line->id,
    ]);
    $supplier_return = SupplierReturn::query()->create([
        'company_id' => $company->id,
        'party_id' => $party->id,
        'purchase_order_id' => $purchase_order->id,
        'status' => ReturnStatus::Approved,
    ]);
    $supplier_return->lines()->create([
        'company_id' => $company->id,
        'purchase_order_line_id' => $purchase_order_line->id,
        'goods_receipt_line_id' => $goods_receipt_line->id,
        'item_id' => $item->id,
        'warehouse_id' => $warehouse->id,
        'quantity' => 2,
    ]);

    $service = app(SupplierReturnService::class);
    $processed = $service->complete($supplier_return);
    $reversed = $service->reverseProcessed($processed);
    $delivery_note = $processed->delivery_note()->firstOrFail()->fresh();
    $level = StockLevel::query()
        ->where('company_id', $company->id)
        ->where('item_id', $item->id)
        ->where('warehouse_id', $warehouse->id)
        ->firstOrFail();

    expect($reversed->status)->toBe(ReturnStatus::Approved)
        ->and($reversed->processed_at)->toBeNull()
        ->and($delivery_note->posted_at)->toBeNull()
        ->and($delivery_note->inventory_posted_at)->toBeNull()
        ->and((string) $purchase_order_line->fresh()->qty_returned)->toBe('0.0000')
        ->and((string) $goods_receipt_line->fresh()->qty_returned)->toBe('0.0000')
        ->and((string) $level->fresh()->quantity)->toBe('5.0000');
});

it('blocks reversing processed supplier returns with linked debit notes', function (): void {
    [$company, $party, $warehouse, $item] = createSupplierReturnFixtures();

    $purchase_order = PurchaseOrder::query()->create([
        'company_id' => $company->id,
        'party_id' => $party->id,
        'currency' => 'EUR',
        'status' => 'received',
    ]);
    $purchase_order_line = PurchaseOrderLine::query()->create([
        'purchase_order_id' => $purchase_order->id,
        'item_id' => $item->id,
        'name' => 'Returned supplier item',
        'qty_ordered' => 5,
        'qty_received' => 5,
        'unit_price' => '11.5000',
    ]);
    $purchase_invoice = Invoice::query()->create([
        'company_id' => $company->id,
        'party_id' => $party->id,
        'direction' => InvoiceDirection::Purchase,
        'invoice_type' => InvoiceType::Invoice,
        'currency' => 'EUR',
    ]);
    $purchase_invoice_line = $purchase_invoice->lines()->create([
        'line_no' => 1,
        'description' => 'Returned supplier item',
        'quantity' => 5,
        'unit_price' => '13.2500',
        'purchase_order_line_id' => $purchase_order_line->id,
    ]);
    $supplier_return = SupplierReturn::query()->create([
        'company_id' => $company->id,
        'party_id' => $party->id,
        'purchase_order_id' => $purchase_order->id,
        'status' => ReturnStatus::Approved,
    ]);
    $supplier_return->lines()->create([
        'company_id' => $company->id,
        'purchase_order_line_id' => $purchase_order_line->id,
        'invoice_line_id' => $purchase_invoice_line->id,
        'item_id' => $item->id,
        'warehouse_id' => $warehouse->id,
        'quantity' => 2,
    ]);

    $service = app(SupplierReturnService::class);
    $processed = $service->complete($supplier_return);
    $service->createDebitNote($processed);

    expect(fn () => $service->reverseProcessed($processed->fresh()))
        ->toThrow(ValidationException::class);
});

it('rejects completing supplier returns before approval', function (): void {
    [$company, $party, $warehouse, $item] = createSupplierReturnFixtures();

    $supplier_return = SupplierReturn::query()->create([
        'company_id' => $company->id,
        'party_id' => $party->id,
        'status' => ReturnStatus::Draft,
    ]);
    $supplier_return->lines()->create([
        'company_id' => $company->id,
        'item_id' => $item->id,
        'warehouse_id' => $warehouse->id,
        'quantity' => 1,
    ]);

    expect(fn () => app(SupplierReturnService::class)->complete($supplier_return))
        ->toThrow(ValidationException::class);
});

it('cancels draft supplier returns', function (): void {
    [$company, $party, $warehouse, $item] = createSupplierReturnFixtures();

    $supplier_return = SupplierReturn::query()->create([
        'company_id' => $company->id,
        'party_id' => $party->id,
        'status' => ReturnStatus::Draft,
    ]);
    $supplier_return->lines()->create([
        'company_id' => $company->id,
        'item_id' => $item->id,
        'warehouse_id' => $warehouse->id,
        'quantity' => 1,
    ]);

    $cancelled = app(SupplierReturnService::class)->cancel($supplier_return);

    expect($cancelled->status)->toBe(ReturnStatus::Cancelled);
});

it('creates a manual debit note draft for processed supplier returns from purchase invoice lines', function (): void {
    [$company, $party, $warehouse, $item] = createSupplierReturnFixtures();

    $purchase_order = PurchaseOrder::query()->create([
        'company_id' => $company->id,
        'party_id' => $party->id,
        'currency' => 'EUR',
        'status' => 'received',
    ]);
    $returned_purchase_order_line = PurchaseOrderLine::query()->create([
        'purchase_order_id' => $purchase_order->id,
        'item_id' => $item->id,
        'name' => 'Returned supplier item',
        'qty_ordered' => 5,
        'qty_received' => 5,
        'unit_price' => '11.5000',
    ]);
    PurchaseOrderLine::query()->create([
        'purchase_order_id' => $purchase_order->id,
        'item_id' => $item->id,
        'name' => 'Kept supplier item',
        'qty_ordered' => 3,
        'qty_received' => 3,
        'unit_price' => '9.0000',
    ]);
    $purchase_invoice = Invoice::query()->create([
        'company_id' => $company->id,
        'party_id' => $party->id,
        'direction' => InvoiceDirection::Purchase,
        'invoice_type' => InvoiceType::Invoice,
        'currency' => 'EUR',
    ]);
    $returned_invoice_line = $purchase_invoice->lines()->create([
        'line_no' => 1,
        'description' => 'Returned supplier item',
        'quantity' => 5,
        'unit_price' => '13.2500',
        'purchase_order_line_id' => $returned_purchase_order_line->id,
    ]);
    $supplier_return = SupplierReturn::query()->create([
        'company_id' => $company->id,
        'party_id' => $party->id,
        'purchase_order_id' => $purchase_order->id,
        'status' => ReturnStatus::Processed,
        'processed_at' => now(),
    ]);
    $supplier_return->lines()->create([
        'company_id' => $company->id,
        'purchase_order_line_id' => $returned_purchase_order_line->id,
        'invoice_line_id' => $returned_invoice_line->id,
        'item_id' => $item->id,
        'warehouse_id' => $warehouse->id,
        'quantity' => 2,
    ]);

    $debit_note = app(SupplierReturnService::class)->createDebitNote($supplier_return);

    expect($debit_note)->toBeInstanceOf(Invoice::class)
        ->and($debit_note->invoice_type)->toBe(InvoiceType::DebitNote)
        ->and($debit_note->direction)->toBe(InvoiceDirection::Purchase)
        ->and((int) $debit_note->party_id)->toBe((int) $party->id)
        ->and((int) $debit_note->credited_invoice_id)->toBe((int) $purchase_invoice->id)
        ->and((int) $supplier_return->fresh()->debit_note_invoice_id)->toBe((int) $debit_note->id)
        ->and($debit_note->lines()->count())->toBe(1)
        ->and((string) $debit_note->lines()->firstOrFail()->quantity)->toBe('2.0000')
        ->and((string) $debit_note->lines()->firstOrFail()->unit_price)->toBe('13.2500');
});

it('prevents creating duplicate supplier return debit notes', function (): void {
    [$company, $party, $warehouse, $item] = createSupplierReturnFixtures();

    $purchase_order = PurchaseOrder::query()->create([
        'company_id' => $company->id,
        'party_id' => $party->id,
        'currency' => 'EUR',
        'status' => 'received',
    ]);
    $purchase_order_line = PurchaseOrderLine::query()->create([
        'purchase_order_id' => $purchase_order->id,
        'item_id' => $item->id,
        'name' => 'Returned supplier item',
        'qty_ordered' => 5,
        'qty_received' => 5,
        'unit_price' => '11.5000',
    ]);
    $purchase_invoice = Invoice::query()->create([
        'company_id' => $company->id,
        'party_id' => $party->id,
        'direction' => InvoiceDirection::Purchase,
        'invoice_type' => InvoiceType::Invoice,
        'currency' => 'EUR',
    ]);
    $purchase_invoice_line = $purchase_invoice->lines()->create([
        'line_no' => 1,
        'description' => 'Returned supplier item',
        'quantity' => 5,
        'unit_price' => '11.5000',
        'purchase_order_line_id' => $purchase_order_line->id,
    ]);
    $supplier_return = SupplierReturn::query()->create([
        'company_id' => $company->id,
        'party_id' => $party->id,
        'purchase_order_id' => $purchase_order->id,
        'status' => ReturnStatus::Processed,
        'processed_at' => now(),
    ]);
    $supplier_return->lines()->create([
        'company_id' => $company->id,
        'purchase_order_line_id' => $purchase_order_line->id,
        'invoice_line_id' => $purchase_invoice_line->id,
        'item_id' => $item->id,
        'warehouse_id' => $warehouse->id,
        'quantity' => 2,
    ]);

    $service = app(SupplierReturnService::class);
    $service->createDebitNote($supplier_return);

    expect(fn () => $service->createDebitNote($supplier_return->fresh()))
        ->toThrow(ValidationException::class);
});

it('prevents supplier return debit notes without source purchase invoice lines', function (): void {
    [$company, $party, $warehouse, $item] = createSupplierReturnFixtures();

    $purchase_order = PurchaseOrder::query()->create([
        'company_id' => $company->id,
        'party_id' => $party->id,
        'currency' => 'EUR',
        'status' => 'received',
    ]);
    $purchase_order_line = PurchaseOrderLine::query()->create([
        'purchase_order_id' => $purchase_order->id,
        'item_id' => $item->id,
        'name' => 'Returned supplier item',
        'qty_ordered' => 5,
        'qty_received' => 5,
        'unit_price' => '11.5000',
    ]);
    $supplier_return = SupplierReturn::query()->create([
        'company_id' => $company->id,
        'party_id' => $party->id,
        'purchase_order_id' => $purchase_order->id,
        'status' => ReturnStatus::Processed,
        'processed_at' => now(),
    ]);
    $supplier_return->lines()->create([
        'company_id' => $company->id,
        'purchase_order_line_id' => $purchase_order_line->id,
        'item_id' => $item->id,
        'warehouse_id' => $warehouse->id,
        'quantity' => 2,
    ]);

    expect(fn () => app(SupplierReturnService::class)->createDebitNote($supplier_return))
        ->toThrow(ValidationException::class);
});

it('automatically creates a debit note when completing supplier returns if enabled', function (): void {
    [$company, $party, $warehouse, $item] = createSupplierReturnFixtures();

    $company->settings = [
        'erp' => [
            'returns' => [
                'auto_create_notes_on_complete' => true,
            ],
        ],
    ];
    $company->save();

    $purchase_order = PurchaseOrder::query()->create([
        'company_id' => $company->id,
        'party_id' => $party->id,
        'currency' => 'EUR',
        'status' => 'received',
    ]);
    $purchase_order_line = PurchaseOrderLine::query()->create([
        'purchase_order_id' => $purchase_order->id,
        'item_id' => $item->id,
        'name' => 'Returned supplier item',
        'qty_ordered' => 5,
        'qty_received' => 5,
        'unit_price' => '11.5000',
    ]);
    $purchase_invoice = Invoice::query()->create([
        'company_id' => $company->id,
        'party_id' => $party->id,
        'direction' => InvoiceDirection::Purchase,
        'invoice_type' => InvoiceType::Invoice,
        'currency' => 'EUR',
    ]);
    $purchase_invoice_line = $purchase_invoice->lines()->create([
        'line_no' => 1,
        'description' => 'Returned supplier item',
        'quantity' => 5,
        'unit_price' => '13.2500',
        'purchase_order_line_id' => $purchase_order_line->id,
    ]);

    $supplier_return = SupplierReturn::query()->create([
        'company_id' => $company->id,
        'party_id' => $party->id,
        'purchase_order_id' => $purchase_order->id,
        'status' => ReturnStatus::Approved,
    ]);
    $supplier_return->lines()->create([
        'company_id' => $company->id,
        'purchase_order_line_id' => $purchase_order_line->id,
        'invoice_line_id' => $purchase_invoice_line->id,
        'item_id' => $item->id,
        'warehouse_id' => $warehouse->id,
        'quantity' => 2,
        'unit_price' => '12.0000',
    ]);

    $processed = app(SupplierReturnService::class)->complete($supplier_return);
    $debit_note = Invoice::query()->findOrFail((int) $processed->fresh()->debit_note_invoice_id);

    expect($processed->status)->toBe(ReturnStatus::Processed)
        ->and($debit_note->invoice_type)->toBe(InvoiceType::DebitNote)
        ->and($debit_note->direction)->toBe(InvoiceDirection::Purchase)
        ->and((int) $debit_note->credited_invoice_id)->toBe((int) $purchase_invoice->id)
        ->and((string) $debit_note->lines()->firstOrFail()->quantity)->toBe('2.0000')
        ->and((string) $debit_note->lines()->firstOrFail()->unit_price)->toBe('12.0000');
});

it('does not automatically create a debit note when completing supplier returns by default', function (): void {
    [$company, $party, $warehouse, $item] = createSupplierReturnFixtures();

    expect(app(ErpCompanySettings::class)->autoCreateNotesOnComplete($company))->toBeFalse();

    $supplier_return = SupplierReturn::query()->create([
        'company_id' => $company->id,
        'party_id' => $party->id,
        'status' => ReturnStatus::Approved,
    ]);
    $supplier_return->lines()->create([
        'company_id' => $company->id,
        'item_id' => $item->id,
        'warehouse_id' => $warehouse->id,
        'quantity' => 1,
    ]);

    $processed = app(SupplierReturnService::class)->complete($supplier_return);

    expect($processed->status)->toBe(ReturnStatus::Processed)
        ->and($processed->fresh()->debit_note_invoice_id)->toBeNull();
});
