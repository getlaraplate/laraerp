<?php

declare(strict_types=1);

namespace Laraplate\ERP\Filament\Resources\Items\Pages;

use Filament\Resources\Pages\CreateRecord;
use Laraplate\Core\Filament\Utils\HasCloseOrCancelFormAction;
use Laraplate\ERP\Filament\Resources\Items\ItemResource;
use Override;

class CreateItem extends CreateRecord
{
    use HasCloseOrCancelFormAction;

    #[Override]
    protected static string $resource = ItemResource::class;
}
