<?php

declare(strict_types=1);

namespace Laraplate\ERP\Filament\Resources\SalesOrders\Pages;

use Filament\Resources\Pages\ListRecords;
use Laraplate\Core\Filament\Utils\HasRecords;
use Laraplate\ERP\Filament\Resources\SalesOrders\SalesOrderResource;
use Override;

final class ListSalesOrders extends ListRecords
{
    use HasRecords;

    #[Override]
    protected static string $resource = SalesOrderResource::class;
}
