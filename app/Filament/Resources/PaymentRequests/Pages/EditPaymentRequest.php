<?php

declare(strict_types=1);

namespace Laraplate\ERP\Filament\Resources\PaymentRequests\Pages;

use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;
use Laraplate\Core\Filament\Utils\HasCloseOrCancelFormAction;
use Laraplate\ERP\Casts\PaymentRequestStatus;
use Laraplate\ERP\Filament\Resources\PaymentRequests\PaymentRequestResource;
use Laraplate\ERP\Models\PaymentRequest;
use Laraplate\ERP\Services\Payments\PaymentRequestService;
use Override;

final class EditPaymentRequest extends EditRecord
{
    use HasCloseOrCancelFormAction;

    #[Override]
    protected static string $resource = PaymentRequestResource::class;

    #[Override]
    protected function getHeaderActions(): array
    {
        return [
            Action::make('send')->icon(Heroicon::OutlinedPaperAirplane)->requiresConfirmation()
                ->authorize(static fn (PaymentRequest $record): bool => auth()->user()?->can('send', $record) ?? false)
                ->visible(fn (): bool => $this->record instanceof PaymentRequest && $this->record->status === PaymentRequestStatus::Draft)
                ->action(function (): void {
                    resolve(PaymentRequestService::class)->send($this->record);
                    $this->record->refresh();
                    Notification::make()->title(__('erp.messages.paymentRequestSent'))->success()->send();
                }),
            DeleteAction::make()->visible(fn (): bool => $this->record->status === PaymentRequestStatus::Draft),
        ];
    }
}
