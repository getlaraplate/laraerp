<?php

declare(strict_types=1);

namespace Laraplate\ERP\Models;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Laraplate\Core\Enums\VersionStrategy;
use Laraplate\Core\Overrides\Model;
use Laraplate\ERP\Concerns\BelongsToCompany;
use Laraplate\ERP\Database\Factories\FiscalYearFactory;
use Laraplate\ERP\Enums\ERPTables;
use Override;

/**
 * Fiscal year boundary for accounting closes and reporting.
 *
 * @property int $id
 * @property int $company_id
 * @property int $year Calendar or fiscal label year (e.g. 2026)
 * @property \Carbon\CarbonImmutable $start_date First inclusive day of the fiscal year
 * @property \Carbon\CarbonImmutable $end_date Last inclusive day of the fiscal year
 * @property bool $is_closed
 * @property \Carbon\CarbonImmutable $created_at
 * @property \Carbon\CarbonImmutable $updated_at
 * @property \Carbon\CarbonImmutable|null $deleted_at
 * @property bool|null $is_deleted Whether the entity is deleted
 */
final class FiscalYear extends Model
{
    use BelongsToCompany;

    /**
     * @var string
     */
    #[Override]
    protected $table = ERPTables::FiscalYears->value;

    /**
     * Accounting models always version with DIFF; overrides any Setting row.
     */
    protected VersionStrategy $versionStrategy = VersionStrategy::DIFF;

    /**
     * The attributes that are mass assignable.
     */
    #[Override]
    protected $fillable = [
        'company_id',
        'year',
        'start_date',
        'end_date',
        'is_closed',
    ];

    /**
     * @return HasMany<FiscalPeriod, $this>
     */
    public function fiscal_periods(): HasMany
    {
        return $this->hasMany(FiscalPeriod::class);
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
            'year' => ['required', 'integer', 'min:1900', 'max:2100'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'is_closed' => ['sometimes', 'boolean'],
        ]);
        $rules['update'] = array_merge($rules['update'], [
            'year' => ['sometimes', 'integer', 'min:1900', 'max:2100'],
            'start_date' => ['sometimes', 'date'],
            'end_date' => ['sometimes', 'date', 'after_or_equal:start_date'],
            'is_closed' => ['sometimes', 'boolean'],
        ]);

        return $rules;
    }

    /**
     * @return Factory<self>
     */
    protected static function newFactory(): Factory
    {
        return FiscalYearFactory::new();
    }

    protected function casts(): array
    {
        return [
            'year' => 'integer',
            'start_date' => 'immutable_date',
            'end_date' => 'immutable_date',
            'is_closed' => 'boolean',
        ];
    }
}
