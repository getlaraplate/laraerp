<?php

declare(strict_types=1);

namespace Modules\ERP\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Storage;
use Modules\ERP\Models\BankStatement;
use Modules\ERP\Services\Banking\BankStatementCsvImporter;
use Modules\ERP\Services\Banking\BankStatementImportService;

/**
 * Parses an uploaded bank statement and writes its lines in chunked inserts. The payload carries the statement id
 * and the path of the file on the `local` disk, never the file contents.
 */
final class ImportBankStatementJob implements ShouldQueue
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
    ) {
        $this->onQueue('imports');
    }

    public function handle(BankStatementImportService $import_service, BankStatementCsvImporter $csv_importer): void
    {
        $statement = BankStatement::query()->withoutGlobalScopes()->find($this->statementId);

        if ($statement === null) {
            return;
        }

        $path = Storage::disk('local')->path($this->storedPath);

        if ($this->format === 'csv') {
            $csv_importer->import($statement, $path);

            return;
        }

        $import_service->importFile($statement, $path, $this->format);
    }
}
