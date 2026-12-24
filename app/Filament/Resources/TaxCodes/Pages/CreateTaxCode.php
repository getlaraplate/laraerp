<?php

declare(strict_types=1);

namespace Laraplate\ERP\Filament\Resources\TaxCodes\Pages;

use Filament\Resources\Pages\CreateRecord;
use Laraplate\Core\Filament\Utils\HasCloseOrCancelFormAction;
use Laraplate\ERP\Filament\Resources\TaxCodes\TaxCodeResource;
use Override;

final class CreateTaxCode extends CreateRecord
{
    use HasCloseOrCancelFormAction;

    #[Override]
    protected static string $resource = TaxCodeResource::class;
}
