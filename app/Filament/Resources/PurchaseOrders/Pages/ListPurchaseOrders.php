<?php

declare(strict_types=1);

namespace Laraplate\ERP\Filament\Resources\PurchaseOrders\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Laraplate\ERP\Filament\Resources\PurchaseOrders\PurchaseOrderResource;
use Override;

class ListPurchaseOrders extends ListRecords
{
    #[Override]
    protected static string $resource = PurchaseOrderResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
