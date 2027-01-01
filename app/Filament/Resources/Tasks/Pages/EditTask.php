<?php

declare(strict_types=1);

namespace Laraplate\ERP\Filament\Resources\Tasks\Pages;

use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;
use Laraplate\Core\Filament\Utils\HasCloseOrCancelFormAction;
use Laraplate\ERP\Filament\Resources\Tasks\TaskResource;
use Laraplate\ERP\Models\Task;
use Laraplate\ERP\Services\Calendar\TaskIcsExporter;
use Override;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class EditTask extends EditRecord
{
    use HasCloseOrCancelFormAction;

    #[Override]
    protected static string $resource = TaskResource::class;

    #[Override]
    protected function getHeaderActions(): array
    {
        return [
            Action::make('export_ics')->label(__('erp.actions.exportCalendar'))->icon(Heroicon::OutlinedArrowDownTray)
                ->authorize(static fn (Task $record): bool => auth()->user()?->can('exportIcs', $record) ?? false)
                ->action(static function (Task $record): StreamedResponse {
                    $exporter = resolve(TaskIcsExporter::class);
                    $ics = $exporter->export($record);

                    return response()->streamDownload(static function () use ($ics): void {
                        echo $ics;
                    }, $exporter->fileName($record), ['Content-Type' => 'text/calendar; charset=UTF-8']);
                }),
            DeleteAction::make(),
        ];
    }
}
