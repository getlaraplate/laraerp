<?php

declare(strict_types=1);

namespace Laraplate\ERP\Models;

use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Laraplate\Core\Enums\CoreTables;
use Laraplate\Core\Models\Preset as CorePreset;
use Laraplate\ERP\Casts\EntityType;
use Laraplate\ERP\Models\Pivot\Presettable;
use Override;

/**
 * Business preset model; behaviour lives in Core — this class exists for the Business namespace and Filament resources.
 */
final class Preset extends CorePreset
{
    /**
     * @return HasManyThrough<Activity, Presettable, $this>
     */
    public function activities(): HasManyThrough
    {
        return $this->hasManyThrough(
            self::getRelatedModelClass(),
            Presettable::class,
            'preset_id',      // foreign key on presettables pointing to presets
            'presettable_id', // foreign key on activities pointing to presettables
        );
    }

    /**
     * Migrate all activities to the latest presettable version.
     * This reassigns every activity's presettable_id to the current active version.
     */
    public function migrateActivitiesToLastVersion(): void
    {
        $this->migrateRelatedModelsToLastVersion();
    }

    /**
     * @return class-string<Activity>
     */
    protected static function getRelatedModelClass(): string
    {
        return Activity::class;
    }

    #[Override]
    protected function newBaseQueryBuilder(): Builder
    {
        return parent::newBaseQueryBuilder()->whereExists(function (Builder $query): void {
            $query->select(DB::raw('1'))
                ->from(CoreTables::Entities->value)
                ->whereColumn(CoreTables::Entities->value . '.id', CoreTables::Presets->value . '.entity_id')
                ->whereIn(CoreTables::Entities->value . '.type', EntityType::values());
        });
    }
}
