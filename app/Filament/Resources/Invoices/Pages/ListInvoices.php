<?php

declare(strict_types=1);

namespace Laraplate\ERP\Filament\Resources\Invoices\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Laraplate\ERP\Filament\Resources\Invoices\InvoiceResource;
use Override;

class ListInvoices extends ListRecords
{
    #[Override]
    protected static string $resource = InvoiceResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
