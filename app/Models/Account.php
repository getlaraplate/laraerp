<?php

declare(strict_types=1);

namespace Laraplate\ERP\Models;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Laraplate\Core\Contracts\IActivatableModel;
use Laraplate\Core\Enums\VersionStrategy;
use Laraplate\Core\Models\Concerns\HasActivation;
use Laraplate\Core\Overrides\Model;
use Laraplate\ERP\Casts\AccountKind;
use Laraplate\ERP\Concerns\BelongsToCompany;
use Laraplate\ERP\Database\Factories\AccountFactory;
use Laraplate\ERP\Enums\ERPTables;
use Override;

/**
 * General ledger account node (chart of accounts).
 *
 * @property int $id
 * @property int $company_id
 * @property string $code Immutable logical code unique per company (Italian PGC-style numerics)
 * @property string $name Display name
 * @property AccountKind $kind Balance-sheet / P&L classification
 * @property int|null $parent_id
 * @property bool $is_active
 * @property \Carbon\CarbonImmutable $created_at
 * @property \Carbon\CarbonImmutable $updated_at
 * @property \Carbon\CarbonImmutable|null $deleted_at
 * @property bool|null $is_deleted Whether the entity is deleted
 * @property array<array-key, mixed>|null $meta Extensions e.g. civilistico_code, oic_mapping
 */
final class Account extends Model implements IActivatableModel
{
    use BelongsToCompany, HasActivation;

    /**
     * Accounting models always version with DIFF; overrides any Setting row.
     */
    protected VersionStrategy $versionStrategy = VersionStrategy::DIFF;

    #[Override]
    protected $table = ERPTables::Accounts->value;

    /**
     * The attributes that are mass assignable.
     */
    #[Override]
    protected $fillable = [
        'company_id',
        'code',
        'name',
        'kind',
        'parent_id',
        'meta',
        'is_active',
    ];

    /**
     * @return BelongsTo<Account, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /**
     * @return HasMany<Account, $this>
     */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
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
            'code' => ['required', 'string', 'max:32'],
            'name' => ['required', 'string', 'max:255'],
            'kind' => ['required', 'string', AccountKind::validationRule()],
            'parent_id' => ['nullable', 'integer', 'exists:' . ERPTables::Accounts->value . ',id'],
            'meta' => ['nullable', 'array'],
            'is_active' => ['sometimes', 'boolean'],
        ]);
        $rules['update'] = array_merge($rules['update'], [
            'code' => ['sometimes', 'string', 'max:32'],
            'name' => ['sometimes', 'string', 'max:255'],
            'kind' => ['sometimes', 'string', AccountKind::validationRule()],
            'parent_id' => ['nullable', 'integer', 'exists:' . ERPTables::Accounts->value . ',id'],
            'meta' => ['nullable', 'array'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        return $rules;
    }

    /**
     * @return Factory<self>
     */
    protected static function newFactory(): Factory
    {
        return AccountFactory::new();
    }

    protected function casts(): array
    {
        return [
            'kind' => AccountKind::class,
            'meta' => 'array',
            'is_active' => 'boolean',
        ];
    }
}
