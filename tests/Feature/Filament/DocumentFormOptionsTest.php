<?php

declare(strict_types=1);

use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Schema;
use Laraplate\Core\Tests\Stubs\Filament\SchemaHarnessComponent;
use Laraplate\ERP\Filament\Resources\DeliveryNotes\Schemas\DeliveryNoteForm;
use Laraplate\ERP\Filament\Resources\GoodsReceipts\Schemas\GoodsReceiptForm;
use Laraplate\ERP\Filament\Support\ItemOptions;
use Laraplate\ERP\Filament\Support\OrderLineOptions;
use Laraplate\ERP\Filament\Support\WarehouseOptions;
use Laraplate\ERP\Models\Company;
use Laraplate\ERP\Models\Item;
use Laraplate\ERP\Models\PurchaseOrder;
use Laraplate\ERP\Models\PurchaseOrderLine;
use Laraplate\ERP\Models\SalesOrder;
use Laraplate\ERP\Models\SalesOrderLine;
use Laraplate\ERP\Models\Warehouse;

uses(Illuminate\Foundation\Testing\RefreshDatabase::class);

/**
 * @param  array<string, mixed>  $line
 * @return array<string, Select>
 */
function lineSelects(Schema $schema, array $line = []): array
{
    $repeater = collect($schema->getComponents(withHidden: true))
        ->first(static fn (Component $component): bool => $component instanceof Repeater && $component->getName() === 'line_items');
    $repeater->state([$line]);

    $selects = collect($repeater->getItems())
        ->first()
        ->getComponents(withHidden: true);

    return collect($selects)
        ->filter(static fn (Component $component): bool => $component instanceof Select)
        ->keyBy(static fn (Select $select): string => $select->getName())
        ->all();
}

it('bounds the item search to 50 ordered by name and resolves one label', function (): void {
    $company = Company::factory()->create();

    foreach (range(1, 60) as $number) {
        Item::factory()->create(['company_id' => $company->id, 'name' => sprintf('Item %02d', $number)]);
    }
    $last = Item::query()->where('name', 'Item 60')->sole();

    $options = ItemOptions::search('');

    expect($options)->toHaveCount(50)
        ->and(array_values($options)[0])->toBe('Item 01')
        ->and($options)->not->toHaveKey($last->id)
        ->and(ItemOptions::label($last->id))->toBe('Item 60')
        ->and(ItemOptions::labels([]))->toBe([])
        ->and(ItemOptions::label(999999))->toBeNull();
});

it('treats wildcards literally and hides soft deleted and other company items', function (): void {
    $company = Company::factory()->create();
    Item::factory()->create(['company_id' => $company->id, 'name' => 'Plain']);
    $literal = Item::factory()->create(['company_id' => $company->id, 'name' => '100%_Item']);
    Item::factory()->create(['company_id' => $company->id, 'name' => 'Gone'])->delete();

    expect(ItemOptions::search('%'))->toBe([$literal->id => '100%_Item'])
        ->and(ItemOptions::search('_'))->toBe([$literal->id => '100%_Item'])
        ->and(ItemOptions::search('Gone'))->toBe([]);

    app()->instance('erp.current_company_id', Company::factory()->create()->id);

    try {
        expect(ItemOptions::search(''))->toBe([]);
    } finally {
        app()->forgetInstance('erp.current_company_id');
    }
});

it('bounds the warehouse search to 50 and resolves labels', function (): void {
    $company = Company::factory()->create();

    foreach (range(1, 60) as $number) {
        Warehouse::factory()->create(['company_id' => $company->id, 'name' => sprintf('WH %02d', $number)]);
    }
    $last = Warehouse::query()->where('name', 'WH 60')->sole();

    expect(WarehouseOptions::search(''))->toHaveCount(50)
        ->and(WarehouseOptions::search('WH 6'))->toHaveCount(1)
        ->and(WarehouseOptions::label($last->id))->toBe('WH 60')
        ->and(WarehouseOptions::labels([$last->id]))->toBe([$last->id => 'WH 60']);
});

it('scopes sales order lines to the selected order and the current company', function (): void {
    $company = Company::factory()->create();
    $order_a = SalesOrder::factory()->create(['company_id' => $company->id]);
    $order_b = SalesOrder::factory()->create(['company_id' => $company->id]);

    foreach (range(1, 60) as $number) {
        SalesOrderLine::factory()->create(['sales_order_id' => $order_a->id, 'name' => sprintf('Line %02d', $number)]);
    }
    $b_line = SalesOrderLine::factory()->create(['sales_order_id' => $order_b->id, 'name' => 'B line']);

    $options = OrderLineOptions::search('', $order_a->id);

    expect($options)->toHaveCount(50)
        ->and($options)->not->toHaveKey($b_line->id)
        ->and(OrderLineOptions::search('', null))->toBe([])
        ->and(OrderLineOptions::search('B line', $order_a->id))->toBe([])
        ->and(OrderLineOptions::search('B line', $order_b->id))->toBe([$b_line->id => "{$b_line->id} - B line"])
        ->and(OrderLineOptions::label($b_line->id))->toBe("{$b_line->id} - B line");

    app()->instance('erp.current_company_id', Company::factory()->create()->id);

    try {
        expect(OrderLineOptions::search('', $order_a->id))->toBe([])
            ->and(OrderLineOptions::label($b_line->id))->toBeNull();
    } finally {
        app()->forgetInstance('erp.current_company_id');
    }
});

it('scopes purchase order lines to the selected order', function (): void {
    $company = Company::factory()->create();
    $order_a = PurchaseOrder::factory()->create(['company_id' => $company->id]);
    $order_b = PurchaseOrder::factory()->create(['company_id' => $company->id]);
    $a_line = PurchaseOrderLine::factory()->create(['purchase_order_id' => $order_a->id, 'name' => 'A line']);
    PurchaseOrderLine::factory()->create(['purchase_order_id' => $order_b->id, 'name' => 'B line']);

    expect(OrderLineOptions::search('', $order_a->id, PurchaseOrderLine::class))->toBe([$a_line->id => "{$a_line->id} - A line"])
        ->and(OrderLineOptions::search('', null, PurchaseOrderLine::class))->toBe([])
        ->and(OrderLineOptions::label($a_line->id, PurchaseOrderLine::class))->toBe("{$a_line->id} - A line");
});

it('resolves the label of a saved line whose header order is null, changed or soft deleted, but never across companies', function (): void {
    $company = Company::factory()->create();
    $order_a = SalesOrder::factory()->create(['company_id' => $company->id]);
    $a_line = SalesOrderLine::factory()->create(['sales_order_id' => $order_a->id, 'name' => 'A line']);
    $purchase_order = PurchaseOrder::factory()->create(['company_id' => $company->id]);
    $purchase_line = PurchaseOrderLine::factory()->create(['purchase_order_id' => $purchase_order->id, 'name' => 'P line']);

    expect(OrderLineOptions::label($a_line->id))->toBe("{$a_line->id} - A line")
        ->and(OrderLineOptions::label($purchase_line->id, PurchaseOrderLine::class))->toBe("{$purchase_line->id} - P line");

    $order_a->delete();

    expect(OrderLineOptions::label($a_line->id))->toBe("{$a_line->id} - A line");

    app()->instance('erp.current_company_id', Company::factory()->create()->id);

    try {
        expect(OrderLineOptions::label($a_line->id))->toBeNull();
    } finally {
        app()->forgetInstance('erp.current_company_id');
    }
});

it('wires the delivery note and goods receipt line selects without static options and resolves a saved value beyond the first page', function (string $form): void {
    $company = Company::factory()->create();

    foreach (range(1, 60) as $number) {
        Item::factory()->create(['company_id' => $company->id, 'name' => sprintf('Item %02d', $number)]);
        Warehouse::factory()->create(['company_id' => $company->id, 'name' => sprintf('WH %02d', $number)]);
    }
    $last_item = Item::query()->where('name', 'Item 60')->sole();
    $last_warehouse = Warehouse::query()->where('name', 'WH 60')->sole();

    $selects = lineSelects($form::configure(Schema::make(new SchemaHarnessComponent)), [
        'item_id' => $last_item->id,
        'warehouse_id' => $last_warehouse->id,
    ]);

    foreach (['item_id', 'warehouse_id'] as $name) {
        expect($selects[$name]->isPreloaded())->toBeFalse()
            ->and($selects[$name]->getOptions())->toBe([]);
    }

    foreach (array_filter($selects, static fn (Select $select): bool => str_ends_with($select->getName(), '_order_line_id')) as $select) {
        expect($select->isPreloaded())->toBeFalse()
            ->and($select->getOptions())->toBe([]);
    }

    expect(ItemOptions::search(''))->not->toHaveKey($last_item->id)
        ->and($selects['item_id']->getOptionLabel())->toBe('Item 60')
        ->and($selects['warehouse_id']->getOptionLabel())->toBe('WH 60');
})->with([
    'delivery note' => DeliveryNoteForm::class,
    'goods receipt' => GoodsReceiptForm::class,
]);
