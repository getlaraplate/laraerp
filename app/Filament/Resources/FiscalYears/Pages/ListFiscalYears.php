<?php

declare(strict_types=1);

namespace Laraplate\ERP\Filament\Resources\FiscalYears\Pages;

use Filament\Resources\Pages\ListRecords;
use Laraplate\ERP\Filament\Resources\FiscalYears\FiscalYearResource;
use Override;

final class ListFiscalYears extends ListRecords
{
    #[Override]
    protected static string $resource = FiscalYearResource::class;
}
