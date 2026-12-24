<?php

declare(strict_types=1);

namespace Laraplate\ERP\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Laraplate\Core\Overrides\Model;
use Laraplate\ERP\Concerns\BelongsToCompany;
use Laraplate\ERP\Enums\ERPTables;
use Override;

/**
 * @property int $id
 * @property int $company_id
 * @property string $code
 * @property string $name
 * @property bool $is_active
 * @property \Carbon\CarbonImmutable $created_at
 * @property \Carbon\CarbonImmutable $updated_at
 * @property \Carbon\CarbonImmutable|null $deleted_at
 * @property bool|null $is_deleted Whether the entity is deleted
 */
final class AnalyticDimension extends Model
{
    use BelongsToCompany;

    #[Override]
    protected $table = ERPTables::AnalyticDimensions->value;

    #[Override]
    protected $fillable = ['company_id', 'code', 'name', 'is_active'];

    public function values(): HasMany
    {
        return $this->hasMany(AnalyticDimensionValue::class);
    }

    protected static function booted(): void
    {
        self::saving(static function (AnalyticDimension $dimension): void {
            $dimension->code = mb_strtoupper(mb_trim((string) $dimension->code));
        });
    }

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }
}
