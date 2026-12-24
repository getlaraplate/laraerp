<?php

declare(strict_types=1);

namespace Laraplate\ERP\Filament\Resources\PurchaseOrders\Pages;

use Filament\Actions\DeleteAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Laraplate\Core\Filament\Utils\HasCloseOrCancelFormAction;
use Laraplate\ERP\Filament\Resources\PurchaseOrders\PurchaseOrderResource;
use Laraplate\ERP\Models\PurchaseOrder;
use Laraplate\ERP\Models\PurchaseOrderLine;
use Override;

final class EditPurchaseOrder extends EditRecord
{
    use HasCloseOrCancelFormAction;

    #[Override]
    protected static string $resource = PurchaseOrderResource::class;

    #[Override]
    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make(),
            ForceDeleteAction::make(),
            RestoreAction::make(),
        ];
    }

    #[Override]
    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var PurchaseOrder $purchase_order */
        $purchase_order = $this->record;
        $data['line_items'] = $purchase_order->lines()
            ->orderBy('id')
            ->get()
            ->map(static fn (PurchaseOrderLine $line): array => [
                'item_id' => $line->item_id,
                'name' => $line->name,
                'qty_ordered' => $line->qty_ordered,
                'qty_received' => $line->qty_received,
                'unit_price' => $line->unit_price,
            ])
            ->all();

        return $data;
    }

    #[Override]
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $line_items = is_array($data['line_items'] ?? null) ? $data['line_items'] : [];
        unset($data['line_items']);

        /** @var PurchaseOrder $record */
        $record->lines()->delete();

        foreach (array_values($line_items) as $line) {
            $payload = Arr::only($line, [
                'item_id',
                'name',
                'qty_ordered',
                'qty_received',
                'unit_price',
            ]);
            $record->lines()->create($payload);
        }

        $record->update($data);

        return $record;
    }
}
