<?php

declare(strict_types=1);

namespace Laraplate\ERP\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Laraplate\Core\Contracts\IActivatableModel;
use Laraplate\Core\Enums\VersionStrategy;
use Laraplate\Core\Models\Concerns\HasActivation;
use Laraplate\Core\Overrides\Model;
use Laraplate\ERP\Casts\TaxKind;
use Laraplate\ERP\Concerns\BelongsToCompany;
use Laraplate\ERP\Enums\ERPTables;
use Laraplate\ERP\Exceptions\TaxCodeImmutableAttributeException;
use Override;

/**
 * Immutable fiscal code row (VAT / withholding). Rate changes = new row + supersession link.
 *
 * @property int $id
 * @property int $company_id
 * @property string $code Immutable business key (e.g. IT_VAT_22); supersession uses a new code
 * @property TaxKind $kind
 * @property string $country ISO 3166-1 alpha-2 for jurisdiction
 * @property numeric-string $rate Percentage rate (e.g. 22.0000 for 22% VAT)
 * @property string $label Frozen display label at seed/create time
 * @property bool $is_active
 * @property \Carbon\CarbonImmutable $effective_from First calendar day this row may apply
 * @property int|null $replaced_by_tax_code_id
 * @property \Carbon\CarbonImmutable $created_at
 * @property \Carbon\CarbonImmutable $updated_at
 * @property \Carbon\CarbonImmutable|null $deleted_at
 * @property bool|null $is_deleted Whether the entity is deleted
 * @property array<array-key, mixed>|null $meta Extensions e.g. SDI regime codes
 */
final class TaxCode extends Model implements IActivatableModel
{
    use BelongsToCompany, HasActivation;

    /**
     * @var string
     */
    #[Override]
    protected $table = ERPTables::TaxCodes->value;

    protected VersionStrategy $versionStrategy = VersionStrategy::DIFF;

    #[Override]
    protected $fillable = [
        'company_id',
        'code',
        'kind',
        'country',
        'rate',
        'label',
        'is_active',
        'effective_from',
        'replaced_by_tax_code_id',
        'meta',
    ];

    /**
     * @return BelongsTo<TaxCode, $this>
     */
    public function replaced_by(): BelongsTo
    {
        return $this->belongsTo(self::class, 'replaced_by_tax_code_id');
    }

    /**
     * @return HasMany<TaxCode, $this>
     */
    public function supersedes(): HasMany
    {
        return $this->hasMany(self::class, 'replaced_by_tax_code_id');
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
            'code' => ['required', 'string', 'max:64'],
            'kind' => ['required', 'string', TaxKind::validationRule()],
            'country' => ['required', 'string', 'size:2'],
            'rate' => ['required', 'numeric', 'min:0', 'max:100'],
            'label' => ['required', 'string', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
            'effective_from' => ['required', 'date'],
            'replaced_by_tax_code_id' => ['nullable', 'integer', 'exists:' . ERPTables::TaxCodes->value . ',id'],
            'meta' => ['nullable', 'array'],
        ]);
        $rules['update'] = array_merge($rules['update'], [
            'is_active' => ['sometimes', 'boolean'],
            'replaced_by_tax_code_id' => ['nullable', 'integer', 'exists:' . ERPTables::TaxCodes->value . ',id'],
            'meta' => ['nullable', 'array'],
        ]);

        return $rules;
    }

    protected static function booted(): void
    {
        self::updating(function (TaxCode $code): void {
            foreach (['code', 'kind', 'country', 'rate', 'label', 'effective_from', 'company_id', 'meta'] as $locked) {
                if ($code->isDirty($locked)) {
                    throw TaxCodeImmutableAttributeException::make($locked);
                }
            }
        });
    }

    protected function casts(): array
    {
        return [
            'kind' => TaxKind::class,
            'is_active' => 'boolean',
            'effective_from' => 'immutable_date',
            'rate' => 'decimal:4',
            'meta' => 'array',
        ];
    }
}
