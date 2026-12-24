<?php

declare(strict_types=1);

namespace Laraplate\ERP\Filament\Resources\DeliveryNotes\Pages;

use Filament\Actions\DeleteAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Laraplate\Core\Filament\Utils\HasCloseOrCancelFormAction;
use Laraplate\ERP\Filament\Resources\DeliveryNotes\Actions\DeliveryNotePostingActions;
use Laraplate\ERP\Filament\Resources\DeliveryNotes\DeliveryNoteResource;
use Laraplate\ERP\Filament\Support\LineAttributes;
use Laraplate\ERP\Models\DeliveryNote;
use Laraplate\ERP\Models\DeliveryNoteLine;
use Override;

final class EditDeliveryNote extends EditRecord
{
    use HasCloseOrCancelFormAction;

    #[Override]
    protected static string $resource = DeliveryNoteResource::class;

    #[Override]
    protected function getHeaderActions(): array
    {
        return [
            DeliveryNotePostingActions::post(),
            DeliveryNotePostingActions::unpost(),
            DeleteAction::make(),
            ForceDeleteAction::make(),
            RestoreAction::make(),
        ];
    }

    #[Override]
    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var DeliveryNote $delivery_note */
        $delivery_note = $this->record;
        $data['line_items'] = $delivery_note->lines()
            ->orderBy('id')
            ->get()
            ->map(static fn (DeliveryNoteLine $line): array => [
                'item_id' => $line->item_id,
                'warehouse_id' => $line->warehouse_id,
                'quantity' => $line->quantity,
                'sales_order_line_id' => $line->sales_order_line_id,
            ])
            ->all();

        return $data;
    }

    #[Override]
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var DeliveryNote $record */
        if ($record->inventory_posted_at !== null) {
            unset($data['line_items']);
            $record->update($data);

            return $record;
        }

        $line_items = is_array($data['line_items'] ?? null) ? $data['line_items'] : [];
        unset($data['line_items']);

        $record->lines()->delete();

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

        $record->update($data);

        return $record;
    }
}
