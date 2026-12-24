<?php

declare(strict_types=1);

namespace Laraplate\ERP\Filament\Resources\Warehouses\Pages;

use Filament\Resources\Pages\CreateRecord;
use Laraplate\Core\Filament\Utils\HasCloseOrCancelFormAction;
use Laraplate\ERP\Filament\Resources\Warehouses\WarehouseResource;
use Override;

class CreateWarehouse extends CreateRecord
{
    use HasCloseOrCancelFormAction;

    #[Override]
    protected static string $resource = WarehouseResource::class;
}
