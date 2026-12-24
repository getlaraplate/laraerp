<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Sleep;
use Laraplate\CRM\Models\Counterparty;
use Laraplate\ERP\Models\Company;
use Laraplate\ERP\Models\Party;

uses(RefreshDatabase::class);

/**
 * Whether another owner could take the counterparty identity lock now; a lock it takes is given back at once.
 *
 * @param  array<string, mixed>  $identity
 */
function erp_identity_lock_is_free(array $identity): bool
{
    $probe = Cache::lock('crm:counterparty:' . Counterparty::identityLockKey($identity), 1);

    if (! $probe->get()) {
        return false;
    }

    $probe->release();

    return true;
}

it('holds the counterparty identity lock of a new party until the outer transaction commits', function (): void {
    $company = Company::factory()->create();
    $identity = ['name' => 'Beta S.r.l.', 'fiscal_country' => 'IT', 'vat_number' => 'IT01111111111'];
    $heldInside = [];

    (new Party)->getConnection()->transaction(static function () use ($company, $identity, &$heldInside): void {
        Party::query()->create(['company_id' => $company->getKey(), ...$identity]);

        $heldInside[] = ! erp_identity_lock_is_free($identity);
    });

    expect($heldInside)->toBe([true])
        ->and(erp_identity_lock_is_free($identity))->toBeTrue()
        ->and(Counterparty::query()->count())->toBe(1);
});

it('attaches two parties of one identity saved in one transaction to one counterparty', function (): void {
    Sleep::fake(syncWithCarbon: true);
    $identity = ['name' => 'Beta S.r.l.', 'fiscal_country' => 'IT', 'vat_number' => 'IT01111111111'];
    [$first, $second] = Company::factory()->count(2)->create()->all();

    [$firstParty, $secondParty] = (new Party)->getConnection()->transaction(static fn (): array => [
        Party::query()->create(['company_id' => $first->getKey(), ...$identity]),
        Party::query()->create(['company_id' => $second->getKey(), ...$identity]),
    ]);

    expect($secondParty->counterparty_id)->toBe($firstParty->counterparty_id)
        ->and(Counterparty::query()->count())->toBe(1)
        ->and(erp_identity_lock_is_free($identity))->toBeTrue();
});
