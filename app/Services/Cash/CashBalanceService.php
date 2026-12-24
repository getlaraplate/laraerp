<?php

declare(strict_types=1);

namespace Laraplate\ERP\Services\Cash;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Laraplate\ERP\Models\Account;
use Laraplate\ERP\Models\Company;
use Laraplate\ERP\Models\JournalEntryLine;
use Laraplate\ERP\Support\ConnectionScopedModels;
use Laraplate\ERP\Support\Decimal;

final readonly class CashBalanceService
{
    public function balance(Company $company, ?DateTimeInterface $through = null): string
    {
        $models = ConnectionScopedModels::for($company);
        $account_ids = $models->query(Account::class)->withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->where('meta->erp_role', 'bank_cash')
            ->pluck('id');
        $query = $models->query(JournalEntryLine::class)
            ->whereIn('account_id', $account_ids)
            ->whereHas('journal_entry', static function (Builder $query) use ($company, $through): void {
                $query->withoutGlobalScopes()->where('company_id', $company->id)->whereNotNull('posted_at');

                if ($through !== null) {
                    $query->whereDate('posted_at', '<=', $through);
                }
            });

        return $query->pluck('amount_local')->reduce(
            static fn (string $total, mixed $amount): string => Decimal::add($total, (string) $amount),
            '0.0000',
        );
    }
}
