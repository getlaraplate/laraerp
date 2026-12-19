<?php

declare(strict_types=1);

namespace Laraplate\ERP\Filament\Resources\VatRegister\Pages;

use Filament\Resources\Pages\ListRecords;
use Laraplate\ERP\Filament\Resources\VatRegister\VatRegisterResource;
use Override;

final class ListVatRegisterEntries extends ListRecords
{
    #[Override]
    protected static string $resource = VatRegisterResource::class;
}
