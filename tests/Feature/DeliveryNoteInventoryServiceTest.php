<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Laraplate\ERP\Casts\DeliveryNoteDirection;
use Laraplate\ERP\Casts\SalesOrderLineStatus;
use Laraplate\ERP\Casts\SalesOrderStatus;
use Laraplate\ERP\Models\Company;
use Laraplate\ERP\Models\DeliveryNote;
use Laraplate\ERP\Models\DeliveryNoteLine;
use Laraplate\ERP\Models\Item;
use Laraplate\ERP\Models\JournalEntry;
use Laraplate\ERP\Models\Party;
use Laraplate\ERP\Models\SalesOrder;
use Laraplate\ERP\Models\SalesOrderLine;
use Laraplate\ERP\Models\StockLevel;
use Laraplate\ERP\Models\StockMovement;
use Laraplate\ERP\Models\Warehouse;
use Laraplate\ERP\Services\Inventory\StockMovementService;

uses(RefreshDatabase::class);

it('posts inbound stock for inbound delivery notes without cogs or sales order delivery', function (): void {
    $company = Company::query()->create([
        'slug' => 'ddn-inbound',
        'name' => 'Ddn Inbound',
        'fiscal_country' => 'IT',
        'default_currency' => 'EUR',
    ]);

    $warehouse = Warehouse::query()->create([
        'company_id' => $company->id,
        'name' => 'Returns WH',
        'code' => 'RET',
    ]);

    $item = Item::query()->create([
        'company_id' => $company->id,
        'name' => 'Returned Part',
        'sku' => 'RET-1',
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
        'reference' => 'DDT-OUT-1',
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
        'reference' => 'DDT-IN-1',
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
    $note->refresh();

    $level = StockLevel::query()
        ->where('company_id', $company->id)
        ->where('item_id', $item->id)
        ->where('warehouse_id', $warehouse->id)
        ->firstOrFail();

    expect((string) $level->quantity)->toBe('8.0000')
        ->and(number_format((float) $level->weighted_avg_cost, 4, '.', ''))->toBe('3.2500')
        ->and($note->inventory_posted_at)->not->toBeNull()
        ->and($note->cogs_journal_entry_id)->toBeNull()
        ->and((string) $so_line->fresh()->qty_delivered)->toBe('4.0000')
        ->and(StockMovement::query()
            ->where('company_id', $company->id)
            ->where('source_type', (new DeliveryNoteLine)->getMorphClass())
            ->where('direction', 'in')
            ->count())->toBe(1)
        ->and(StockMovement::query()
            ->where('company_id', $company->id)
            ->where('source_type', (new DeliveryNoteLine)->getMorphClass())
            ->where('direction', 'out')
            ->count())->toBe(1);
});

it('reverts inbound delivery note stock when unposted', function (): void {
    $company = Company::query()->create([
        'slug' => 'ddn-in-unpost',
        'name' => 'Ddn In Unpost',
        'fiscal_country' => 'IT',
        'default_currency' => 'EUR',
    ]);

    $warehouse = Warehouse::query()->create([
        'company_id' => $company->id,
        'name' => 'Returns WH',
        'code' => 'RET-U',
    ]);

    $item = Item::query()->create([
        'company_id' => $company->id,
        'name' => 'Returned Part',
        'sku' => 'RET-U',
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
        'reference' => 'DDT-OUT-U',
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
        'reference' => 'DDT-IN-U',
    ]);

    DeliveryNoteLine::query()->create([
        'company_id' => $company->id,
        'delivery_note_id' => $note->id,
        'item_id' => $item->id,
        'warehouse_id' => $warehouse->id,
        'quantity' => 4,
        'sales_order_line_id' => $so_line->id,
    ]);

    $note->update(['posted_at' => now()]);
    $note->refresh();

    $note->update(['posted_at' => null]);
    $note->refresh();

    $level = StockLevel::query()
        ->where('company_id', $company->id)
        ->where('item_id', $item->id)
        ->where('warehouse_id', $warehouse->id)
        ->firstOrFail();

    expect((string) $level->quantity)->toBe('6.0000')
        ->and(number_format((float) $level->weighted_avg_cost, 4, '.', ''))->toBe('3.2500')
        ->and($note->inventory_posted_at)->toBeNull()
        ->and($note->cogs_journal_entry_id)->toBeNull()
        ->and(StockMovement::query()
            ->where('company_id', $company->id)
            ->where('source_type', (new DeliveryNoteLine)->getMorphClass())
            ->where('direction', 'in')
            ->count())->toBe(1)
        ->and(StockMovement::query()
            ->where('company_id', $company->id)
            ->where('source_type', (new DeliveryNoteLine)->getMorphClass())
            ->where('direction', 'out')
            ->count())->toBe(2);
});

it('rejects inbound delivery note posting without a source outbound cost', function (): void {
    $company = Company::query()->create([
        'slug' => 'ddn-in-cost',
        'name' => 'Ddn In Cost',
        'fiscal_country' => 'IT',
        'default_currency' => 'EUR',
    ]);

    $warehouse = Warehouse::query()->create([
        'company_id' => $company->id,
        'name' => 'Returns WH',
        'code' => 'RET-C',
    ]);

    $item = Item::query()->create([
        'company_id' => $company->id,
        'name' => 'Returned Part',
        'sku' => 'RET-C',
        'uom' => 'pcs',
        'costing_method' => 'weighted_avg',
    ]);

    $note = DeliveryNote::query()->create([
        'company_id' => $company->id,
        'direction' => DeliveryNoteDirection::Inbound,
        'reference' => 'DDT-IN-C',
    ]);

    DeliveryNoteLine::query()->create([
        'company_id' => $company->id,
        'delivery_note_id' => $note->id,
        'item_id' => $item->id,
        'warehouse_id' => $warehouse->id,
        'quantity' => 4,
    ]);

    expect(fn () => $note->update(['posted_at' => now()]))
        ->toThrow(ValidationException::class);

    expect($note->fresh()->posted_at)->toBeNull()
        ->and($note->fresh()->inventory_posted_at)->toBeNull();
});

it('posts outbound stock and updates sales order lines when posted_at is set', function (): void {
    $company = Company::query()->create([
        'slug' => 'ddn-inv',
        'name' => 'Ddn Inv',
        'fiscal_country' => 'IT',
        'default_currency' => 'EUR',
    ]);

    $warehouse = Warehouse::query()->create([
        'company_id' => $company->id,
        'name' => 'WH',
        'code' => 'WH1',
    ]);

    $item = Item::query()->create([
        'company_id' => $company->id,
        'name' => 'Part',
        'sku' => 'P-1',
        'uom' => 'pcs',
        'costing_method' => 'weighted_avg',
    ]);

    $stock = app(StockMovementService::class);
    $stock->recordInbound($company->id, $item->id, $warehouse->id, 100, '2.0000');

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
        'qty_ordered' => 20,
        'qty_delivered' => 0,
        'qty_invoiced' => 0,
        'status' => SalesOrderLineStatus::Open,
    ]);

    $note = DeliveryNote::query()->create([
        'company_id' => $company->id,
        'sales_order_id' => $order->id,
        'reference' => 'DDT-1',
    ]);

    DeliveryNoteLine::query()->create([
        'company_id' => $company->id,
        'delivery_note_id' => $note->id,
        'item_id' => $item->id,
        'warehouse_id' => $warehouse->id,
        'quantity' => 7,
        'sales_order_line_id' => $so_line->id,
    ]);

    $note->update(['posted_at' => now()]);

    $so_line->refresh();
    $level = StockLevel::query()
        ->where('company_id', $company->id)
        ->where('item_id', $item->id)
        ->where('warehouse_id', $warehouse->id)
        ->firstOrFail();

    expect((string) $so_line->qty_delivered)->toBe('7.0000')
        ->and((string) $level->quantity)->toBe('93.0000')
        ->and($note->fresh()->inventory_posted_at)->not->toBeNull()
        ->and($note->fresh()->posted_at)->not->toBeNull();
});

it('rejects delivery quantity above remaining on the sales order line', function (): void {
    $company = Company::query()->create([
        'slug' => 'ddn-over',
        'name' => 'Ddn Over',
        'fiscal_country' => 'IT',
        'default_currency' => 'EUR',
    ]);

    $warehouse = Warehouse::query()->create([
        'company_id' => $company->id,
        'name' => 'W',
        'code' => 'W',
    ]);

    $item = Item::query()->create([
        'company_id' => $company->id,
        'name' => 'X',
        'sku' => 'X-1',
        'uom' => 'pcs',
        'costing_method' => 'weighted_avg',
    ]);

    app(StockMovementService::class)->recordInbound($company->id, $item->id, $warehouse->id, 50, '1.0000');

    $party = Party::query()->create([
        'company_id' => $company->id,
        'name' => 'C',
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
        'name' => 'X',
        'qty_ordered' => 3,
        'qty_delivered' => 0,
        'qty_invoiced' => 0,
        'status' => SalesOrderLineStatus::Open,
    ]);

    $note = DeliveryNote::query()->create([
        'company_id' => $company->id,
        'sales_order_id' => $order->id,
    ]);

    DeliveryNoteLine::query()->create([
        'company_id' => $company->id,
        'delivery_note_id' => $note->id,
        'item_id' => $item->id,
        'warehouse_id' => $warehouse->id,
        'quantity' => 5,
        'sales_order_line_id' => $so_line->id,
    ]);

    expect(fn () => $note->update(['posted_at' => now()]))
        ->toThrow(ValidationException::class);

    expect($note->fresh()->posted_at)->toBeNull()
        ->and($note->fresh()->inventory_posted_at)->toBeNull();
});

it('does not duplicate outbound stock on subsequent updates after posting', function (): void {
    $company = Company::query()->create([
        'slug' => 'ddn-idem',
        'name' => 'Ddn Idem',
        'fiscal_country' => 'IT',
        'default_currency' => 'EUR',
    ]);

    $warehouse = Warehouse::query()->create([
        'company_id' => $company->id,
        'name' => 'WH',
        'code' => 'WH-ID',
    ]);

    $item = Item::query()->create([
        'company_id' => $company->id,
        'name' => 'Part',
        'sku' => 'P-ID',
        'uom' => 'pcs',
        'costing_method' => 'weighted_avg',
    ]);

    app(StockMovementService::class)->recordInbound($company->id, $item->id, $warehouse->id, 20, '2.0000');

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
        'qty_ordered' => 5,
        'qty_delivered' => 0,
        'qty_invoiced' => 0,
        'status' => SalesOrderLineStatus::Open,
    ]);

    $note = DeliveryNote::query()->create([
        'company_id' => $company->id,
        'sales_order_id' => $order->id,
        'reference' => 'DDT-IDEM',
    ]);

    DeliveryNoteLine::query()->create([
        'company_id' => $company->id,
        'delivery_note_id' => $note->id,
        'item_id' => $item->id,
        'warehouse_id' => $warehouse->id,
        'quantity' => 5,
        'sales_order_line_id' => $so_line->id,
    ]);

    $note->update(['posted_at' => now()]);

    $stock_after_post = StockLevel::query()
        ->where('company_id', $company->id)
        ->where('item_id', $item->id)
        ->where('warehouse_id', $warehouse->id)
        ->firstOrFail();
    $outbound_count_after_post = StockMovement::query()
        ->where('company_id', $company->id)
        ->where('direction', 'out')
        ->count();

    $note->update(['notes' => 'metadata update']);

    $stock_after_metadata_update = StockLevel::query()
        ->where('company_id', $company->id)
        ->where('item_id', $item->id)
        ->where('warehouse_id', $warehouse->id)
        ->firstOrFail();
    $outbound_count_after_metadata_update = StockMovement::query()
        ->where('company_id', $company->id)
        ->where('direction', 'out')
        ->count();

    expect((string) $stock_after_post->quantity)->toBe('15.0000')
        ->and((string) $stock_after_metadata_update->quantity)->toBe('15.0000')
        ->and($outbound_count_after_post)->toBe(1)
        ->and($outbound_count_after_metadata_update)->toBe(1);
});

it('rejects posting when line warehouse belongs to another company', function (): void {
    $company = Company::query()->create([
        'slug' => 'ddn-co1',
        'name' => 'Ddn Co1',
        'fiscal_country' => 'IT',
        'default_currency' => 'EUR',
    ]);

    $other_company = Company::query()->create([
        'slug' => 'ddn-co2',
        'name' => 'Ddn Co2',
        'fiscal_country' => 'IT',
        'default_currency' => 'EUR',
    ]);

    $warehouse = Warehouse::query()->create([
        'company_id' => $other_company->id,
        'name' => 'Other WH',
        'code' => 'OTH',
    ]);

    $item = Item::query()->create([
        'company_id' => $company->id,
        'name' => 'Part',
        'sku' => 'P-CO',
        'uom' => 'pcs',
        'costing_method' => 'weighted_avg',
    ]);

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
        'qty_ordered' => 2,
        'qty_delivered' => 0,
        'qty_invoiced' => 0,
        'status' => SalesOrderLineStatus::Open,
    ]);

    $note = DeliveryNote::query()->create([
        'company_id' => $company->id,
        'sales_order_id' => $order->id,
    ]);

    DeliveryNoteLine::query()->create([
        'company_id' => $company->id,
        'delivery_note_id' => $note->id,
        'item_id' => $item->id,
        'warehouse_id' => $warehouse->id,
        'quantity' => 1,
        'sales_order_line_id' => $so_line->id,
    ]);

    expect(fn () => $note->update(['posted_at' => now()]))
        ->toThrow(ValidationException::class);
});

it('posts a balanced COGS journal linked to the delivery note when inventory posts', function (): void {
    $company = Company::query()->create([
        'slug' => 'ddn-cogs',
        'name' => 'Ddn Cogs',
        'fiscal_country' => 'IT',
        'default_currency' => 'EUR',
    ]);

    $warehouse = Warehouse::query()->create([
        'company_id' => $company->id,
        'name' => 'WH',
        'code' => 'WH-COGS',
    ]);

    $item = Item::query()->create([
        'company_id' => $company->id,
        'name' => 'Part',
        'sku' => 'P-COGS',
        'uom' => 'pcs',
        'costing_method' => 'weighted_avg',
    ]);

    app(StockMovementService::class)
        ->recordInbound($company->id, $item->id, $warehouse->id, 100, '2.0000');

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
        'qty_ordered' => 20,
        'qty_delivered' => 0,
        'qty_invoiced' => 0,
        'status' => SalesOrderLineStatus::Open,
    ]);

    $note = DeliveryNote::query()->create([
        'company_id' => $company->id,
        'sales_order_id' => $order->id,
        'reference' => 'DDT-COGS',
    ]);

    DeliveryNoteLine::query()->create([
        'company_id' => $company->id,
        'delivery_note_id' => $note->id,
        'item_id' => $item->id,
        'warehouse_id' => $warehouse->id,
        'quantity' => 7,
        'sales_order_line_id' => $so_line->id,
    ]);

    $note->update(['posted_at' => now()]);
    $note->refresh();

    expect($note->cogs_journal_entry_id)->not->toBeNull();

    $entry = JournalEntry::query()->withoutGlobalScopes()->findOrFail((int) $note->cogs_journal_entry_id);

    expect((string) $entry->reference_type)->toBe((new DeliveryNote)->getMorphClass())
        ->and((int) $entry->reference_id)->toBe((int) $note->id)
        ->and($entry->lines)->toHaveCount(2);

    $sum_local = 0.0;

    foreach ($entry->lines as $jel) {
        $sum_local += (float) $jel->amount_local;
    }

    expect($sum_local)->toBe(0.0);
});

it('reverts stock, sales order delivery, and cogs journal when a posted delivery note is unposted', function (): void {
    $company = Company::query()->create([
        'slug' => 'ddn-unpost',
        'name' => 'Ddn Unpost',
        'fiscal_country' => 'IT',
        'default_currency' => 'EUR',
    ]);

    $warehouse = Warehouse::query()->create([
        'company_id' => $company->id,
        'name' => 'WH',
        'code' => 'WH-UNP',
    ]);

    $item = Item::query()->create([
        'company_id' => $company->id,
        'name' => 'Part',
        'sku' => 'P-UNP',
        'uom' => 'pcs',
        'costing_method' => 'weighted_avg',
    ]);

    app(StockMovementService::class)->recordInbound($company->id, $item->id, $warehouse->id, 20, '2.5000');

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
        'qty_ordered' => 5,
        'qty_delivered' => 0,
        'qty_invoiced' => 0,
        'status' => SalesOrderLineStatus::Open,
    ]);

    $note = DeliveryNote::query()->create([
        'company_id' => $company->id,
        'sales_order_id' => $order->id,
        'reference' => 'DDT-UNP',
    ]);

    DeliveryNoteLine::query()->create([
        'company_id' => $company->id,
        'delivery_note_id' => $note->id,
        'item_id' => $item->id,
        'warehouse_id' => $warehouse->id,
        'quantity' => 5,
        'sales_order_line_id' => $so_line->id,
    ]);

    $note->update(['posted_at' => now()]);
    $note->refresh();
    $original_cogs_entry_id = (int) $note->cogs_journal_entry_id;

    $note->update(['posted_at' => null]);
    $note->refresh();
    $so_line->refresh();

    $level = StockLevel::query()
        ->where('company_id', $company->id)
        ->where('item_id', $item->id)
        ->where('warehouse_id', $warehouse->id)
        ->firstOrFail();

    expect((string) $level->quantity)->toBe('20.0000')
        ->and($note->inventory_posted_at)->toBeNull()
        ->and($note->cogs_journal_entry_id)->toBeNull()
        ->and((string) $so_line->qty_delivered)->toBe('0.0000')
        ->and($so_line->status)->toBe(SalesOrderLineStatus::Open)
        ->and($order->fresh()?->status)->toBe(SalesOrderStatus::Confirmed);

    $reversal = JournalEntry::query()
        ->withoutGlobalScopes()
        ->where('reverses_journal_entry_id', $original_cogs_entry_id)
        ->first();

    expect($reversal)->not->toBeNull();
});
