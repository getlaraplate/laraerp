<?php

declare(strict_types=1);

namespace Laraplate\ERP\Filament\Resources\Tasks\Pages;

use Filament\Resources\Pages\CreateRecord;
use Laraplate\Core\Filament\Utils\HasCloseOrCancelFormAction;
use Laraplate\ERP\Filament\Resources\Tasks\TaskResource;
use Override;

final class CreateTask extends CreateRecord
{
    use HasCloseOrCancelFormAction;

    #[Override]
    protected static string $resource = TaskResource::class;
}
