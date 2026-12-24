<?php

declare(strict_types=1);

namespace Laraplate\ERP\Filament\Resources\GoodsReceipts\Pages;

use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Laraplate\Core\Filament\Utils\HasCloseOrCancelFormAction;
use Laraplate\ERP\Filament\Resources\GoodsReceipts\GoodsReceiptResource;
use Laraplate\ERP\Filament\Support\LineAttributes;
use Laraplate\ERP\Models\GoodsReceipt;
use Laraplate\ERP\Services\Inventory\GoodsReceiptInventoryService;
use Override;

final class CreateGoodsReceipt extends CreateRecord
{
    use HasCloseOrCancelFormAction;

    #[Override]
    protected static string $resource = GoodsReceiptResource::class;

    #[Override]
    protected function handleRecordCreation(array $data): Model
    {
        $line_items = is_array($data['line_items'] ?? null) ? $data['line_items'] : [];
        unset($data['line_items']);

        /** @var GoodsReceipt $record */
        $record = GoodsReceipt::query()->create($data);

        foreach (array_values($line_items) as $line) {
            if (! is_array($line)) {
                continue;
            }

            $payload = LineAttributes::only($line, [
                'item_id',
                'warehouse_id',
                'quantity',
                'unit_cost',
                'purchase_order_line_id',
            ]);
            $payload['company_id'] = $record->company_id;
            $record->lines()->create($payload);
        }

        $record->refresh();

        if ($record->posted_at !== null && $record->inventory_posted_at === null) {
            resolve(GoodsReceiptInventoryService::class)->postInventory($record);
            $record->saveQuietly();
        }

        return $record;
    }
}
