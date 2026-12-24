<?php

declare(strict_types=1);

namespace Laraplate\ERP\Filament\Support;

use Illuminate\Database\Eloquent\Builder;
use InvalidArgumentException;
use Laraplate\ERP\Models\PurchaseOrderLine;
use Laraplate\ERP\Models\SalesOrderLine;

/**
 * Server-searched, bounded options for order line selects. Lines have no company column of their own,
 * so they are scoped through their order (which carries the company scope): with no order selected
 * nothing is offered, and lines of another company's order never resolve. A saved value resolves its
 * label from the line alone, so it still shows when the document's order is empty, changed or in the bin.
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

        [$relation, $foreignKey] = self::relation($lineModel);

        return self::format(
            $lineModel::query()
                ->where($foreignKey, $orderId)
                ->whereHas($relation)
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
     * Labels of saved lines, whatever order the document points at now. The line's own order still
     * carries the company scope; an order in the bin keeps its lines' labels.
     *
     * @param  array<int, int|string>  $ids
     * @param  class-string<SalesOrderLine|PurchaseOrderLine>  $lineModel
     * @return array<int, string>
     */
    public static function labels(array $ids, string $lineModel = SalesOrderLine::class): array
    {
        if ($ids === []) {
            return [];
        }

        return self::format(
            $lineModel::query()
                ->whereHas(self::relation($lineModel)[0], static fn (Builder $order): Builder => $order->withTrashed())
                ->whereKey($ids)
                ->orderBy('id')
                ->get(['id', 'name']),
        );
    }

    /**
     * @param  class-string<SalesOrderLine|PurchaseOrderLine>  $lineModel
     */
    public static function label(int|string $id, string $lineModel = SalesOrderLine::class): ?string
    {
        return self::labels([$id], $lineModel)[(int) $id] ?? null;
    }

    /**
     * @param  class-string<SalesOrderLine|PurchaseOrderLine>  $lineModel
     * @return array{0: string, 1: string} order relation name and foreign key
     */
    private static function relation(string $lineModel): array
    {
        return match ($lineModel) {
            SalesOrderLine::class => ['sales_order', 'sales_order_id'],
            PurchaseOrderLine::class => ['purchase_order', 'purchase_order_id'],
            default => throw new InvalidArgumentException("Unsupported order line model [{$lineModel}]."),
        };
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
