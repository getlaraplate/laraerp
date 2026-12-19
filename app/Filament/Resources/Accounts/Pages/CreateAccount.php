<?php

declare(strict_types=1);

namespace Laraplate\ERP\Filament\Resources\Accounts\Pages;

use Filament\Resources\Pages\CreateRecord;
use Laraplate\Core\Filament\Utils\HasCloseOrCancelFormAction;
use Laraplate\ERP\Filament\Resources\Accounts\AccountResource;
use Override;

final class CreateAccount extends CreateRecord
{
    use HasCloseOrCancelFormAction;

    #[Override]
    protected static string $resource = AccountResource::class;
}
