<?php

declare(strict_types=1);

namespace Laraplate\ERP\Services\Cash;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;
use Laraplate\ERP\Casts\AccountKind;
use Laraplate\ERP\Casts\MovementType;
use Laraplate\ERP\Contracts\CurrencyConverter;
use Laraplate\ERP\Models\Account;
use Laraplate\ERP\Models\Company;
use Laraplate\ERP\Models\FiscalPeriod;
use Laraplate\ERP\Models\JournalEntry;
use Laraplate\ERP\Models\Movement;
use Laraplate\ERP\Services\Accounting\JournalPostingService;
use Laraplate\ERP\Support\ConnectionScopedModels;
use Laraplate\ERP\Support\ConnectionScopedTransaction;
use Laraplate\ERP\Support\Decimal;
use Laraplate\ERP\ValueObjects\Money;

final readonly class MovementPostingService
{
    public function __construct(
        private JournalPostingService $journal_posting_service,
        private CurrencyConverter $currency_converter,
    ) {}

    public function post(Movement $movement): JournalEntry
    {
        return ConnectionScopedTransaction::run($movement, function (ConnectionScopedModels $models) use ($movement): JournalEntry {
            $movement_query = $models->query(Movement::class);
            $journal_entry_query = $models->query(JournalEntry::class);
            $company_query = $models->query(Company::class);
            $account_query = $models->query(Account::class);
            $models->model(FiscalPeriod::class);
            $locked = $movement_query->withoutGlobalScopes()->lockForUpdate()->whereKey($movement->id)->firstOrFail();

            if ($locked->posted_journal_entry_id !== null) {
                return $journal_entry_query->withoutGlobalScopes()->whereKey($locked->posted_journal_entry_id)->firstOrFail();
            }

            $company = $company_query->withoutGlobalScopes()->whereKey($locked->company_id)->firstOrFail();
            $counterparty = $account_query->withoutGlobalScopes()->whereKey($locked->counterparty_account_id)->firstOrFail();
            $this->validateCounterparty($locked, $counterparty);
            $bank_cash = $this->bankCashAccount($models, $company);
            $occurred_on = CarbonImmutable::parse($locked->occurred_on);
            $conversion = $this->currency_converter->convert(
                $locked,
                mb_strtoupper((string) $locked->currency_doc),
                mb_strtoupper((string) $company->default_currency),
                (string) $locked->amount_doc,
                $occurred_on,
            );
            $currency_doc = mb_strtoupper((string) $locked->currency_doc);
            $currency_local = mb_strtoupper((string) $company->default_currency);
            $amount_doc = Money::of((string) $locked->amount_doc, $currency_doc)->amount;
            $amount_local = Money::of((string) $conversion['amount'], $currency_local)->amount;
            $fx_rate = number_format($conversion['rate'], 8, '.', '');
            $description = $locked->description ?: 'Cash movement #' . (string) $locked->id;
            $lines = $this->journalLines($locked, $counterparty, $bank_cash, $amount_doc, $amount_local, $currency_local, $fx_rate, $description);
            $entry = $this->journal_posting_service->post(
                $company,
                $lines,
                $this->fiscalPeriod($models, $company, $occurred_on),
                $description,
                null,
                $locked,
                $occurred_on,
            );

            $locked->amount_local = $amount_local;
            $locked->currency_local = $currency_local;
            $locked->fx_rate = $fx_rate;
            $locked->posted_journal_entry_id = (int) $entry->id;
            $locked->save();

            return $entry;
        });
    }

    public function validateCounterparty(Movement $movement, Account $account): void
    {
        $expected_kind = match ($movement->type) {
            MovementType::Income => AccountKind::Revenue,
            MovementType::Expense => AccountKind::Expense,
            MovementType::Contribution, MovementType::Withdrawal => AccountKind::Liability,
        };

        if ((int) $account->company_id !== (int) $movement->company_id || $account->kind !== $expected_kind || ! $account->is_active) {
            throw ValidationException::withMessages([
                'counterparty_account_id' => [sprintf(
                    '%s movements require an active %s account from the same company.',
                    ucfirst($movement->type->value),
                    $expected_kind->value,
                )],
            ]);
        }
    }

    private function bankCashAccount(ConnectionScopedModels $models, Company $company): Account
    {
        $account = $models->query(Account::class)->withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->where('meta->erp_role', 'bank_cash')
            ->where('is_active', true)
            ->first();

        if (! $account instanceof Account) {
            throw ValidationException::withMessages(['accounts' => ['Chart of accounts missing active role: bank_cash']]);
        }

        return $account;
    }

    /**
     * @return list<array<string, int|string>>
     */
    private function journalLines(Movement $movement, Account $counterparty, Account $bank_cash, string $amount_doc, string $amount_local, string $currency_local, string $fx_rate, string $description): array
    {
        $base = fn (Account $account, string $doc, string $local): array => [
            'account_id' => (int) $account->id,
            'amount_doc' => $doc,
            'currency_doc' => mb_strtoupper((string) $movement->currency_doc),
            'amount_local' => $local,
            'currency_local' => $currency_local,
            'fx_rate' => $fx_rate,
            'description' => $description,
        ];

        return match ($movement->type) {
            MovementType::Income, MovementType::Contribution => [
                $base($bank_cash, $amount_doc, $amount_local),
                $base($counterparty, Decimal::negate($amount_doc), Decimal::negate($amount_local)),
            ],
            MovementType::Expense, MovementType::Withdrawal => [
                $base($counterparty, $amount_doc, $amount_local),
                $base($bank_cash, Decimal::negate($amount_doc), Decimal::negate($amount_local)),
            ],
        };
    }

    private function fiscalPeriod(ConnectionScopedModels $models, Company $company, CarbonImmutable $date): ?FiscalPeriod
    {
        return $models->query(FiscalPeriod::class)->withoutGlobalScopes()
            ->whereHas('fiscal_year', static fn (Builder $query): Builder => $query->withoutGlobalScopes()->where('company_id', $company->id))
            ->whereDate('start_date', '<=', $date)
            ->whereDate('end_date', '>=', $date)
            ->first();
    }
}
