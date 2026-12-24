<?php

declare(strict_types=1);

namespace Laraplate\ERP\Filament\Resources\Parties\Pages;

use Filament\Resources\Pages\EditRecord;
use Laraplate\Core\Filament\Utils\HasCloseOrCancelFormAction;
use Laraplate\ERP\Filament\Resources\Parties\PartyResource;
use Override;

final class EditParty extends EditRecord
{
    use HasCloseOrCancelFormAction;

    #[Override]
    protected static string $resource = PartyResource::class;
}
