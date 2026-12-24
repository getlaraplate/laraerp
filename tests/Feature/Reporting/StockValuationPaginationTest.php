<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Laraplate\ERP\Models\Company;
use Laraplate\ERP\Models\Item;
use Laraplate\ERP\Models\StockLevel;
use Laraplate\ERP\Models\Warehouse;
use Laraplate\ERP\Services\Reporting\OperationalReportCsvExporter;
use Laraplate\ERP\Services\Reporting\StockValuationService;

uses(RefreshDatabase::class);

function seedStockLevels(int $count): Company
{
    $company = Company::query()->create([
        'slug' => 'stock-page-' . uniqid(),
        'name' => 'Stock Page Co',
        'fiscal_country' => 'IT',
        'default_currency' => 'EUR',
    ]);
    $warehouse = Warehouse::query()->create(['company_id' => $company->id, 'name' => 'Main', 'code' => 'MAIN']);

    for ($i = 1; $i <= $count; $i++) {
        $item = Item::query()->create([
            'company_id' => $company->id,
            'name' => 'Item ' . $i,
            'sku' => sprintf('SKU-%04d', $i),
            'uom' => 'ea',
            'costing_method' => 'weighted_avg',
        ]);
        StockLevel::query()->create([
            'company_id' => $company->id,
            'item_id' => $item->id,
            'warehouse_id' => $warehouse->id,
            'quantity' => number_format($i, 4, '.', ''),
            'weighted_avg_cost' => number_format(1 + $i / 10, 4, '.', ''),
        ]);
    }

    return $company;
}

it('pages 250 stock levels by 100 with the totals of the whole set', function (): void {
    $company = seedStockLevels(250);
    $service = app(StockValuationService::class);
    $full = $service->generate((int) $company->id);

    $first = $service->paginate((int) $company->id);
    $third = $service->paginate((int) $company->id, [], 3);

    expect($first['rows'])->toHaveCount(100)
        ->and($first['total_rows'])->toBe(250)
        ->and($first['last_page'])->toBe(3)
        ->and($third['rows'])->toHaveCount(50)
        ->and($first['total_quantity'])->toBe($full['total_quantity'])
        ->and($third['total_value'])->toBe($full['total_value'])
        ->and(array_merge($first['rows'], $service->paginate((int) $company->id, [], 2)['rows'], $third['rows']))->toBe($full['rows']);
});

it('honours the configured page size', function (): void {
    $company = seedStockLevels(12);
    config(['erp.reports.page_size' => 5]);

    expect(app(StockValuationService::class)->paginate((int) $company->id)['rows'])->toHaveCount(5);
});

it('streams a CSV of every row, with the same lines as the full computation', function (): void {
    $company = seedStockLevels(250);
    $service = app(StockValuationService::class);
    $expected = app(OperationalReportCsvExporter::class)->stockValuation($service->generate((int) $company->id));

    ob_start();
    app(OperationalReportCsvExporter::class)->streamStockValuation($service->rows((int) $company->id));
    $streamed = (string) ob_get_clean();

    expect($streamed)->toBe($expected)
        ->and(mb_substr_count(mb_rtrim($streamed), "\n") + 1)->toBe(251);
});
