<?php

declare(strict_types=1);

namespace Laraplate\ERP\Filament\Resources\BankAccounts\Pages;

use Filament\Resources\Pages\CreateRecord;
use Laraplate\Core\Filament\Utils\HasCloseOrCancelFormAction;
use Laraplate\ERP\Filament\Resources\BankAccounts\BankAccountResource;
use Override;

final class CreateBankAccount extends CreateRecord
{
    use HasCloseOrCancelFormAction;

    #[Override]
    protected static string $resource = BankAccountResource::class;
}
