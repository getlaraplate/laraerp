<?php

declare(strict_types=1);

namespace Laraplate\ERP\Filament\Resources\StockLevels\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Laraplate\ERP\Filament\Resources\StockLevels\StockLevelResource;
use Override;

class ListStockLevels extends ListRecords
{
    #[Override]
    protected static string $resource = StockLevelResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
