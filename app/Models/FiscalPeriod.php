<?php

declare(strict_types=1);

namespace Laraplate\ERP\Models;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Laraplate\Core\Contracts\IVersionedModel;
use Laraplate\Core\Enums\VersionStrategy;
use Laraplate\Core\Models\Concerns\HasValidations;
use Laraplate\Core\Models\Concerns\HasVersions;
use Laraplate\ERP\Database\Factories\FiscalPeriodFactory;
use Laraplate\ERP\Enums\ERPTables;
use Override;

/**
 * Sub-year accounting bucket (typically a calendar month).
 *
 * Scoped through {@see FiscalYear} for multi-company isolation.
 *
 * @property int $id
 * @property int $fiscal_year_id
 * @property int $period_no 1-based sequence within the year (typically 1..12 for months)
 * @property \Carbon\CarbonImmutable $start_date First inclusive day of the period
 * @property \Carbon\CarbonImmutable $end_date Last inclusive day of the period
 * @property bool $is_closed
 * @property \Carbon\CarbonImmutable $created_at
 * @property \Carbon\CarbonImmutable $updated_at
 */
final class FiscalPeriod extends Model implements IVersionedModel
{
    /** @use HasFactory<\Illuminate\Database\Eloquent\Factories\Factory<static>> */
    use HasFactory;
    use HasValidations {
        HasValidations::getRules as private validationsHasRules;
    }
    use HasVersions;

    /**
     * Accounting models always version with DIFF; overrides any Setting row.
     */
    protected VersionStrategy $versionStrategy = VersionStrategy::DIFF;

    /**
     * @var string
     */
    #[Override]
    protected $table = ERPTables::FiscalPeriods->value;

    /**
     * The attributes that are mass assignable.
     */
    #[Override]
    protected $fillable = [
        'fiscal_year_id',
        'period_no',
        'start_date',
        'end_date',
        'is_closed',
    ];

    /**
     * @return BelongsTo<FiscalYear, $this>
     */
    public function fiscal_year(): BelongsTo
    {
        return $this->belongsTo(FiscalYear::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function getRules(): array
    {
        $rules = $this->validationsHasRules();
        $rules['create'] = array_merge($rules['create'], [
            'fiscal_year_id' => ['required', 'integer', 'exists:' . ERPTables::FiscalYears->value . ',id'],
            'period_no' => ['required', 'integer', 'min:1', 'max:366'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'is_closed' => ['sometimes', 'boolean'],
        ]);
        $rules['update'] = array_merge($rules['update'], [
            'period_no' => ['sometimes', 'integer', 'min:1', 'max:366'],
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
        return FiscalPeriodFactory::new();
    }

    protected function casts(): array
    {
        return [
            'period_no' => 'integer',
            'start_date' => 'immutable_date',
            'end_date' => 'immutable_date',
            'is_closed' => 'boolean',
        ];
    }
}
