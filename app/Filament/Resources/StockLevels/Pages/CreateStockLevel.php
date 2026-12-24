<?php

declare(strict_types=1);

namespace Laraplate\ERP\Filament\Resources\StockLevels\Pages;

use Filament\Resources\Pages\CreateRecord;
use Laraplate\Core\Filament\Utils\HasCloseOrCancelFormAction;
use Laraplate\ERP\Filament\Resources\StockLevels\StockLevelResource;
use Override;

class CreateStockLevel extends CreateRecord
{
    use HasCloseOrCancelFormAction;

    #[Override]
    protected static string $resource = StockLevelResource::class;
}
