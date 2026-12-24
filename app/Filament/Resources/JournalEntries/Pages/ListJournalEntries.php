<?php

declare(strict_types=1);

namespace Laraplate\ERP\Filament\Resources\JournalEntries\Pages;

use Filament\Resources\Pages\ListRecords;
use Laraplate\ERP\Filament\Resources\JournalEntries\JournalEntryResource;
use Override;

final class ListJournalEntries extends ListRecords
{
    #[Override]
    protected static string $resource = JournalEntryResource::class;
}
