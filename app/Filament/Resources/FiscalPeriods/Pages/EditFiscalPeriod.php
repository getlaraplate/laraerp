<?php

declare(strict_types=1);

namespace Laraplate\ERP\Filament\Resources\FiscalPeriods\Pages;

use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Laraplate\Core\Filament\Utils\HasCloseOrCancelFormAction;
use Laraplate\ERP\Filament\Resources\FiscalPeriods\Actions\FiscalPeriodActions;
use Laraplate\ERP\Filament\Resources\FiscalPeriods\FiscalPeriodResource;
use Override;

final class EditFiscalPeriod extends EditRecord
{
    use HasCloseOrCancelFormAction;

    #[Override]
    protected static string $resource = FiscalPeriodResource::class;

    /**
     * @return array<int, \Filament\Actions\Action>
     */
    #[Override]
    protected function getHeaderActions(): array
    {
        return [
            FiscalPeriodActions::close(),
            FiscalPeriodActions::reopen(),
            DeleteAction::make(),
        ];
    }
}
