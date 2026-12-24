<?php

declare(strict_types=1);

namespace Laraplate\ERP\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Laraplate\Core\Contracts\IDynamicEntityTypable;
use Laraplate\Core\Models\Taxonomy;
use Laraplate\ERP\Casts\EntityType;
use Laraplate\ERP\Models\Pivot\Presettable;
use Override;

final class Activity extends Taxonomy
{
    #[Override]
    public static function getEntityModelClass(): string
    {
        return Entity::class;
    }

    #[Override]
    public static function getPresettableClass(): string
    {
        return Presettable::class;
    }

    /**
     * @return HasMany<TimeEntry, $this>
     */
    public function time_entries(): HasMany
    {
        return $this->hasMany(TimeEntry::class, 'taxonomy_id');
    }

    /**
     * @return HasMany<PriceListItem, $this>
     */
    public function price_list_items(): HasMany
    {
        return $this->hasMany(PriceListItem::class, 'taxonomy_id');
    }

    /**
     * @return HasMany<Task, $this>
     */
    public function tasks(): HasMany
    {
        return $this->hasMany(Task::class, 'taxonomy_id');
    }

    #[Override]
    protected static function getEntityType(): IDynamicEntityTypable
    {
        return EntityType::Activities;
    }
}
