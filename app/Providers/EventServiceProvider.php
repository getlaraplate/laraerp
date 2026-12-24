<?php

declare(strict_types=1);

namespace Laraplate\ERP\Providers;

use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;
use Laraplate\ERP\Events\SalesOrderCancelled;
use Laraplate\ERP\Events\SalesOrderConfirmed;
use Laraplate\ERP\Listeners\MarkSourceOrderSupersededOnAmendmentConfirm;
use Laraplate\ERP\Listeners\ReleaseStockForCancelledSalesOrder;
use Laraplate\ERP\Listeners\ReserveStockForConfirmedSalesOrder;
use Laraplate\ERP\Listeners\RevertSourceOrderOnAmendmentCancel;
use Override;

class EventServiceProvider extends ServiceProvider
{
    /**
     * The event handler mappings for the application.
     *
     * @var array<string, array<int, string>>
     */
    #[Override]
    protected $listen = [
        SalesOrderConfirmed::class => [
            ReserveStockForConfirmedSalesOrder::class,
            MarkSourceOrderSupersededOnAmendmentConfirm::class,
        ],
        SalesOrderCancelled::class => [
            ReleaseStockForCancelledSalesOrder::class,
            RevertSourceOrderOnAmendmentCancel::class,
        ],
    ];

    /**
     * Indicates if events should be discovered.
     *
     * @var bool
     */
    #[Override]
    protected static $shouldDiscoverEvents = true;
}
