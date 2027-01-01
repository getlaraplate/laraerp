<?php

declare(strict_types=1);

namespace Laraplate\ERP\Filament\Resources\PaymentRuns\Actions;

use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Laraplate\ERP\Casts\PaymentRunStatus;
use Laraplate\ERP\Models\PaymentRun;
use Laraplate\ERP\Services\Payments\CbiBonificiExporter;
use Laraplate\ERP\Services\Payments\SepaPain001Exporter;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class PaymentRunActions
{
    public static function approve(): Action
    {
        return Action::make('approve')
            ->label(__('erp.actions.approve'))
            ->icon(Heroicon::OutlinedCheckCircle)
            ->color('success')
            ->requiresConfirmation()
            ->authorize(static fn (PaymentRun $record): bool => auth()->user()?->can('update', $record) ?? false)
            ->visible(static fn (PaymentRun $record): bool => $record->status === PaymentRunStatus::Draft)
            ->action(static function (PaymentRun $record): void {
                $record->status = PaymentRunStatus::Approved;
                $record->approved_at = now();
                $record->save();

                Notification::make()
                    ->title(__('erp.messages.paymentRunApproved'))
                    ->success()
                    ->send();
            });
    }

    public static function exportSepa(): Action
    {
        return Action::make('export_sepa')
            ->label(__('erp.actions.exportSepa'))
            ->icon(Heroicon::OutlinedArrowDownTray)
            ->color('primary')
            ->authorize(static fn (PaymentRun $record): bool => auth()->user()?->can('exportSepa', $record) ?? false)
            ->visible(static fn (PaymentRun $record): bool => $record->status === PaymentRunStatus::Approved)
            ->action(static function (PaymentRun $record): StreamedResponse {
                $xml = app(SepaPain001Exporter::class)->export($record);
                $file_name = $record->fresh()?->export_file_name ?? 'payment-run-pain001.xml';

                return response()->streamDownload(static function () use ($xml): void {
                    echo $xml;
                }, $file_name, [
                    'Content-Type' => 'application/xml; charset=UTF-8',
                ]);
            });
    }

    public static function exportCbiBonifici(): Action
    {
        return Action::make('export_cbi_bonifici')
            ->label(__('erp.actions.exportCbi'))
            ->icon(Heroicon::OutlinedArrowDownTray)
            ->color('gray')
            ->authorize(static fn (PaymentRun $record): bool => auth()->user()?->can('exportCbiBonifici', $record) ?? false)
            ->visible(static fn (PaymentRun $record): bool => $record->status === PaymentRunStatus::Approved)
            ->action(static function (PaymentRun $record): StreamedResponse {
                $content = app(CbiBonificiExporter::class)->export($record);
                $file_name = $record->fresh()?->export_file_name ?? 'payment-run-cbi-bonifici.txt';

                return response()->streamDownload(static function () use ($content): void {
                    echo $content;
                }, $file_name, [
                    'Content-Type' => 'text/plain; charset=UTF-8',
                ]);
            });
    }

    public static function cancel(): Action
    {
        return Action::make('cancel')
            ->label(__('erp.actions.cancel'))
            ->icon(Heroicon::OutlinedXCircle)
            ->color('danger')
            ->requiresConfirmation()
            ->authorize(static fn (PaymentRun $record): bool => auth()->user()?->can('update', $record) ?? false)
            ->visible(static fn (PaymentRun $record): bool => in_array($record->status, [
                PaymentRunStatus::Draft,
                PaymentRunStatus::Approved,
            ], true))
            ->action(static function (PaymentRun $record): void {
                $record->status = PaymentRunStatus::Cancelled;
                $record->save();

                $record->lines()->update(['status' => \Laraplate\ERP\Casts\PaymentRunLineStatus::Cancelled->value]);

                Notification::make()
                    ->title(__('erp.messages.paymentRunCancelled'))
                    ->success()
                    ->send();
            });
    }
}
