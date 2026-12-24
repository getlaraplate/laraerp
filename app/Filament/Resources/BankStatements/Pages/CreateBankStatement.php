<?php

declare(strict_types=1);

namespace Laraplate\ERP\Filament\Resources\BankStatements\Pages;

use Filament\Resources\Pages\CreateRecord;
use Laraplate\Core\Filament\Utils\HasCloseOrCancelFormAction;
use Laraplate\ERP\Filament\Resources\BankStatements\BankStatementResource;
use Override;

final class CreateBankStatement extends CreateRecord
{
    use HasCloseOrCancelFormAction;

    #[Override]
    protected static string $resource = BankStatementResource::class;
}
