<?php

declare(strict_types=1);

namespace Laraplate\ERP\Services\SalesOrders;

use Illuminate\Validation\ValidationException;
use Laraplate\ERP\Casts\DocumentType;
use Laraplate\ERP\Casts\SalesOrderLineStatus;
use Laraplate\ERP\Casts\SalesOrderStatus;
use Laraplate\ERP\Models\Company;
use Laraplate\ERP\Models\Item;
use Laraplate\ERP\Models\Party;
use Laraplate\ERP\Models\Project;
use Laraplate\ERP\Models\Quotation;
use Laraplate\ERP\Models\QuotationItem;
use Laraplate\ERP\Models\SalesOrder;
use Laraplate\ERP\Models\SalesOrderLine;
use Laraplate\ERP\Services\Accounting\DocumentNumberAllocator;
use Laraplate\ERP\Support\ConnectionScopedModels;
use Laraplate\ERP\Support\ConnectionScopedTransaction;

/**
 * Creates a new draft amendment order from an existing sales order.
 */
final readonly class SalesOrderAmendmentService
{
    public function __construct(
        private DocumentNumberAllocator $document_number_allocator,
    ) {}

    public function amend(SalesOrder $source_order): SalesOrder
    {
        return ConnectionScopedTransaction::run($source_order, function (ConnectionScopedModels $models) use ($source_order): SalesOrder {
            $sales_order_query = $models->query(SalesOrder::class);
            $company_query = $models->query(Company::class);
            $models->model(SalesOrderLine::class);
            $models->model(Party::class);
            $models->model(Quotation::class);
            $models->model(Project::class);
            $models->model(QuotationItem::class);
            $models->model(Item::class);
            $locked_source = $sales_order_query
                ->whereKey($source_order->id)
                ->with('lines')
                ->lockForUpdate()
                ->firstOrFail();

            if (! in_array($locked_source->status, [
                SalesOrderStatus::Confirmed,
                SalesOrderStatus::PartiallyEvased,
            ], true)) {
                throw ValidationException::withMessages([
                    'status' => ['Only confirmed or partially evased sales orders can be amended.'],
                ]);
            }

            if ($locked_source->lines->isEmpty()) {
                throw ValidationException::withMessages([
                    'lines' => ['Sales order must contain at least one line to create an amendment.'],
                ]);
            }

            $company = $company_query->withoutGlobalScopes()->whereKey($locked_source->company_id)->firstOrFail();
            $new_reference = $this->document_number_allocator->next($company, DocumentType::SalesOrder, 0);

            $amendment = $models->query(SalesOrder::class)->create([
                'company_id' => $locked_source->company_id,
                'party_id' => $locked_source->party_id,
                'quotation_id' => $locked_source->quotation_id,
                'project_id' => $locked_source->project_id,
                'amends_sales_order_id' => $locked_source->id,
                'reference' => $new_reference,
                'currency' => $locked_source->currency,
                'status' => SalesOrderStatus::Draft,
                'notes' => $locked_source->notes,
            ]);

            foreach ($locked_source->lines as $source_line) {
                $delivered_or_invoiced = max((float) $source_line->qty_delivered, (float) $source_line->qty_invoiced);
                $remaining_qty = max((float) $source_line->qty_ordered - $delivered_or_invoiced, 0.0);

                if ($remaining_qty <= 0.0) {
                    continue;
                }

                $amendment->lines()->create([
                    'quotation_item_id' => $source_line->quotation_item_id,
                    'item_id' => $source_line->item_id,
                    'name' => $source_line->name,
                    'qty_ordered' => number_format($remaining_qty, 4, '.', ''),
                    'qty_delivered' => '0.0000',
                    'qty_invoiced' => '0.0000',
                    'unit_price' => $source_line->unit_price,
                    'status' => SalesOrderLineStatus::Open,
                ]);
            }

            if (! $amendment->lines()->exists()) {
                throw ValidationException::withMessages([
                    'lines' => ['No remaining quantities are available to amend.'],
                ]);
            }

            $amendment = $amendment->fresh('lines');

            if ($amendment === null) {
                throw ValidationException::withMessages([
                    'sales_order' => ['Amendment sales order could not be reloaded after creation.'],
                ]);
            }

            return $amendment;
        });
    }
}
