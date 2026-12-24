<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laraplate\ERP\Models\Company;
use Laraplate\ERP\Models\DeliveryNote;
use Laraplate\ERP\Models\DeliveryNoteLine;
use Laraplate\ERP\Models\GoodsReceipt;
use Laraplate\ERP\Models\GoodsReceiptLine;
use Laraplate\ERP\Models\Item;
use Laraplate\ERP\Models\Warehouse;
use Laraplate\ERP\Services\Inventory\DeliveryNoteInventoryService;
use Laraplate\ERP\Services\Inventory\GoodsReceiptInventoryService;
use Laraplate\ERP\Services\Inventory\StockMovementService;

uses(RefreshDatabase::class);

/**
 * The (item_id, warehouse_id) pairs in the order their stock level rows are selected (the lock statements on
 * drivers that lock), each value read by the column name it is bound to.
 *
 * @param  list<array<string, mixed>>  $log
 * @return list<array{0: int, 1: int}>
 */
function stockLockPairs(array $log): array
{
    $pairs = [];

    foreach ($log as $entry) {
        $sql = mb_strtolower((string) $entry['query']);

        if (! str_starts_with($sql, 'select') || ! str_contains($sql, 'erp_stock_levels')) {
            continue;
        }

        preg_match_all('/["`]?(\w+)["`]?\s*=\s*\?/', $sql, $matches);
        $bound = array_combine($matches[1], array_slice($entry['bindings'], 0, count($matches[1])));

        if (! isset($bound['item_id'], $bound['warehouse_id'])) {
            continue;
        }

        $pairs[] = [(int) $bound['item_id'], (int) $bound['warehouse_id']];
    }

    return $pairs;
}

/**
 * @return array{company: Company, items: array{0: int, 1: int}, warehouses: array{0: int, 1: int}}
 */
function stockLockFixture(string $slug): array
{
    $company = Company::query()->create([
        'slug' => $slug,
        'name' => $slug,
        'fiscal_country' => 'IT',
        'default_currency' => 'EUR',
    ]);

    $warehouses = [];

    foreach (['W1', 'W2'] as $code) {
        $warehouses[] = Warehouse::query()->create(['company_id' => $company->id, 'name' => $code, 'code' => $code . '-' . $slug])->id;
    }

    $items = [];

    foreach (['A', 'B'] as $sku) {
        $item = Item::query()->create([
            'company_id' => $company->id,
            'name' => 'Item ' . $sku,
            'sku' => $slug . '-' . $sku,
            'uom' => 'pcs',
            'costing_method' => 'weighted_avg',
        ]);

        foreach ($warehouses as $warehouse_id) {
            app(StockMovementService::class)->recordInbound($company->id, $item->id, $warehouse_id, 10, '1.0000');
        }

        $items[] = $item->id;
    }

    return ['company' => $company, 'items' => $items, 'warehouses' => $warehouses];
}

it('locks stock rows by item then warehouse whatever the delivery note line order', function (): void {
    $fixture = stockLockFixture('lock-dn');
    [$a, $b] = $fixture['items'];
    [$w1, $w2] = $fixture['warehouses'];

    $run = function (array $lines, string $reference) use ($fixture): array {
        $note = DeliveryNote::query()->create(['company_id' => $fixture['company']->id, 'reference' => $reference]);

        foreach ($lines as [$item_id, $warehouse_id]) {
            DeliveryNoteLine::query()->create([
                'company_id' => $fixture['company']->id,
                'delivery_note_id' => $note->id,
                'item_id' => $item_id,
                'warehouse_id' => $warehouse_id,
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

        return stockLockPairs($log);
    };

    $forward = $run([[$a, $w2], [$b, $w1]], 'DDT-LOCK-1');
    $reverse = $run([[$b, $w1], [$a, $w2]], 'DDT-LOCK-2');

    expect($forward)->toBe([[$a, $w2], [$b, $w1]])
        ->and($reverse)->toBe([[$a, $w2], [$b, $w1]]);
});

it('locks stock rows by item then warehouse whatever the goods receipt line order', function (): void {
    $fixture = stockLockFixture('lock-gr');
    [$a, $b] = $fixture['items'];
    [$w1, $w2] = $fixture['warehouses'];

    $run = function (array $lines, string $reference) use ($fixture): array {
        $receipt = GoodsReceipt::query()->create(['company_id' => $fixture['company']->id, 'reference' => $reference]);

        foreach ($lines as [$item_id, $warehouse_id]) {
            GoodsReceiptLine::query()->create([
                'company_id' => $fixture['company']->id,
                'goods_receipt_id' => $receipt->id,
                'item_id' => $item_id,
                'warehouse_id' => $warehouse_id,
                'quantity' => 1,
                'unit_cost' => '1.0000',
            ]);
        }

        $receipt->posted_at = now()->toImmutable();

        $connection = DB::connection($receipt->getConnectionName());
        $connection->enableQueryLog();
        app(GoodsReceiptInventoryService::class)->postInventory($receipt);
        $log = $connection->getQueryLog();
        $connection->flushQueryLog();
        $connection->disableQueryLog();

        return stockLockPairs($log);
    };

    $forward = $run([[$a, $w2], [$b, $w1]], 'GR-LOCK-1');
    $reverse = $run([[$b, $w1], [$a, $w2]], 'GR-LOCK-2');

    expect($forward)->toBe([[$a, $w2], [$b, $w1]])
        ->and($reverse)->toBe([[$a, $w2], [$b, $w1]]);
});
