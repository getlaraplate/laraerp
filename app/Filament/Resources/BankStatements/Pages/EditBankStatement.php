<?php

declare(strict_types=1);

namespace Laraplate\ERP\Filament\Resources\BankStatements\Pages;

use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;
use Laraplate\Core\Filament\Utils\HasCloseOrCancelFormAction;
use Laraplate\ERP\Filament\Resources\BankStatements\BankStatementResource;
use Laraplate\ERP\Jobs\ImportBankStatementJob;
use Laraplate\ERP\Models\BankStatement;
use Override;

final class EditBankStatement extends EditRecord
{
    use HasCloseOrCancelFormAction;

    #[Override]
    protected static string $resource = BankStatementResource::class;

    #[Override]
    protected function getHeaderActions(): array
    {
        return [
            Action::make('import_file')
                ->label(__('erp.actions.importFile'))
                ->icon(Heroicon::OutlinedArrowUpTray)
                ->authorize(static fn (BankStatement $record): bool => auth()->user()?->can('importFile', $record) ?? false)
                ->form([
                    FileUpload::make('file')
                        ->label(__('erp.fields.statement_file'))
                        ->disk('local')
                        ->directory('erp-bank-statements')
                        ->acceptedFileTypes(['text/csv', 'text/plain', 'text/xml', 'application/xml'])
                        ->required(),
                    Select::make('format')
                        ->options([
                            'auto' => __('erp.help.autoDetect'),
                            'csv' => 'CSV',
                            'camt053' => 'CAMT.053',
                            'mt940' => 'MT940',
                        ])
                        ->default('auto')
                        ->required(),
                ])
                ->action(function (array $data): void {
                    /** @var BankStatement $statement */
                    $statement = $this->record;
                    ImportBankStatementJob::dispatch($statement->id, (string) $data['file'], (string) ($data['format'] ?? 'auto'), auth()->id() !== null ? (int) auth()->id() : null);

                    Notification::make()
                        ->title(__('erp.messages.statementImportQueued'))
                        ->success()
                        ->send();
                }),
            DeleteAction::make(),
        ];
    }
}
