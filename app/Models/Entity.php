<?php

declare(strict_types=1);

namespace Laraplate\ERP\Models;

use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Laraplate\Core\Models\Entity as CoreEntity;
use Laraplate\ERP\Casts\EntityType;
use Laraplate\ERP\Models\Pivot\Presettable;
use Override;

final class Entity extends CoreEntity
{
    /**
     * The activities that belong to the entity.
     *
     * @return HasManyThrough<Activity, Presettable, $this>
     */
    public function activities(): HasManyThrough
    {
        return $this->hasManyThrough(
            Activity::class,
            Presettable::class,
            'entity_id',      // foreign key on presettables pointing to entities
            'presettable_id', // foreign key on activities pointing to presettables
        );
    }

    // /**
    //  * The categories that belong to the entity.
    //  *
    //  * @return HasManyThrough<Category>
    //  */
    // public function categories(): HasManyThrough
    // {
    //     return $this->hasManyThrough(
    //         Category::class,
    //         Presettable::class,
    //         'entity_id',      // foreign key on presettables pointing to entities
    //         'presettable_id', // foreign key on categories pointing to presettables
    //     );
    // }

    #[Override]
    protected static function getEntityTypeEnumClass(): string
    {
        return EntityType::class;
    }
}
