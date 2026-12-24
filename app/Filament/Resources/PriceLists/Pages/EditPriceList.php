<?php

declare(strict_types=1);

namespace Laraplate\ERP\Filament\Resources\PriceLists\Pages;

use Filament\Resources\Pages\EditRecord;
use Laraplate\Core\Filament\Utils\HasCloseOrCancelFormAction;
use Laraplate\ERP\Filament\Resources\PriceLists\PriceListResource;
use Override;

final class EditPriceList extends EditRecord
{
    use HasCloseOrCancelFormAction;

    #[Override]
    protected static string $resource = PriceListResource::class;
}
