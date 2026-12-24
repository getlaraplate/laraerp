<?php

declare(strict_types=1);

namespace Laraplate\ERP\Filament\Resources\Projects\Pages;

use Filament\Resources\Pages\EditRecord;
use Laraplate\Core\Filament\Utils\HasCloseOrCancelFormAction;
use Laraplate\Core\Filament\Utils\HasRecordLease;
use Laraplate\ERP\Filament\Resources\Projects\ProjectResource;
use Override;

final class EditProject extends EditRecord
{
    use HasCloseOrCancelFormAction;
    use HasRecordLease;

    #[Override]
    protected static string $resource = ProjectResource::class;
}
