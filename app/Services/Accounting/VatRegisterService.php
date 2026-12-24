<?php

declare(strict_types=1);

namespace Laraplate\ERP\Services\Accounting;

use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;
use Laraplate\ERP\Casts\InvoiceDirection;
use Laraplate\ERP\Casts\InvoiceType;
use Laraplate\ERP\Casts\VatRegisterType;
use Laraplate\ERP\Models\FiscalYear;
use Laraplate\ERP\Models\Invoice;
use Laraplate\ERP\Models\InvoiceLine;
use Laraplate\ERP\Models\VatProtocolSequence;
use Laraplate\ERP\Models\VatRegisterEntry;
use Laraplate\ERP\Services\Taxation\TaxLineCalculator;
use Laraplate\ERP\Support\ConnectionScopedModels;
use Laraplate\ERP\Support\ConnectionScopedTransaction;
use Laraplate\ERP\Support\Decimal;
use RuntimeException;

final class VatRegisterService
{
    public function __construct(private TaxLineCalculator $tax_line_calculator) {}

    public function register(Invoice $invoice): void
    {
        ConnectionScopedTransaction::run($invoice, function (ConnectionScopedModels $models) use ($invoice): void {
            $company_id = (int) $invoice->company_id;
            $posted_at = $invoice->posted_at instanceof CarbonImmutable
                ? $invoice->posted_at
                : CarbonImmutable::parse($invoice->posted_at);

            $register_type = $invoice->direction === InvoiceDirection::Sale
                ? VatRegisterType::Sales
                : VatRegisterType::Purchases;

            $is_credit_note = $invoice->invoice_type === InvoiceType::CreditNote;

            $fiscal_year = $models->query(FiscalYear::class)
                ->withoutGlobalScopes()
                ->where('company_id', $company_id)
                ->where('year', $posted_at->year)
                ->first();

            if ($fiscal_year === null) {
                throw ValidationException::withMessages([
                    'fiscal_year' => ['No fiscal year found for year ' . $posted_at->year . '.'],
                ]);
            }

            $fiscal_year_id = (int) $fiscal_year->id;

            $lines = $models->query(InvoiceLine::class)
                ->where('invoice_id', (int) $invoice->id)
                ->whereNotNull('tax_code_id')
                ->get();

            $grouped = $lines->groupBy('tax_code_id');

            foreach ($grouped as $tax_code_id => $group) {
                $taxable_amount = '0.0000';
                $tax_amount = '0.0000';

                foreach ($group as $line) {
                    $line_net = Decimal::mul((string) $line->quantity, (string) $line->unit_price);
                    $line_tax = $this->tax_line_calculator->lineTax($line_net, (string) $line->tax_rate);

                    $taxable_amount = Decimal::add($taxable_amount, $line_net);
                    $tax_amount = Decimal::add($tax_amount, $line_tax);
                }

                if ($is_credit_note) {
                    $taxable_amount = Decimal::negate($taxable_amount);
                    $tax_amount = Decimal::negate($tax_amount);
                }

                $protocol_number = $this->nextProtocolNumber($models, $company_id, $register_type->value, $fiscal_year_id);

                $models->query(VatRegisterEntry::class)->create([
                    'company_id' => $company_id,
                    'invoice_id' => (int) $invoice->id,
                    'register_type' => $register_type->value,
                    'protocol_number' => $protocol_number,
                    'registration_date' => $posted_at->toDateString(),
                    'fiscal_year_id' => $fiscal_year_id,
                    'tax_code_id' => (int) $tax_code_id,
                    'taxable_amount' => $taxable_amount,
                    'tax_amount' => $tax_amount,
                ]);
            }
        });
    }

    public function unregister(Invoice $invoice): void
    {
        ConnectionScopedModels::for($invoice)->query(VatRegisterEntry::class)
            ->where('invoice_id', (int) $invoice->id)
            ->forceDelete();
    }

    /**
     * Issues the next protocol number from a locked counter row; the row is created on first use.
     * The create runs in a savepoint so a lost first-use race cannot abort the surrounding transaction on PostgreSQL.
     */
    private function nextProtocolNumber(ConnectionScopedModels $models, int $company_id, string $register_type, int $fiscal_year_id): int
    {
        $existing = $this->lockedSequence($models, $company_id, $register_type, $fiscal_year_id);

        if ($existing === null) {
            try {
                $models->model(VatProtocolSequence::class)->getConnection()->transaction(
                    static function () use ($models, $company_id, $register_type, $fiscal_year_id): void {
                        $models->query(VatProtocolSequence::class)->withoutGlobalScopes()->create([
                            'company_id' => $company_id,
                            'register_type' => $register_type,
                            'fiscal_year_id' => $fiscal_year_id,
                            'last_number' => 0,
                        ]);
                    },
                );
            } catch (QueryException $exception) {
                throw_unless($this->isUniqueConstraintViolation($exception), $exception);
            }

            $existing = $this->lockedSequence($models, $company_id, $register_type, $fiscal_year_id);
        }

        throw_if($existing === null, new RuntimeException('Unable to lock the VAT protocol sequence.'));

        $next_number = $existing->last_number + 1;

        $models->query(VatProtocolSequence::class)
            ->withoutGlobalScopes()
            ->whereKey($existing->id)
            ->update([
                'last_number' => $next_number,
                'updated_at' => now(),
            ]);

        return $next_number;
    }

    private function lockedSequence(ConnectionScopedModels $models, int $company_id, string $register_type, int $fiscal_year_id): ?VatProtocolSequence
    {
        return $models->query(VatProtocolSequence::class)
            ->withoutGlobalScopes()
            ->where('company_id', $company_id)
            ->where('register_type', $register_type)
            ->where('fiscal_year_id', $fiscal_year_id)
            ->lockForUpdate()
            ->first();
    }

    private function isUniqueConstraintViolation(QueryException $exception): bool
    {
        $sql_state = (string) ($exception->errorInfo[0] ?? '');
        $message = $exception->getMessage();

        return in_array($sql_state, ['23000', '23505'], true)
            || str_contains($message, 'UNIQUE constraint failed')
            || str_contains($message, 'duplicate key value violates unique constraint');
    }
}
