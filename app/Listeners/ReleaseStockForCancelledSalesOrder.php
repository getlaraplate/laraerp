<?php

declare(strict_types=1);

namespace Laraplate\ERP\Listeners;

use Laraplate\ERP\Events\SalesOrderCancelled;
use Laraplate\ERP\Services\Inventory\StockReservationService;

/**
 * Releases every stock reservation held for a sales order's lines the moment the order is cancelled.
 *
 * {@see StockReservationService::release()} is idempotent and keyed by the opaque
 * `(source_type, source_id)` pair, so item-less lines (which never reserved) and an order cancelled
 * twice both resolve to a no-op. Consumed quantities are terminal and are not touched.
 */
final readonly class ReleaseStockForCancelledSalesOrder
{
    public const string SOURCE_TYPE = 'erp.sales_order_line';

    public function __construct(private StockReservationService $reservations) {}

    public function handle(SalesOrderCancelled $event): void
    {
        foreach ($event->salesOrder->lines()->get(['id']) as $line) {
            $this->reservations->release(self::SOURCE_TYPE, $line->id);
        }
    }
}
