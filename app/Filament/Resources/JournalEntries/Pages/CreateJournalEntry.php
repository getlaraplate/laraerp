<?php

declare(strict_types=1);

namespace Laraplate\ERP\Filament\Resources\JournalEntries\Pages;

use Filament\Resources\Pages\CreateRecord;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;
use Laraplate\Core\Filament\Utils\HasCloseOrCancelFormAction;
use Laraplate\ERP\Filament\Resources\JournalEntries\JournalEntryResource;
use Laraplate\ERP\Filament\Resources\JournalEntries\Schemas\JournalEntryCreateForm;
use Laraplate\ERP\Filament\Support\LineAttributes;
use Laraplate\ERP\Models\JournalEntry;
use Override;

final class CreateJournalEntry extends CreateRecord
{
    use HasCloseOrCancelFormAction;

    #[Override]
    protected static string $resource = JournalEntryResource::class;

    public function form(Schema $schema): Schema
    {
        return JournalEntryCreateForm::configure($schema);
    }

    #[Override]
    protected function handleRecordCreation(array $data): Model
    {
        $line_items = is_array($data['line_items'] ?? null) ? $data['line_items'] : [];
        unset($data['line_items']);

        /** @var JournalEntry $record */
        $record = JournalEntry::query()->create($data);

        foreach (array_values($line_items) as $index => $line) {
            if (! is_array($line)) {
                continue;
            }

            $record->lines()->create([
                ...LineAttributes::only($line, [
                    'account_id',
                    'tax_code_id',
                    'amount_doc',
                    'currency_doc',
                    'amount_local',
                    'currency_local',
                    'fx_rate',
                    'tax_code',
                    'tax_rate',
                    'tax_label',
                    'description',
                ]),
                'line_no' => $index + 1,
            ]);
        }

        return $record;
    }
}
