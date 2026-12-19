<?php

declare(strict_types=1);

namespace Laraplate\ERP\Filament\Resources\DeliveryNotes\Actions;

use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Laraplate\ERP\Models\DeliveryNote;

final class DeliveryNotePostingActions
{
    public static function post(): Action
    {
        return Action::make('post')
            ->label(__('erp.actions.postInventory'))
            ->icon(Heroicon::OutlinedCheckCircle)
            ->color('success')
            ->requiresConfirmation()
            ->authorize(static fn (DeliveryNote $record): bool => auth()->user()?->can('post', $record) ?? false)
            ->visible(static fn (DeliveryNote $record): bool => $record->posted_at === null)
            ->action(static function (DeliveryNote $record): void {
                $record->update(['posted_at' => now()]);

                Notification::make()
                    ->title(__('erp.messages.deliveryNotePosted'))
                    ->success()
                    ->send();
            });
    }

    public static function unpost(): Action
    {
        return Action::make('unpost')
            ->label(__('erp.actions.unpostInventory'))
            ->icon(Heroicon::OutlinedXCircle)
            ->color('danger')
            ->requiresConfirmation()
            ->authorize(static fn (DeliveryNote $record): bool => auth()->user()?->can('unpost', $record) ?? false)
            ->visible(static fn (DeliveryNote $record): bool => $record->posted_at !== null)
            ->action(static function (DeliveryNote $record): void {
                $record->update(['posted_at' => null]);

                Notification::make()
                    ->title(__('erp.messages.deliveryNoteUnposted'))
                    ->success()
                    ->send();
            });
    }
}
