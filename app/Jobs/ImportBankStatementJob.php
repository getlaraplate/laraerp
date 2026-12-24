<?php

declare(strict_types=1);

namespace Laraplate\ERP\Jobs;

use Filament\Notifications\Notification;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Storage;
use Laraplate\Core\Models\User;
use Laraplate\ERP\Exceptions\BankStatementAlreadyImportedException;
use Laraplate\ERP\Models\BankStatement;
use Laraplate\ERP\Scopes\BelongsToCompanyScope;
use Laraplate\ERP\Services\Banking\BankStatementCsvImporter;
use Laraplate\ERP\Services\Banking\BankStatementImportService;
use Throwable;

/**
 * Parses an uploaded bank statement and writes its lines in chunked transactions. The payload carries the
 * statement id and the path of the file on the `local` disk, never the file contents. Unique per statement, and a
 * statement that is already imported or already holds lines is refused, also when another attempt imports it while
 * this one parses (the import re-checks under a row lock). The initiating user gets a database
 * notification on success and on failure.
 */
final class ImportBankStatementJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $timeout = 600;

    public int $tries = 1;

    public function __construct(
        public readonly int $statementId,
        public readonly string $storedPath,
        public readonly string $format = 'auto',
        public readonly ?int $userId = null,
    ) {
        $this->onQueue('imports');
    }

    public function uniqueId(): string
    {
        return (string) $this->statementId;
    }

    public function handle(BankStatementImportService $import_service, BankStatementCsvImporter $csv_importer): void
    {
        $statement = $this->statement();

        if ($statement === null) {
            return;
        }

        try {
            if ($statement->imported_at !== null || $statement->lines()->exists()) {
                throw BankStatementAlreadyImportedException::forStatement($this->statementId);
            }

            $path = Storage::disk('local')->path($this->storedPath);

            $count = $this->format === 'csv'
                ? $csv_importer->import($statement, $path)
                : $import_service->importFile($statement, $path, $this->format);
        } catch (BankStatementAlreadyImportedException) {
            $this->notify(__('erp.messages.statementAlreadyImported'), 'info');
            $this->delete();

            return;
        }

        $this->notify(__('erp.messages.importedStatementLines', ['count' => $count]), 'success');
    }

    public function failed(Throwable $exception): void
    {
        $this->notify(__('erp.messages.statementImportFailed', ['reason' => $exception->getMessage()]), 'danger');
    }

    private function statement(): ?BankStatement
    {
        return BankStatement::query()->withoutGlobalScope(BelongsToCompanyScope::class)->find($this->statementId);
    }

    /**
     * @param  'success'|'danger'|'info'  $level
     */
    private function notify(string $title, string $level): void
    {
        if ($this->userId === null) {
            return;
        }

        $user = User::query()->find($this->userId);

        if ($user === null) {
            return;
        }

        $notification = Notification::make()->title($title);

        match ($level) {
            'success' => $notification->success(),
            'danger' => $notification->danger(),
            'info' => $notification->info(),
        };

        $notification->sendToDatabase($user);
    }
}
