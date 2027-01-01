<?php

declare(strict_types=1);

namespace Laraplate\ERP\Filament\Resources\SupplierReturns\Pages;

use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;
use Laraplate\Core\Filament\Utils\HasCloseOrCancelFormAction;
use Laraplate\ERP\Casts\ReturnStatus;
use Laraplate\ERP\Filament\Resources\Invoices\InvoiceResource;
use Laraplate\ERP\Filament\Resources\SupplierReturns\SupplierReturnResource;
use Laraplate\ERP\Models\SupplierReturn;
use Laraplate\ERP\Services\Returns\SupplierReturnService;
use Override;

final class EditSupplierReturn extends EditRecord
{
    use HasCloseOrCancelFormAction;

    #[Override]
    protected static string $resource = SupplierReturnResource::class;

    #[Override]
    protected function getHeaderActions(): array
    {
        return [
            Action::make('approve')
                ->label(__('erp.actions.approve'))
                ->icon(Heroicon::OutlinedCheckCircle)
                ->color('info')
                ->requiresConfirmation()
                ->authorize(static fn (SupplierReturn $record): bool => auth()->user()?->can('approve', $record) ?? false)
                ->visible(fn (): bool => $this->record instanceof SupplierReturn
                    && $this->record->status === ReturnStatus::Draft)
                ->action(function (): void {
                    app(SupplierReturnService::class)->approve($this->record);
                    $this->record->refresh();

                    Notification::make()
                        ->title(__('erp.messages.supplierReturnApproved'))
                        ->success()
                        ->send();
                }),
            Action::make('complete')
                ->label(__('erp.actions.complete'))
                ->icon(Heroicon::OutlinedCheckCircle)
                ->color('success')
                ->requiresConfirmation()
                ->authorize(static fn (SupplierReturn $record): bool => auth()->user()?->can('complete', $record) ?? false)
                ->visible(fn (): bool => $this->record instanceof SupplierReturn
                    && $this->record->status === ReturnStatus::Approved)
                ->action(function (): void {
                    app(SupplierReturnService::class)->complete($this->record);
                    $this->record->refresh();

                    Notification::make()
                        ->title(__('erp.messages.supplierReturnCompleted'))
                        ->success()
                        ->send();
                }),
            Action::make('cancel')
                ->label(__('erp.actions.cancel'))
                ->icon(Heroicon::OutlinedXCircle)
                ->color('danger')
                ->requiresConfirmation()
                ->authorize(static fn (SupplierReturn $record): bool => auth()->user()?->can('cancel', $record) ?? false)
                ->visible(fn (): bool => $this->record instanceof SupplierReturn
                    && in_array($this->record->status, [ReturnStatus::Draft, ReturnStatus::Approved], true))
                ->action(function (): void {
                    app(SupplierReturnService::class)->cancel($this->record);
                    $this->record->refresh();

                    Notification::make()
                        ->title(__('erp.messages.supplierReturnCancelled'))
                        ->success()
                        ->send();
                }),
            Action::make('reverse_processed')
                ->label(__('erp.actions.reverse'))
                ->icon(Heroicon::OutlinedArrowUturnLeft)
                ->color('warning')
                ->requiresConfirmation()
                ->authorize(static fn (SupplierReturn $record): bool => auth()->user()?->can('reverseProcessed', $record) ?? false)
                ->visible(fn (): bool => $this->record instanceof SupplierReturn
                    && $this->record->status === ReturnStatus::Processed
                    && $this->record->debit_note_invoice_id === null)
                ->action(function (): void {
                    app(SupplierReturnService::class)->reverseProcessed($this->record);
                    $this->record->refresh();

                    Notification::make()
                        ->title(__('erp.messages.supplierReturnReversed'))
                        ->success()
                        ->send();
                }),
            Action::make('create_debit_note')
                ->label(__('erp.actions.createDebitNote'))
                ->icon(Heroicon::OutlinedDocumentDuplicate)
                ->requiresConfirmation()
                ->authorize(static fn (SupplierReturn $record): bool => auth()->user()?->can('createDebitNote', $record) ?? false)
                ->visible(fn (): bool => $this->record instanceof SupplierReturn
                    && $this->record->status === ReturnStatus::Processed
                    && $this->record->purchase_order_id !== null
                    && $this->record->debit_note_invoice_id === null)
                ->action(function (): void {
                    $debit_note = app(SupplierReturnService::class)->createDebitNote($this->record);
                    $this->redirect(InvoiceResource::getUrl('edit', ['record' => $debit_note]));
                }),
            DeleteAction::make(),
        ];
    }
}
