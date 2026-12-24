<?php

declare(strict_types=1);

namespace Laraplate\ERP\Filament\Resources\PriceLists\Pages;

use Filament\Resources\Pages\CreateRecord;
use Laraplate\Core\Filament\Utils\HasCloseOrCancelFormAction;
use Laraplate\ERP\Filament\Resources\PriceLists\PriceListResource;
use Override;

final class CreatePriceList extends CreateRecord
{
    use HasCloseOrCancelFormAction;

    #[Override]
    protected static string $resource = PriceListResource::class;
}
