<?php

declare(strict_types=1);

namespace Laraplate\ERP\Filament\Resources\Projects\Pages;

use Filament\Resources\Pages\ListRecords;
use Laraplate\ERP\Filament\Resources\Projects\ProjectResource;
use Override;

final class ListProjects extends ListRecords
{
    #[Override]
    protected static string $resource = ProjectResource::class;
}
