<?php

declare(strict_types=1);

namespace Laraplate\ERP\Filament\Resources\ReturnOrders\Pages;

use Filament\Resources\Pages\CreateRecord;
use Laraplate\Core\Filament\Utils\HasCloseOrCancelFormAction;
use Laraplate\ERP\Filament\Resources\ReturnOrders\ReturnOrderResource;
use Override;

final class CreateReturnOrder extends CreateRecord
{
    use HasCloseOrCancelFormAction;

    #[Override]
    protected static string $resource = ReturnOrderResource::class;
}
