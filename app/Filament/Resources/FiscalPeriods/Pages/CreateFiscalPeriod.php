<?php

declare(strict_types=1);

namespace Laraplate\ERP\Filament\Resources\FiscalPeriods\Pages;

use Filament\Resources\Pages\CreateRecord;
use Laraplate\Core\Filament\Utils\HasCloseOrCancelFormAction;
use Laraplate\ERP\Filament\Resources\FiscalPeriods\FiscalPeriodResource;
use Override;

final class CreateFiscalPeriod extends CreateRecord
{
    use HasCloseOrCancelFormAction;

    #[Override]
    protected static string $resource = FiscalPeriodResource::class;
}
