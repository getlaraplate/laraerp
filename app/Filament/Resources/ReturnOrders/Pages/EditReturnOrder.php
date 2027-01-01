<?php

declare(strict_types=1);

namespace Laraplate\ERP\Filament\Resources\ReturnOrders\Pages;

use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;
use Laraplate\Core\Filament\Utils\HasCloseOrCancelFormAction;
use Laraplate\ERP\Casts\ReturnStatus;
use Laraplate\ERP\Filament\Resources\Invoices\InvoiceResource;
use Laraplate\ERP\Filament\Resources\ReturnOrders\ReturnOrderResource;
use Laraplate\ERP\Models\ReturnOrder;
use Laraplate\ERP\Services\Returns\ReturnOrderService;
use Override;

final class EditReturnOrder extends EditRecord
{
    use HasCloseOrCancelFormAction;

    #[Override]
    protected static string $resource = ReturnOrderResource::class;

    #[Override]
    protected function getHeaderActions(): array
    {
        return [
            Action::make('approve')
                ->label(__('erp.actions.approve'))
                ->icon(Heroicon::OutlinedCheckCircle)
                ->color('info')
                ->requiresConfirmation()
                ->authorize(static fn (ReturnOrder $record): bool => auth()->user()?->can('approve', $record) ?? false)
                ->visible(fn (): bool => $this->record instanceof ReturnOrder
                    && $this->record->status === ReturnStatus::Draft)
                ->action(function (): void {
                    app(ReturnOrderService::class)->approve($this->record);
                    $this->record->refresh();

                    Notification::make()
                        ->title(__('erp.messages.returnApproved'))
                        ->success()
                        ->send();
                }),
            Action::make('complete')
                ->label(__('erp.actions.complete'))
                ->icon(Heroicon::OutlinedCheckCircle)
                ->color('success')
                ->requiresConfirmation()
                ->authorize(static fn (ReturnOrder $record): bool => auth()->user()?->can('complete', $record) ?? false)
                ->visible(fn (): bool => $this->record instanceof ReturnOrder
                    && $this->record->status === ReturnStatus::Approved)
                ->action(function (): void {
                    app(ReturnOrderService::class)->complete($this->record);
                    $this->record->refresh();

                    Notification::make()
                        ->title(__('erp.messages.returnCompleted'))
                        ->success()
                        ->send();
                }),
            Action::make('cancel')
                ->label(__('erp.actions.cancel'))
                ->icon(Heroicon::OutlinedXCircle)
                ->color('danger')
                ->requiresConfirmation()
                ->authorize(static fn (ReturnOrder $record): bool => auth()->user()?->can('cancel', $record) ?? false)
                ->visible(fn (): bool => $this->record instanceof ReturnOrder
                    && in_array($this->record->status, [ReturnStatus::Draft, ReturnStatus::Approved], true))
                ->action(function (): void {
                    app(ReturnOrderService::class)->cancel($this->record);
                    $this->record->refresh();

                    Notification::make()
                        ->title(__('erp.messages.returnCancelled'))
                        ->success()
                        ->send();
                }),
            Action::make('reverse_processed')
                ->label(__('erp.actions.reverse'))
                ->icon(Heroicon::OutlinedArrowUturnLeft)
                ->color('warning')
                ->requiresConfirmation()
                ->authorize(static fn (ReturnOrder $record): bool => auth()->user()?->can('reverseProcessed', $record) ?? false)
                ->visible(fn (): bool => $this->record instanceof ReturnOrder
                    && $this->record->status === ReturnStatus::Processed
                    && $this->record->credit_note_invoice_id === null)
                ->action(function (): void {
                    app(ReturnOrderService::class)->reverseProcessed($this->record);
                    $this->record->refresh();

                    Notification::make()
                        ->title(__('erp.messages.returnReversed'))
                        ->success()
                        ->send();
                }),
            Action::make('create_credit_note')
                ->label(__('erp.actions.createCreditNote'))
                ->icon(Heroicon::OutlinedDocumentDuplicate)
                ->requiresConfirmation()
                ->authorize(static fn (ReturnOrder $record): bool => auth()->user()?->can('createCreditNote', $record) ?? false)
                ->visible(fn (): bool => $this->record instanceof ReturnOrder
                    && $this->record->status === ReturnStatus::Processed
                    && $this->record->invoice_id !== null
                    && $this->record->credit_note_invoice_id === null)
                ->action(function (): void {
                    $credit_note = app(ReturnOrderService::class)->createCreditNote($this->record);
                    $this->redirect(InvoiceResource::getUrl('edit', ['record' => $credit_note]));
                }),
            DeleteAction::make(),
        ];
    }
}
