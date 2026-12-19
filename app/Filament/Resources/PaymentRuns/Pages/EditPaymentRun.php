<?php

declare(strict_types=1);

namespace Laraplate\ERP\Filament\Resources\PaymentRuns\Pages;

use Filament\Resources\Pages\EditRecord;
use Laraplate\Core\Filament\Utils\HasCloseOrCancelFormAction;
use Laraplate\ERP\Filament\Resources\PaymentRuns\Actions\PaymentRunActions;
use Laraplate\ERP\Filament\Resources\PaymentRuns\PaymentRunResource;
use Override;

final class EditPaymentRun extends EditRecord
{
    use HasCloseOrCancelFormAction;

    #[Override]
    protected static string $resource = PaymentRunResource::class;

    /**
     * @return array<int, \Filament\Actions\Action>
     */
    #[Override]
    protected function getHeaderActions(): array
    {
        return [
            PaymentRunActions::approve(),
            PaymentRunActions::exportSepa(),
            PaymentRunActions::exportCbiBonifici(),
            PaymentRunActions::cancel(),
        ];
    }
}
