<?php

declare(strict_types=1);

namespace Laraplate\ERP\Filament\Resources\PaymentRuns\Pages;

use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Laraplate\Core\Filament\Utils\HasCloseOrCancelFormAction;
use Laraplate\ERP\Filament\Resources\PaymentRuns\PaymentRunResource;
use Laraplate\ERP\Models\BankAccount;
use Laraplate\ERP\Services\Payments\PaymentRunBuilderService;
use Laraplate\ERP\Support\ErpConnectionContext;
use Override;

final class CreatePaymentRun extends CreateRecord
{
    use HasCloseOrCancelFormAction;

    #[Override]
    protected static string $resource = PaymentRunResource::class;

    /**
     * @param  array<string, mixed>  $data
     */
    #[Override]
    protected function handleRecordCreation(array $data): Model
    {
        return app(PaymentRunBuilderService::class)->build(
            (int) $data['company_id'],
            (int) $data['bank_account_id'],
            array_map('intval', $data['payment_schedule_line_ids'] ?? []),
            (string) $data['execution_date'],
            $this->bankAccountSource(),
        );
    }

    private function bankAccountSource(): BankAccount
    {
        return app(ErpConnectionContext::class)->model(BankAccount::class);
    }
}
