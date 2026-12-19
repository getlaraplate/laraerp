<?php

declare(strict_types=1);

namespace Laraplate\ERP\Filament\Resources\DocumentSequences\Pages;

use Filament\Resources\Pages\CreateRecord;
use Laraplate\Core\Filament\Utils\HasCloseOrCancelFormAction;
use Laraplate\ERP\Filament\Resources\DocumentSequences\DocumentSequenceResource;
use Override;

final class CreateDocumentSequence extends CreateRecord
{
    use HasCloseOrCancelFormAction;

    #[Override]
    protected static string $resource = DocumentSequenceResource::class;
}
