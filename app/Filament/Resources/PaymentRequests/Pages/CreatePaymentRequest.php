<?php

declare(strict_types=1);

namespace Laraplate\ERP\Filament\Resources\PaymentRequests\Pages;

use Filament\Resources\Pages\CreateRecord;
use Laraplate\Core\Filament\Utils\HasCloseOrCancelFormAction;
use Laraplate\ERP\Casts\PaymentRequestStatus;
use Laraplate\ERP\Filament\Resources\PaymentRequests\PaymentRequestResource;
use Override;

final class CreatePaymentRequest extends CreateRecord
{
    use HasCloseOrCancelFormAction;

    #[Override]
    protected static string $resource = PaymentRequestResource::class;

    #[Override]
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $data['status'] = PaymentRequestStatus::Draft->value;
        $data['provider_code'] = 'stub';

        return $data;
    }
}
