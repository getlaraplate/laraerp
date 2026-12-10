<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\ERP\Casts\PaymentDirection;
use Modules\ERP\Models\BankAccount;
use Modules\ERP\Models\BankStatement;
use Modules\ERP\Models\BankStatementLine;
use Modules\ERP\Models\Company;
use Modules\ERP\Models\Party;
use Modules\ERP\Models\Payment;
use Modules\ERP\Services\Banking\BankReconciliationService;

uses(RefreshDatabase::class);

/*
 * Candidates are compared as sets: equally scored payments come back in database order from the per-line query, which
 * has no ORDER BY, and in id order from the batch.
 */
it('computes the suggestions of 25 lines in at most 3 queries, equal to the per-line results', function (): void {
    $company = Company::query()->create([
        'slug' => 'reco-batch',
        'name' => 'Reco Batch',
        'fiscal_country' => 'IT',
        'default_currency' => 'EUR',
    ]);
    $other_company = Company::query()->create([
        'slug' => 'reco-batch-other',
        'name' => 'Reco Batch Other',
        'fiscal_country' => 'IT',
        'default_currency' => 'EUR',
    ]);
    $party = Party::query()->create(['company_id' => $company->id, 'name' => 'Customer', 'is_customer' => true]);
    $other_party = Party::query()->create(['company_id' => $other_company->id, 'name' => 'Other', 'is_customer' => true]);
    $accounts = [
        BankAccount::query()->create(['company_id' => $company->id, 'name' => 'Bank A', 'currency' => 'EUR']),
        BankAccount::query()->create(['company_id' => $company->id, 'name' => 'Bank B', 'currency' => 'EUR']),
    ];
    $statements = array_map(
        static fn (BankAccount $account): BankStatement => BankStatement::query()->create([
            'company_id' => $company->id,
            'bank_account_id' => $account->id,
        ]),
        $accounts,
    );

    // Even days only: SQLite compares a stored date-time string with a bare date, so a payment exactly on a window edge is
    // excluded there while the in-memory filter includes it; PostgreSQL and MySQL include it too.
    $payment = static fn (int $company_id, string $direction, string $date, string $amount, string $currency, ?int $bank_account_id, ?string $reference): Payment => Payment::query()->create([
        'company_id' => $company_id,
        'party_id' => $company_id === (int) $company->id ? $party->id : $other_party->id,
        'direction' => $direction === 'in' ? PaymentDirection::Inbound : PaymentDirection::Outbound,
        'payment_date' => $date,
        'amount_doc' => $amount,
        'currency_doc' => $currency,
        'amount_local' => $amount,
        'currency_local' => $currency,
        'fx_rate' => '1.00000000',
        'bank_account_id' => $bank_account_id,
        'reference' => $reference,
    ]);

    for ($i = 0; $i < 25; $i++) {
        $sign = $i % 4 === 0 ? -1 : 1;
        $amount = 100 + ($i % 6) * 0.75;
        BankStatementLine::query()->create([
            'company_id' => $company->id,
            'bank_statement_id' => $statements[$i % 2]->id,
            'booked_at' => sprintf('2026-05-%02d', 6 + 2 * ($i % 9)),
            'amount_doc' => number_format($sign * $amount, 4, '.', ''),
            'currency_doc' => $i % 11 === 0 ? 'USD' : 'EUR',
            'amount_local' => number_format($sign * $amount, 4, '.', ''),
            'currency_local' => 'EUR',
            'fx_rate' => '1.00000000',
            'reference' => $i % 3 === 0 ? 'REF-' . ($i % 6) : null,
        ]);
    }

    for ($i = 0; $i < 45; $i++) {
        $payment(
            $i % 10 === 9 ? (int) $other_company->id : (int) $company->id,
            $i % 4 === 0 ? 'out' : 'in',
            sprintf('2026-05-%02d', 2 + 2 * ($i % 14)),
            number_format(99 + ($i % 8) * 0.8, 4, '.', ''),
            $i % 13 === 0 ? 'USD' : 'EUR',
            match ($i % 3) {
                0 => null,
                1 => (int) $accounts[0]->id,
                default => (int) $accounts[1]->id,
            },
            $i % 5 === 0 ? 'REF-' . ($i % 6) : null,
        );
    }

    $service = app(BankReconciliationService::class);

    $expected = [];

    foreach (BankStatementLine::query()->orderBy('id')->get() as $line) {
        $expected[(int) $line->id] = $service->suggestPayments($line)->pluck('id')->sort()->values()->all();
    }

    $lines = BankStatementLine::query()->with('bank_statement')->orderBy('id')->get();
    $queries = 0;
    DB::listen(static function () use (&$queries): void {
        $queries++;
    });

    $batched = $service->suggestionsFor($lines);

    expect($queries)->toBeLessThanOrEqual(3)
        ->and(array_map(static fn ($payments): array => $payments->pluck('id')->sort()->values()->all(), $batched))->toBe($expected)
        ->and(array_filter($expected))->not->toBeEmpty();
});

it('returns no suggestions for an empty line set', function (): void {
    expect(app(BankReconciliationService::class)->suggestionsFor(collect()))->toBe([]);
});
