<?php

declare(strict_types=1);

namespace Laraplate\ERP\Services\Reporting;

use Generator;
use Illuminate\Database\Eloquent\Builder;
use Laraplate\ERP\Enums\ERPTables;
use Laraplate\ERP\Models\StockLevel;

/**
 * Generates stock valuation snapshots from current stock levels.
 */
final class StockValuationService
{
    /**
     * The whole valuation, every row in memory. Use {@see paginate()} for the screen and {@see rows()} for an export.
     *
     * @param  array{warehouse_id?: int|null}  $filters
     * @return array{
     *     rows: array<int, array{
     *         item_id: int,
     *         item_name: string,
     *         sku: string,
     *         warehouse_id: int,
     *         warehouse_name: string,
     *         warehouse_code: string,
     *         quantity: string,
     *         weighted_avg_cost: string,
     *         value: string,
     *     }>,
     *     total_quantity: string,
     *     total_value: string,
     * }
     */
    public function generate(int $company_id, array $filters = []): array
    {
        return [
            'rows' => iterator_to_array($this->rows($company_id, $filters), false),
            ...$this->totals($company_id, $filters),
        ];
    }

    /**
     * One page of rows plus the totals of the whole filtered set (a separate aggregate, not the sum of the page).
     *
     * @param  array{warehouse_id?: int|null}  $filters
     * @return array{
     *     rows: list<array{item_id: int, item_name: string, sku: string, warehouse_id: int, warehouse_name: string, warehouse_code: string, quantity: string, weighted_avg_cost: string, value: string}>,
     *     total_quantity: string,
     *     total_value: string,
     *     page: int,
     *     per_page: int,
     *     last_page: int,
     *     total_rows: int,
     * }
     */
    public function paginate(int $company_id, array $filters = [], ?int $page = null, ?int $per_page = null): array
    {
        $per_page ??= max(1, (int) config('erp.reports.page_size', 100));
        $paginator = $this->orderedQuery($company_id, $filters)->paginate($per_page, ['*'], 'page', max(1, $page ?? 1));

        return [
            'rows' => array_map($this->mapRow(...), array_values($paginator->items())),
            ...$this->totals($company_id, $filters),
            'page' => $paginator->currentPage(),
            'per_page' => $per_page,
            'last_page' => $paginator->lastPage(),
            'total_rows' => $paginator->total(),
        ];
    }

    /**
     * Every row, in the screen order, read in chunks of 1000. The chunks are offset based: rows can be skipped or
     * duplicated if stock levels are inserted or deleted while the export runs.
     *
     * @param  array{warehouse_id?: int|null}  $filters
     * @return Generator<int, array{item_id: int, item_name: string, sku: string, warehouse_id: int, warehouse_name: string, warehouse_code: string, quantity: string, weighted_avg_cost: string, value: string}>
     */
    public function rows(int $company_id, array $filters = []): Generator
    {
        foreach ($this->orderedQuery($company_id, $filters)->lazy(1000) as $stock_level) {
            yield $this->mapRow($stock_level);
        }
    }

    /**
     * @param  array{warehouse_id?: int|null}  $filters
     * @return array{total_quantity: string, total_value: string}
     */
    public function totals(int $company_id, array $filters = []): array
    {
        $warehouse_id = $filters['warehouse_id'] ?? null;

        $totals = StockLevel::query()
            ->where('company_id', $company_id)
            ->when($warehouse_id !== null && $warehouse_id > 0, static fn (Builder $query): Builder => $query->where('warehouse_id', $warehouse_id))
            ->selectRaw('COALESCE(SUM(quantity), 0) as total_quantity, COALESCE(SUM(quantity * weighted_avg_cost), 0) as total_value')
            ->first();

        return [
            'total_quantity' => $this->formatAmount(self::aggregate($totals, 'total_quantity')),
            'total_value' => $this->formatAmount(self::aggregate($totals, 'total_value')),
        ];
    }

    /**
     * A `selectRaw()` alias read off the aggregate row, 0 when the row is missing or the sum is null.
     */
    private static function aggregate(?StockLevel $totals, string $alias): float
    {
        $value = $totals?->getAttribute($alias);

        return is_numeric($value) ? (float) $value : 0.0;
    }

    /**
     * @param  array{warehouse_id?: int|null}  $filters
     * @return Builder<StockLevel>
     */
    private function orderedQuery(int $company_id, array $filters): Builder
    {
        $warehouse_id = $filters['warehouse_id'] ?? null;
        $stock_levels_table = ERPTables::StockLevels->value;
        $items_table = ERPTables::Items->value;
        $warehouses_table = ERPTables::Warehouses->value;

        return StockLevel::query()
            ->with(['item', 'warehouse'])
            ->join($items_table, "{$items_table}.id", '=', "{$stock_levels_table}.item_id")
            ->join($warehouses_table, "{$warehouses_table}.id", '=', "{$stock_levels_table}.warehouse_id")
            ->where("{$stock_levels_table}.company_id", $company_id)
            ->when($warehouse_id !== null && $warehouse_id > 0, static fn (Builder $query): Builder => $query->where("{$stock_levels_table}.warehouse_id", $warehouse_id))
            ->orderBy("{$items_table}.sku")
            ->orderBy("{$warehouses_table}.code")
            ->orderBy("{$stock_levels_table}.id")
            ->select("{$stock_levels_table}.*");
    }

    /**
     * @return array{item_id: int, item_name: string, sku: string, warehouse_id: int, warehouse_name: string, warehouse_code: string, quantity: string, weighted_avg_cost: string, value: string}
     */
    private function mapRow(StockLevel $stock_level): array
    {
        $quantity = (float) $stock_level->quantity;
        $weighted_avg_cost = (float) $stock_level->weighted_avg_cost;
        $item = $stock_level->item;
        $warehouse = $stock_level->warehouse;

        return [
            'item_id' => $stock_level->item_id,
            'item_name' => $item === null ? '' : $item->name,
            'sku' => $item === null ? '' : $item->sku,
            'warehouse_id' => $stock_level->warehouse_id,
            'warehouse_name' => $warehouse === null ? '' : $warehouse->name,
            'warehouse_code' => $warehouse === null ? '' : $warehouse->code,
            'quantity' => $this->formatAmount($quantity),
            'weighted_avg_cost' => $this->formatAmount($weighted_avg_cost),
            'value' => $this->formatAmount($quantity * $weighted_avg_cost),
        ];
    }

    private function formatAmount(float $amount): string
    {
        return number_format(round($amount, 4), 4, '.', '');
    }
}
