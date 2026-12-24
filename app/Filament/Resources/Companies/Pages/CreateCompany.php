<?php

declare(strict_types=1);

namespace Laraplate\ERP\Filament\Resources\Companies\Pages;

use Filament\Resources\Pages\CreateRecord;
use Laraplate\Core\Filament\Utils\HasCloseOrCancelFormAction;
use Laraplate\ERP\Filament\Resources\Companies\CompanyResource;
use Override;

final class CreateCompany extends CreateRecord
{
    use HasCloseOrCancelFormAction;

    #[Override]
    protected static string $resource = CompanyResource::class;
}
