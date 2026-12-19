<?php

declare(strict_types=1);

namespace Laraplate\ERP\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Laraplate\Core\Contracts\IActivatableModel;
use Laraplate\Core\Models\Concerns\HasActivation;
use Laraplate\Core\Overrides\Model;
use Laraplate\ERP\Concerns\BelongsToCompany;
use Laraplate\ERP\Enums\ERPTables;
use Override;

/**
 * @property int $id
 * @property int $company_id
 * @property string $name
 * @property string|null $iban
 * @property string|null $account_no
 * @property string $currency
 * @property bool $is_active
 * @property \Carbon\CarbonImmutable $created_at
 * @property \Carbon\CarbonImmutable $updated_at
 * @property \Carbon\CarbonImmutable|null $deleted_at
 * @property bool|null $is_deleted Whether the entity is deleted
 */
final class BankAccount extends Model implements IActivatableModel
{
    use BelongsToCompany, HasActivation;

    /**
     * @var string
     */
    #[Override]
    protected $table = ERPTables::BankAccounts->value;

    #[Override]
    protected $fillable = [
        'company_id',
        'name',
        'iban',
        'account_no',
        'currency',
        'is_active',
    ];

    /**
     * @return HasMany<BankStatement, $this>
     */
    public function statements(): HasMany
    {
        return $this->hasMany(BankStatement::class);
    }

    /**
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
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
            'name' => ['required', 'string', 'max:255'],
            'iban' => ['nullable', 'string', 'max:34'],
            'account_no' => ['nullable', 'string', 'max:64'],
            'currency' => ['required', 'string', 'size:3'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
        $rules['update'] = array_merge($rules['update'], [
            'name' => ['sometimes', 'string', 'max:255'],
            'iban' => ['nullable', 'string', 'max:34'],
            'account_no' => ['nullable', 'string', 'max:64'],
            'currency' => ['sometimes', 'string', 'size:3'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        return $rules;
    }

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }
}
