<?php

declare(strict_types=1);

namespace Laraplate\ERP\Filament\Resources\Sites\Pages;

use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Laraplate\Core\Filament\Utils\HasCloseOrCancelFormAction;
use Laraplate\ERP\Filament\Resources\Sites\SiteResource;
use Override;

final class EditSite extends EditRecord
{
    use HasCloseOrCancelFormAction;

    #[Override]
    protected static string $resource = SiteResource::class;

    #[Override]
    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()];
    }
}
