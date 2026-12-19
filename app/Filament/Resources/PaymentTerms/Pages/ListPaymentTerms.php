<?php

declare(strict_types=1);

namespace Laraplate\ERP\Filament\Resources\PaymentTerms\Pages;

use Filament\Resources\Pages\ListRecords;
use Laraplate\ERP\Filament\Resources\PaymentTerms\PaymentTermResource;
use Override;

final class ListPaymentTerms extends ListRecords
{
    #[Override]
    protected static string $resource = PaymentTermResource::class;
}
