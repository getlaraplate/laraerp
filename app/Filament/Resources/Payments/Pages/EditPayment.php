<?php

declare(strict_types=1);

namespace Laraplate\ERP\Filament\Resources\Payments\Pages;

use Filament\Resources\Pages\EditRecord;
use Laraplate\Core\Filament\Utils\HasCloseOrCancelFormAction;
use Laraplate\ERP\Filament\Resources\Payments\PaymentResource;
use Override;

final class EditPayment extends EditRecord
{
    use HasCloseOrCancelFormAction;

    #[Override]
    protected static string $resource = PaymentResource::class;
}
