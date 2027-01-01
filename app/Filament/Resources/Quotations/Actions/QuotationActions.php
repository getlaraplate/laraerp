<?php

declare(strict_types=1);

namespace Laraplate\ERP\Filament\Resources\Quotations\Actions;

use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Laraplate\ERP\Filament\Resources\Quotations\QuotationResource;
use Laraplate\ERP\Models\Quotation;
use Laraplate\ERP\Services\Quotations\QuotationRevisionService;

final class QuotationActions
{
    public static function createRevision(): Action
    {
        return Action::make('create_revision')
            ->label(__('erp.actions.createRevision'))
            ->icon(Heroicon::OutlinedDocumentDuplicate)
            ->requiresConfirmation()
            ->authorize(static fn (Quotation $record): bool => auth()->user()?->can('createRevision', $record) ?? false)
            ->visible(static fn (Quotation $record): bool => ($record->isLocked() || $record->status->value !== 'draft') && ! $record->revision()->exists())
            ->action(static function (Quotation $record, Action $action): void {
                $revision = app(QuotationRevisionService::class)->createRevision($record);

                Notification::make()->title(__('erp.messages.quotationRevisionCreated'))->success()->send();
                $action->redirect(QuotationResource::getUrl('edit', ['record' => $revision]));
            });
    }

    public static function unlock(): Action
    {
        return Action::make('unlock')
            ->label(__('erp.actions.unlock'))
            ->icon(Heroicon::OutlinedLockOpen)
            ->color('warning')
            ->requiresConfirmation()
            ->authorize(static fn (Quotation $record): bool => auth()->user()?->can('unlock', $record) ?? false)
            ->visible(static fn (Quotation $record): bool => $record->isLocked())
            ->action(static function (Quotation $record): void {
                $record->unlock();

                Notification::make()
                    ->title(__('erp.messages.quotationUnlocked'))
                    ->success()
                    ->send();
            });
    }
}
