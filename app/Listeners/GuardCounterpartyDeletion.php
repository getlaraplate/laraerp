<?php

declare(strict_types=1);

namespace Laraplate\ERP\Listeners;

use Illuminate\Validation\ValidationException;
use Laraplate\CRM\Models\Counterparty;
use Laraplate\ERP\Models\Company;
use Laraplate\ERP\Models\Party;
use Laraplate\ERP\Scopes\BelongsToCompanyScope;

/**
 * A counterparty with a live party carries fiscal documents and cannot be deleted; a soft-deleted party
 * does not block a soft delete (the foreign key still blocks a hard delete). The same holds for a
 * counterparty that is the identity of a company. The CRM cannot see parties or companies, so the ERP
 * enforces the rule when the counterparty is deleted.
 */
final class GuardCounterpartyDeletion
{
    public function handle(Counterparty $counterparty): void
    {
        $has_party = Party::query()
            ->withoutGlobalScope(BelongsToCompanyScope::class)
            ->where('counterparty_id', $counterparty->getKey())
            ->exists();

        if ($has_party) {
            throw ValidationException::withMessages([
                'counterparty' => ['A counterparty with a party cannot be deleted.'],
            ]);
        }

        if (Company::query()->where('counterparty_id', $counterparty->getKey())->exists()) {
            throw ValidationException::withMessages([
                'counterparty' => ['A counterparty that is the identity of a company cannot be deleted.'],
            ]);
        }
    }
}
