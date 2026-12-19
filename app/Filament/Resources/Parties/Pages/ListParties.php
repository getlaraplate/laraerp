<?php

declare(strict_types=1);

namespace Laraplate\ERP\Filament\Resources\Parties\Pages;

use Filament\Resources\Pages\ListRecords;
use Laraplate\ERP\Filament\Resources\Parties\PartyResource;
use Override;

final class ListParties extends ListRecords
{
    #[Override]
    protected static string $resource = PartyResource::class;
}
