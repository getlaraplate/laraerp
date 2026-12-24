<?php

declare(strict_types=1);

namespace Laraplate\ERP\Filament\Resources\SalesOrders\Pages;

use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Laraplate\Core\Filament\Utils\HasCloseOrCancelFormAction;
use Laraplate\ERP\Casts\DocumentType;
use Laraplate\ERP\Filament\Resources\SalesOrders\SalesOrderResource;
use Laraplate\ERP\Models\Company;
use Laraplate\ERP\Models\SalesOrder;
use Laraplate\ERP\Services\Accounting\DocumentNumberAllocator;
use Laraplate\ERP\Support\ConnectionScopedModels;
use Laraplate\ERP\Support\ErpConnectionContext;
use Override;

final class CreateSalesOrder extends CreateRecord
{
    use HasCloseOrCancelFormAction;

    #[Override]
    protected static string $resource = SalesOrderResource::class;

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

        /** @var SalesOrder $record */
        $record = $models->query(SalesOrder::class)->make($data);

        if (blank($record->reference)) {
            $record->reference = resolve(DocumentNumberAllocator::class)
                ->next($company, DocumentType::SalesOrder, 0);
        }

        $record->save();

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
