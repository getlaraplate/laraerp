<?php

declare(strict_types=1);

namespace Laraplate\ERP\Services\Banking;

use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;
use Laraplate\ERP\Casts\BankStatementLineStatus;
use Laraplate\ERP\Contracts\BankStatementParser;
use Laraplate\ERP\Exceptions\BankStatementAlreadyImportedException;
use Laraplate\ERP\Models\BankStatement;
use Laraplate\ERP\Scopes\BelongsToCompanyScope;
use Laraplate\ERP\Support\ConnectionScopedModels;
use Laraplate\ERP\Support\ConnectionScopedTransaction;

final readonly class BankStatementImportService
{
    /**
     * @var list<BankStatementParser>
     */
    private array $parsers;

    public function __construct(
        Camt053Parser $camt053_parser,
        Mt940Parser $mt940_parser,
    ) {
        $this->parsers = [$camt053_parser, $mt940_parser];
    }

    public function importFile(BankStatement $statement, string $path, string $format = 'auto'): int
    {
        return $this->importLines($statement, $this->parseFile($path, $format));
    }

    /**
     * @return list<BankStatementLineData>
     */
    public function parseFile(string $path, string $format = 'auto'): array
    {
        $contents = file_get_contents($path);

        if (! is_string($contents)) {
            throw ValidationException::withMessages([
                'file' => ['The bank statement file could not be read.'],
            ]);
        }

        $parser = $this->parserFor($path, $contents, $format);

        return $parser->parse($contents);
    }

    /**
     * Validates every line first, then creates them through the model (events, versions and validations stay
     * as before) inside one transaction, iterating in chunks of `erp.banking.import_chunk_size` lines. The
     * statement is stamped `imported_at` in the same transaction, so any failure leaves it untouched. The
     * statement row is locked and `imported_at` re-checked first, so a redelivered attempt writes nothing.
     *
     * @param  list<BankStatementLineData>  $lines
     *
     * @throws BankStatementAlreadyImportedException When another attempt already imported the statement.
     */
    public function importLines(BankStatement $statement, array $lines): int
    {
        foreach ($lines as $index => $line) {
            $this->assertLineIsValid($line, $index);
        }

        $created = 0;
        $chunk_size = max(1, (int) config('erp.banking.import_chunk_size', 500));

        ConnectionScopedTransaction::run($statement, function (ConnectionScopedModels $models) use ($statement, $lines, $chunk_size, &$created): void {
            $locked = $models->query(BankStatement::class)
                ->withoutGlobalScope(BelongsToCompanyScope::class)
                ->whereKey($statement->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->imported_at !== null) {
                throw BankStatementAlreadyImportedException::forStatement((int) $statement->getKey());
            }

            $statement->loadMissing('bank_account');
            $default_currency = $statement->bank_account?->currency ?? 'EUR';

            foreach (array_chunk($lines, $chunk_size) as $chunk) {
                foreach ($chunk as $line) {
                    $statement->lines()->create([
                        'company_id' => $statement->company_id,
                        'booked_at' => CarbonImmutable::parse($line->booked_at)->toDateString(),
                        'value_at' => $line->value_at !== null ? CarbonImmutable::parse($line->value_at)->toDateString() : null,
                        'reference' => $line->reference,
                        'description' => $line->description,
                        'amount_doc' => $line->amount_doc,
                        'currency_doc' => $line->currency_doc !== '' ? $line->currency_doc : $default_currency,
                        'amount_local' => $line->amount_doc,
                        'currency_local' => $default_currency,
                        'fx_rate' => '1.00000000',
                        'status' => BankStatementLineStatus::Imported,
                        'raw_payload' => $line->raw_payload,
                    ]);
                    $created++;
                }
            }

            $statement->imported_at = now();
            $statement->save();
        });

        return $created;
    }

    private function parserFor(string $path, string $contents, string $format): BankStatementParser
    {
        $format = mb_strtolower($format);

        foreach ($this->parsers as $parser) {
            if ($format === 'camt053' && $parser instanceof Camt053Parser) {
                return $parser;
            }

            if ($format === 'mt940' && $parser instanceof Mt940Parser) {
                return $parser;
            }

            if ($format === 'auto' && $parser->supports($path, $contents)) {
                return $parser;
            }
        }

        throw ValidationException::withMessages([
            'file' => ['The bank statement file format is not supported.'],
        ]);
    }

    private function assertLineIsValid(BankStatementLineData $line, int $index): void
    {
        if ($line->booked_at === '' || $line->description === '' || ! is_numeric($line->amount_doc)) {
            throw ValidationException::withMessages([
                'file' => ['Bank statement line ' . ($index + 1) . ' is missing a booked date, description, or numeric amount.'],
            ]);
        }
    }
}
