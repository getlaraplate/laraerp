<?php

declare(strict_types=1);

namespace Laraplate\ERP\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Laraplate\Core\Contracts\IsPartOfParent;
use Laraplate\Core\Overrides\Model;
use Laraplate\ERP\Concerns\BelongsToCompany;
use Laraplate\ERP\Enums\ERPTables;
use Laraplate\ERP\Models\Pivot\JournalEntryLineHasAnalyticDimensionValue;
use Override;

/**
 * @property int $id
 * @property int $company_id
 * @property int $analytic_dimension_id
 * @property string $code
 * @property string $name
 * @property bool $is_active
 * @property \Carbon\CarbonImmutable $created_at
 * @property \Carbon\CarbonImmutable $updated_at
 * @property \Carbon\CarbonImmutable|null $deleted_at
 * @property bool|null $is_deleted Whether the entity is deleted
 */
final class AnalyticDimensionValue extends Model implements IsPartOfParent
{
    use BelongsToCompany;

    #[Override]
    protected $table = ERPTables::AnalyticDimensionValues->value;

    #[Override]
    protected $fillable = ['company_id', 'analytic_dimension_id', 'code', 'name', 'is_active'];

    /**
     * The relation to the record this one only exists inside, whose visibility it inherits.
     */
    #[Override]
    public function parentRelation(): string
    {
        return 'dimension';
    }

    public function dimension(): BelongsTo
    {
        return $this->belongsTo(AnalyticDimension::class, 'analytic_dimension_id');
    }

    public function journal_entry_lines(): BelongsToMany
    {
        return $this->belongsToMany(JournalEntryLine::class, ERPTables::JournalEntryLineAnalyticDimensionValue->value)
            ->using(JournalEntryLineHasAnalyticDimensionValue::class)
            ->withPivot(['allocation_percent'])
            ->withTimestamps();
    }

    protected static function booted(): void
    {
        self::saving(static function (AnalyticDimensionValue $value): void {
            $value->code = mb_strtoupper(mb_trim((string) $value->code));
        });
    }

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
