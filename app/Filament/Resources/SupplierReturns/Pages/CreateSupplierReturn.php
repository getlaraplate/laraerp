<?php

declare(strict_types=1);

namespace Laraplate\ERP\Filament\Resources\SupplierReturns\Pages;

use Filament\Resources\Pages\CreateRecord;
use Laraplate\Core\Filament\Utils\HasCloseOrCancelFormAction;
use Laraplate\ERP\Filament\Resources\SupplierReturns\SupplierReturnResource;
use Override;

final class CreateSupplierReturn extends CreateRecord
{
    use HasCloseOrCancelFormAction;

    #[Override]
    protected static string $resource = SupplierReturnResource::class;
}
