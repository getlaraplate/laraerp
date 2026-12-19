<?php

declare(strict_types=1);

namespace Laraplate\ERP\Filament\Resources\PaymentRuns\Pages;

use Filament\Resources\Pages\ListRecords;
use Laraplate\ERP\Filament\Resources\PaymentRuns\PaymentRunResource;
use Override;

final class ListPaymentRuns extends ListRecords
{
    #[Override]
    protected static string $resource = PaymentRunResource::class;
}
