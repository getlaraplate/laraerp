<?php

declare(strict_types=1);

namespace Laraplate\ERP\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Laraplate\Core\Contracts\IsPartOfParent;
use Laraplate\Core\Overrides\Model;
use Laraplate\CRM\Enums\CRMTables;
use Laraplate\ERP\Concerns\BelongsToCompany;
use Laraplate\ERP\Concerns\ProxiesCounterpartyBankAccount;
use Laraplate\ERP\Enums\ERPTables;
use Override;

/**
 * The link between a party (one company) and a bank account of its counterparty: which account the company
 * uses by default and the direct debit mandate it holds. The account data is proxied from the counterparty.
 *
 * @property int $id
 * @property int $company_id
 * @property int $party_id
 * @property int $counterparty_bank_account_id
 * @property string|null $direct_debit_mandate_reference
 * @property \Carbon\CarbonImmutable|null $direct_debit_mandate_signed_on
 * @property string|null $direct_debit_mandate_scheme
 * @property bool $is_default
 * @property \Carbon\CarbonImmutable $created_at
 * @property \Carbon\CarbonImmutable $updated_at
 * @property \Carbon\CarbonImmutable|null $deleted_at
 * @property bool|null $is_deleted Whether the entity is deleted
 */
final class PartyBankAccount extends Model implements IsPartOfParent
{
    use BelongsToCompany;
    use ProxiesCounterpartyBankAccount;

    /**
     * @var string
     */
    #[Override]
    protected $table = ERPTables::PartyBankAccounts->value;

    #[Override]
    protected $fillable = [
        'company_id',
        'party_id',
        'direct_debit_mandate_reference',
        'direct_debit_mandate_signed_on',
        'direct_debit_mandate_scheme',
        'is_default',
    ];

    /**
     * The relation to the record this one only exists inside, whose visibility it inherits.
     */
    #[Override]
    public function parentRelation(): string
    {
        return 'party';
    }

    /**
     * @return BelongsTo<Party, $this>
     */
    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class);
    }

    /**
     * @return array<string, mixed>
     */
    #[Override]
    public function getRules(): array
    {
        $rules = parent::getRules();
        $rules['create'] = array_merge($rules['create'], [
            'company_id' => ['required', 'integer', 'exists:' . ERPTables::Companies->value . ',id'],
            'party_id' => ['required', 'integer', 'exists:' . ERPTables::Parties->value . ',id'],
            'counterparty_bank_account_id' => ['required', 'integer', 'exists:' . CRMTables::CounterpartyBankAccounts->value . ',id'],
            'direct_debit_mandate_reference' => ['nullable', 'string', 'max:35'],
            'direct_debit_mandate_signed_on' => ['nullable', 'date'],
            'direct_debit_mandate_scheme' => ['nullable', 'string', 'max:16'],
            'is_default' => ['sometimes', 'boolean'],
        ]);
        $rules['update'] = array_merge($rules['update'], [
            'direct_debit_mandate_reference' => ['nullable', 'string', 'max:35'],
            'direct_debit_mandate_signed_on' => ['nullable', 'date'],
            'direct_debit_mandate_scheme' => ['nullable', 'string', 'max:16'],
            'is_default' => ['sometimes', 'boolean'],
        ]);

        return $rules;
    }

    protected function casts(): array
    {
        return [
            'direct_debit_mandate_signed_on' => 'date',
            'is_default' => 'boolean',
        ];
    }
}
