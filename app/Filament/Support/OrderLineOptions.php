<?php

declare(strict_types=1);

namespace Modules\ERP\Filament\Support;

use Illuminate\Database\Eloquent\Builder;
use InvalidArgumentException;
use Modules\ERP\Models\PurchaseOrderLine;
use Modules\ERP\Models\SalesOrderLine;

/**
 * Server-searched, bounded options for order line selects. Lines have no company column of their own,
 * so they are scoped through their order (which carries the company scope): with no order selected
 * nothing is offered, and lines of another company's order never resolve.
 */
final class OrderLineOptions
{
    private const int LIMIT = 50;

    /**
     * @param  class-string<SalesOrderLine|PurchaseOrderLine>  $lineModel
     * @return array<int, string> id => "id - name", at most {@see self::LIMIT}, ordered by id
     */
    public static function search(string $search, ?int $orderId, string $lineModel = SalesOrderLine::class): array
    {
        if ($orderId === null) {
            return [];
        }

        return self::format(
            self::query($lineModel, $orderId)
                ->when(filled($search), static fn (Builder $query): Builder => $query->whereRaw(
                    'LOWER(' . $query->getQuery()->getGrammar()->wrap('name') . ") LIKE LOWER(?) ESCAPE '!'",
                    ['%' . strtr($search, ['!' => '!!', '%' => '!%', '_' => '!_']) . '%'],
                ))
                ->orderBy('id')
                ->limit(self::LIMIT)
                ->get(['id', 'name']),
        );
    }

    /**
     * @param  array<int, int|string>  $ids
     * @param  class-string<SalesOrderLine|PurchaseOrderLine>  $lineModel
     * @return array<int, string>
     */
    public static function labels(array $ids, ?int $orderId, string $lineModel = SalesOrderLine::class): array
    {
        if ($ids === [] || $orderId === null) {
            return [];
        }

        return self::format(self::query($lineModel, $orderId)->whereKey($ids)->orderBy('id')->get(['id', 'name']));
    }

    /**
     * @param  class-string<SalesOrderLine|PurchaseOrderLine>  $lineModel
     */
    public static function label(int|string $id, ?int $orderId, string $lineModel = SalesOrderLine::class): ?string
    {
        return self::labels([$id], $orderId, $lineModel)[(int) $id] ?? null;
    }

    /**
     * @param  class-string<SalesOrderLine|PurchaseOrderLine>  $lineModel
     * @return Builder<SalesOrderLine|PurchaseOrderLine>
     */
    private static function query(string $lineModel, int $orderId): Builder
    {
        [$relation, $foreignKey] = match ($lineModel) {
            SalesOrderLine::class => ['sales_order', 'sales_order_id'],
            PurchaseOrderLine::class => ['purchase_order', 'purchase_order_id'],
            default => throw new InvalidArgumentException("Unsupported order line model [{$lineModel}]."),
        };

        return $lineModel::query()
            ->where($foreignKey, $orderId)
            ->whereHas($relation);
    }

    /**
     * @param  iterable<int, SalesOrderLine|PurchaseOrderLine>  $lines
     * @return array<int, string>
     */
    private static function format(iterable $lines): array
    {
        $options = [];

        foreach ($lines as $line) {
            $options[$line->id] = mb_trim("{$line->id} - {$line->name}");
        }

        return $options;
    }
}
