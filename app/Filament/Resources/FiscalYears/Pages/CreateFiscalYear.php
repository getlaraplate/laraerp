<?php

declare(strict_types=1);

namespace Laraplate\ERP\Filament\Resources\FiscalYears\Pages;

use Filament\Resources\Pages\CreateRecord;
use Laraplate\Core\Filament\Utils\HasCloseOrCancelFormAction;
use Laraplate\ERP\Filament\Resources\FiscalYears\FiscalYearResource;
use Override;

final class CreateFiscalYear extends CreateRecord
{
    use HasCloseOrCancelFormAction;

    #[Override]
    protected static string $resource = FiscalYearResource::class;
}
