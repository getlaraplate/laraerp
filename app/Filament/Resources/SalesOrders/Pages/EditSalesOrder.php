<?php

declare(strict_types=1);

namespace Laraplate\ERP\Filament\Resources\SalesOrders\Pages;

use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Laraplate\Core\Filament\Utils\HasCloseOrCancelFormAction;
use Laraplate\Core\Filament\Utils\HasRecordLease;
use Laraplate\ERP\Filament\Resources\SalesOrders\Actions\SalesOrderAmendmentActions;
use Laraplate\ERP\Filament\Resources\SalesOrders\SalesOrderResource;
use Laraplate\ERP\Models\SalesOrder;
use Laraplate\ERP\Models\SalesOrderLine;
use Override;

final class EditSalesOrder extends EditRecord
{
    use HasCloseOrCancelFormAction;
    use HasRecordLease;

    #[Override]
    protected static string $resource = SalesOrderResource::class;

    /**
     * @return array<int, \Filament\Actions\Action>
     */
    #[Override]
    protected function getHeaderActions(): array
    {
        return [
            SalesOrderAmendmentActions::amend(),
        ];
    }

    #[Override]
    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var SalesOrder $sales_order */
        $sales_order = $this->record;
        $data['line_items'] = $sales_order->lines()
            ->orderBy('id')
            ->get()
            ->map(static fn (SalesOrderLine $line): array => [
                'name' => $line->name,
                'qty_ordered' => $line->qty_ordered,
                'qty_delivered' => $line->qty_delivered,
                'qty_invoiced' => $line->qty_invoiced,
                'unit_price' => $line->unit_price,
                'status' => $line->status->value,
            ])
            ->all();

        return $data;
    }

    #[Override]
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $line_items = is_array($data['line_items'] ?? null) ? $data['line_items'] : [];
        unset($data['line_items']);

        /** @var SalesOrder $record */
        $record->update($data);

        $record->lines()->delete();

        foreach (array_values($line_items) as $line) {
            $payload = Arr::only($line, [
                'name',
                'qty_ordered',
                'qty_delivered',
                'qty_invoiced',
                'unit_price',
                'status',
            ]);
            $record->lines()->create($payload);
        }

        return $record;
    }
}
