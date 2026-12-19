<?php

declare(strict_types=1);

namespace Laraplate\ERP\Models\Pivot;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Laraplate\Core\Overrides\Pivot;
use Laraplate\ERP\Enums\ERPTables;
use Laraplate\ERP\Models\AnalyticDimensionValue;
use Laraplate\ERP\Models\JournalEntryLine;
use Override;

/**
 * @property int $id
 * @property int $journal_entry_line_id
 * @property int $analytic_dimension_value_id
 * @property numeric-string $allocation_percent
 * @property \Carbon\CarbonImmutable $created_at
 * @property \Carbon\CarbonImmutable $updated_at
 * @property string|null $deleted_at
 * @property int|null $is_deleted Whether the entity is deleted
 */
final class JournalEntryLineHasAnalyticDimensionValue extends Pivot
{
    #[Override]
    public $incrementing = true;

    #[Override]
    public $timestamps = true;

    #[Override]
    protected $table = ERPTables::JournalEntryLineAnalyticDimensionValue->value;

    #[Override]
    protected $fillable = ['journal_entry_line_id', 'analytic_dimension_value_id', 'allocation_percent'];

    public function journal_entry_line(): BelongsTo
    {
        return $this->belongsTo(JournalEntryLine::class);
    }

    public function analytic_dimension_value(): BelongsTo
    {
        return $this->belongsTo(AnalyticDimensionValue::class);
    }

    protected function casts(): array
    {
        return ['allocation_percent' => 'decimal:4',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'datetime',
        ];
    }
}
