<?php

declare(strict_types=1);

namespace Laraplate\ERP\Models\Pivot;

use Laraplate\Core\Models\Pivot\Presettable as CorePresettable;
use Laraplate\ERP\Models\Entity;
use Laraplate\ERP\Models\Preset;
use Override;

final class Presettable extends CorePresettable
{
    #[Override]
    protected function presetModelClass(): string
    {
        return Preset::class;
    }

    #[Override]
    protected function entityModelClass(): string
    {
        return Entity::class;
    }
}
