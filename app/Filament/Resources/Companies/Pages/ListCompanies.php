<?php

declare(strict_types=1);

namespace Laraplate\ERP\Filament\Resources\Companies\Pages;

use Filament\Resources\Pages\ListRecords;
use Laraplate\ERP\Filament\Resources\Companies\CompanyResource;
use Override;

final class ListCompanies extends ListRecords
{
    #[Override]
    protected static string $resource = CompanyResource::class;
}
