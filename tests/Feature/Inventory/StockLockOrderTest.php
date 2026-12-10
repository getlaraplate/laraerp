<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\ERP\Models\Company;
use Modules\ERP\Models\DeliveryNote;
use Modules\ERP\Models\DeliveryNoteLine;
use Modules\ERP\Models\Item;
use Modules\ERP\Models\Warehouse;
use Modules\ERP\Services\Inventory\DeliveryNoteInventoryService;
use Modules\ERP\Services\Inventory\StockMovementService;

uses(RefreshDatabase::class);

/**
 * Item ids in the order their stock level rows are selected (the lock statements on drivers that lock).
 *
 * @param  list<int>  $item_order
 * @return list<int>
 */
function stockLockSequence(Company $company, Warehouse $warehouse, array $item_order, string $reference): array
{
    $note = DeliveryNote::query()->create([
        'company_id' => $company->id,
        'reference' => $reference,
    ]);

    foreach ($item_order as $item_id) {
        DeliveryNoteLine::query()->create([
            'company_id' => $company->id,
            'delivery_note_id' => $note->id,
            'item_id' => $item_id,
            'warehouse_id' => $warehouse->id,
            'quantity' => 1,
        ]);
    }

    $note->posted_at = now()->toImmutable();

    $connection = DB::connection($note->getConnectionName());
    $connection->enableQueryLog();
    app(DeliveryNoteInventoryService::class)->postInventory($note);
    $log = $connection->getQueryLog();
    $connection->flushQueryLog();
    $connection->disableQueryLog();

    $sequence = [];

    foreach ($log as $entry) {
        $sql = mb_strtolower((string) $entry['query']);

        if (! str_starts_with($sql, 'select') || ! str_contains($sql, 'erp_stock_levels') || count($entry['bindings']) < 3) {
            continue;
        }

        $sequence[] = (int) $entry['bindings'][1];
    }

    return $sequence;
}

it('locks stock rows in the same item order whatever the line order', function (): void {
    $company = Company::query()->create([
        'slug' => 'lock-order-co',
        'name' => 'Lock Order Co',
        'fiscal_country' => 'IT',
        'default_currency' => 'EUR',
    ]);

    $warehouse = Warehouse::query()->create(['company_id' => $company->id, 'name' => 'Main', 'code' => 'MAIN']);
    $item_ids = [];

    foreach (['A', 'B'] as $sku) {
        $item = Item::query()->create([
            'company_id' => $company->id,
            'name' => 'Item ' . $sku,
            'sku' => 'LOCK-' . $sku,
            'uom' => 'pcs',
            'costing_method' => 'weighted_avg',
        ]);
        app(StockMovementService::class)->recordInbound($company->id, $item->id, $warehouse->id, 10, '1.0000');
        $item_ids[] = $item->id;
    }

    [$a, $b] = $item_ids;

    $forward = stockLockSequence($company, $warehouse, [$a, $b], 'DDT-LOCK-1');
    $reverse = stockLockSequence($company, $warehouse, [$b, $a], 'DDT-LOCK-2');

    expect($forward)->toBe([$a, $b])
        ->and($reverse)->toBe([$a, $b]);
});
