<?php

declare(strict_types=1);

namespace Laraplate\ERP\Filament\Resources\DeliveryNotes\Pages;

use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Laraplate\Core\Filament\Utils\HasCloseOrCancelFormAction;
use Laraplate\ERP\Filament\Resources\DeliveryNotes\DeliveryNoteResource;
use Laraplate\ERP\Filament\Support\LineAttributes;
use Laraplate\ERP\Models\DeliveryNote;
use Laraplate\ERP\Services\Inventory\DeliveryNoteInventoryService;
use Override;

final class CreateDeliveryNote extends CreateRecord
{
    use HasCloseOrCancelFormAction;

    #[Override]
    protected static string $resource = DeliveryNoteResource::class;

    #[Override]
    protected function handleRecordCreation(array $data): Model
    {
        $line_items = is_array($data['line_items'] ?? null) ? $data['line_items'] : [];
        unset($data['line_items']);

        /** @var DeliveryNote $record */
        $record = DeliveryNote::query()->create($data);

        foreach (array_values($line_items) as $line) {
            if (! is_array($line)) {
                continue;
            }

            $payload = LineAttributes::only($line, [
                'item_id',
                'warehouse_id',
                'quantity',
                'sales_order_line_id',
            ]);
            $payload['company_id'] = $record->company_id;
            $record->lines()->create($payload);
        }

        $record->refresh();

        if ($record->posted_at !== null && $record->inventory_posted_at === null) {
            resolve(DeliveryNoteInventoryService::class)->postInventory($record);
            $record->saveQuietly();
        }

        return $record;
    }
}
