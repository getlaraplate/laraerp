<?php

declare(strict_types=1);

namespace Laraplate\ERP\Filament\Resources\PurchaseOrders\Pages;

use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Laraplate\Core\Filament\Utils\HasCloseOrCancelFormAction;
use Laraplate\ERP\Casts\DocumentType;
use Laraplate\ERP\Filament\Resources\PurchaseOrders\PurchaseOrderResource;
use Laraplate\ERP\Models\Company;
use Laraplate\ERP\Models\PurchaseOrder;
use Laraplate\ERP\Services\Accounting\DocumentNumberAllocator;
use Laraplate\ERP\Support\ConnectionScopedModels;
use Laraplate\ERP\Support\ErpConnectionContext;
use Override;

final class CreatePurchaseOrder extends CreateRecord
{
    use HasCloseOrCancelFormAction;

    #[Override]
    protected static string $resource = PurchaseOrderResource::class;

    #[Override]
    protected function handleRecordCreation(array $data): Model
    {
        $line_items = is_array($data['line_items'] ?? null) ? $data['line_items'] : [];
        unset($data['line_items']);
        $company = app(ErpConnectionContext::class)
            ->model(Company::class)
            ->newQuery()
            ->whereKey((int) $data['company_id'])->firstOrFail();
        $models = ConnectionScopedModels::for($company);

        /** @var PurchaseOrder $record */
        $record = $models->query(PurchaseOrder::class)->make($data);

        if (blank($record->reference)) {
            $record->reference = resolve(DocumentNumberAllocator::class)
                ->next($company, DocumentType::PurchaseOrder, 0);
        }

        $record->save();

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

        return $record;
    }
}
