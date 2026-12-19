<?php

declare(strict_types=1);

namespace Laraplate\ERP\Filament\Resources\FiscalYears\Pages;

use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Laraplate\Core\Filament\Utils\HasCloseOrCancelFormAction;
use Laraplate\ERP\Filament\Resources\FiscalYears\Actions\FiscalYearActions;
use Laraplate\ERP\Filament\Resources\FiscalYears\FiscalYearResource;
use Override;

final class EditFiscalYear extends EditRecord
{
    use HasCloseOrCancelFormAction;

    #[Override]
    protected static string $resource = FiscalYearResource::class;

    /**
     * @return array<int, \Filament\Actions\Action>
     */
    #[Override]
    protected function getHeaderActions(): array
    {
        return [
            FiscalYearActions::close(),
            DeleteAction::make(),
        ];
    }
}
