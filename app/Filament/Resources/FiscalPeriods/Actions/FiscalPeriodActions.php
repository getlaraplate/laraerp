<?php

declare(strict_types=1);

namespace Laraplate\ERP\Filament\Resources\FiscalPeriods\Actions;

use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Laraplate\ERP\Models\FiscalPeriod;
use Laraplate\ERP\Services\Accounting\FiscalPeriodCloser;

final class FiscalPeriodActions
{
    public static function close(): Action
    {
        return Action::make('close_period')
            ->label(__('erp.actions.closePeriod'))
            ->icon(Heroicon::OutlinedLockClosed)
            ->color('warning')
            ->requiresConfirmation()
            ->authorize(static fn (FiscalPeriod $record): bool => auth()->user()?->can('close', $record) ?? false)
            ->visible(static fn (FiscalPeriod $record): bool => ! $record->is_closed)
            ->action(static function (FiscalPeriod $record): void {
                resolve(FiscalPeriodCloser::class)->closePeriod($record);

                Notification::make()
                    ->title(__('erp.messages.fiscalPeriodClosed'))
                    ->success()
                    ->send();
            });
    }

    public static function reopen(): Action
    {
        return Action::make('reopen_period')
            ->label(__('erp.actions.reopenPeriod'))
            ->icon(Heroicon::OutlinedLockOpen)
            ->color('gray')
            ->requiresConfirmation()
            ->authorize(static fn (FiscalPeriod $record): bool => auth()->user()?->can('reopen', $record) ?? false)
            ->visible(static fn (FiscalPeriod $record): bool => $record->is_closed)
            ->action(static function (FiscalPeriod $record): void {
                resolve(FiscalPeriodCloser::class)->reopenPeriod($record);

                Notification::make()
                    ->title(__('erp.messages.fiscalPeriodReopened'))
                    ->success()
                    ->send();
            });
    }
}
