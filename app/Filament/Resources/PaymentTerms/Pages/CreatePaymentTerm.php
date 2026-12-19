<?php

declare(strict_types=1);

namespace Laraplate\ERP\Filament\Resources\PaymentTerms\Pages;

use Filament\Resources\Pages\CreateRecord;
use Laraplate\Core\Filament\Utils\HasCloseOrCancelFormAction;
use Laraplate\ERP\Filament\Resources\PaymentTerms\PaymentTermResource;
use Override;

final class CreatePaymentTerm extends CreateRecord
{
    use HasCloseOrCancelFormAction;

    #[Override]
    protected static string $resource = PaymentTermResource::class;
}
