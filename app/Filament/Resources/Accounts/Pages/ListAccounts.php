<?php

declare(strict_types=1);

namespace Laraplate\ERP\Filament\Resources\Accounts\Pages;

use Filament\Resources\Pages\ListRecords;
use Laraplate\ERP\Filament\Resources\Accounts\AccountResource;
use Override;

final class ListAccounts extends ListRecords
{
    #[Override]
    protected static string $resource = AccountResource::class;
}
