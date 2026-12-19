<?php

declare(strict_types=1);

namespace Laraplate\ERP\Filament\Resources\Sites\Pages;

use Filament\Resources\Pages\CreateRecord;
use Laraplate\Core\Filament\Utils\HasCloseOrCancelFormAction;
use Laraplate\ERP\Filament\Resources\Sites\SiteResource;
use Override;

final class CreateSite extends CreateRecord
{
    use HasCloseOrCancelFormAction;

    #[Override]
    protected static string $resource = SiteResource::class;
}
