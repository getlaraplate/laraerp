<?php

declare(strict_types=1);

namespace Laraplate\ERP\Services\Inventory;

use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Laraplate\ERP\Casts\PurchaseOrderStatus;
use Laraplate\ERP\Models\GoodsReceipt;
use Laraplate\ERP\Models\GoodsReceiptLine;
use Laraplate\ERP\Models\Item;
use Laraplate\ERP\Models\PurchaseOrder;
use Laraplate\ERP\Models\PurchaseOrderLine;
use Laraplate\ERP\Models\Warehouse;
use Laraplate\ERP\Support\ConnectionScopedModels;

/**
 * Posts inventory for a {@see GoodsReceipt} after `posted_at` is set: inbound
 * {@see StockMovement} rows (sourced from {@see GoodsReceiptLine}) and optional
 * purchase order line receipt quantities when the receipt is linked to a PO.
 */
final readonly class GoodsReceiptInventoryService
{
    public function __construct(
        private StockMovementService $stock_movement_service,
    ) {}

    /**
     * Idempotent when {@see GoodsReceipt::$inventory_posted_at} is already set. The marker is
     * written through the locked row inside the transaction, so a concurrent post of the same
     * receipt sees it once the lock is released, and mirrored on the caller's instance afterwards.
     *
     * @throws ValidationException When header/lines are inconsistent with stock or PO.
     */
    public function postInventory(GoodsReceipt $receipt): void
    {
        $models = ConnectionScopedModels::for($receipt);

        $inventory_posted_at = $receipt->getConnection()->transaction(function () use ($models, $receipt): CarbonInterface {
            $locked = $models->query(GoodsReceipt::class)->whereKey($receipt->id)->lockForUpdate()->firstOrFail();

            if ($locked->inventory_posted_at !== null) {
                return $locked->inventory_posted_at;
            }

            if ($receipt->posted_at === null) {
                throw ValidationException::withMessages([
                    'posted_at' => ['posted_at must be set before inventory posting.'],
                ]);
            }

            $lines = $models->query(GoodsReceiptLine::class)
                ->where('goods_receipt_id', $receipt->id)
                ->orderBy('id')
                ->get();

            if ($lines->isEmpty()) {
                throw ValidationException::withMessages([
                    'lines' => ['Goods receipt must have at least one line before inventory posting.'],
                ]);
            }

            $this->validatePurchaseOrderLines($models, $locked, $lines);

            $stock_lines = $lines->sort(static fn (GoodsReceiptLine $a, GoodsReceiptLine $b): int => [$a->item_id, $a->warehouse_id, $a->id] <=> [$b->item_id, $b->warehouse_id, $b->id])->values();

            foreach ($stock_lines as $line) {
                $this->stock_movement_service->recordInbound(
                    $locked->company_id,
                    $line->item_id,
                    $line->warehouse_id,
                    $line->quantity,
                    $line->unit_cost ?? '0.0000',
                    $line,
                );
            }

            if ($locked->purchase_order_id !== null) {
                $quantities = [];

                foreach ($lines as $line) {
                    if ($line->purchase_order_line_id === null) {
                        continue;
                    }

                    $po_line_id = $line->purchase_order_line_id;
                    $quantities[$po_line_id] = $this->addQuantity($quantities[$po_line_id] ?? '0.0000', $line->quantity);
                }

                if ($quantities !== []) {
                    $purchase_order = $models->query(PurchaseOrder::class)
                        ->whereKey($locked->purchase_order_id)
                        ->lockForUpdate()
                        ->firstOrFail();

                    $this->registerPurchaseReceipts($purchase_order, $quantities);

                    $purchase_order = $purchase_order->fresh(['lines']);

                    if ($purchase_order !== null) {
                        $this->syncPurchaseOrderStatus($purchase_order);
                    }
                }
            }

            $locked->inventory_posted_at = now();

            $models->query(GoodsReceipt::class)
                ->whereKey($locked->id)
                ->update(['inventory_posted_at' => $locked->getAttributes()['inventory_posted_at']]);

            return $locked->inventory_posted_at;
        }, 3);

        $receipt->inventory_posted_at = $inventory_posted_at;
    }

    /**
     * @param  Collection<int, GoodsReceiptLine>  $lines
     */
    private function validatePurchaseOrderLines(ConnectionScopedModels $models, GoodsReceipt $header, Collection $lines): void
    {
        $company_id = $header->company_id;

        foreach ($lines as $line) {
            if ($company_id !== $line->company_id) {
                throw ValidationException::withMessages([
                    'company_id' => ['Goods receipt line company does not match goods receipt company.'],
                ]);
            }

            $item_matches_company = $models->query(Item::class)
                ->whereKey($line->item_id)
                ->where('company_id', $company_id)
                ->exists();

            if (! $item_matches_company) {
                throw ValidationException::withMessages([
                    'item_id' => ['Item does not belong to the same company as the goods receipt.'],
                ]);
            }

            $warehouse_matches_company = $models->query(Warehouse::class)
                ->whereKey($line->warehouse_id)
                ->where('company_id', $company_id)
                ->exists();

            if (! $warehouse_matches_company) {
                throw ValidationException::withMessages([
                    'warehouse_id' => ['Warehouse does not belong to the same company as the goods receipt.'],
                ]);
            }
        }

        if ($header->purchase_order_id === null) {
            return;
        }

        $purchase_order_id = $header->purchase_order_id;

        $po = $models->query(PurchaseOrder::class)->whereKey($purchase_order_id)->first();

        if ($po === null) {
            throw ValidationException::withMessages([
                'purchase_order_id' => ['Purchase order not found.'],
            ]);
        }

        if ($po->company_id !== $header->company_id) {
            throw ValidationException::withMessages([
                'purchase_order_id' => ['Purchase order does not belong to the same company as the goods receipt.'],
            ]);
        }

        foreach ($lines as $line) {
            if ($line->purchase_order_line_id === null) {
                continue;
            }

            $po_line = $models->query(PurchaseOrderLine::class)->whereKey($line->purchase_order_line_id)->first();

            if ($po_line === null) {
                throw ValidationException::withMessages([
                    'purchase_order_line_id' => ['Referenced purchase order line does not exist.'],
                ]);
            }

            if ($purchase_order_id !== $po_line->purchase_order_id) {
                throw ValidationException::withMessages([
                    'purchase_order_line_id' => ['Purchase order line does not belong to the goods receipt purchase order.'],
                ]);
            }

            $remaining = (float) $po_line->qty_ordered - (float) $po_line->qty_received;

            if ($remaining < (float) $line->quantity) {
                throw ValidationException::withMessages([
                    'quantity' => ['Receipt quantity exceeds remaining quantity to receive on the purchase order line.'],
                ]);
            }
        }
    }

    /**
     * @param  array<int, numeric-string|float|int>  $line_quantities
     */
    private function registerPurchaseReceipts(PurchaseOrder $purchase_order, array $line_quantities): void
    {
        foreach ($line_quantities as $line_id => $qty) {
            if ((float) $qty <= 0) {
                continue;
            }

            $po_line = $purchase_order->lines()
                ->whereKey($line_id)
                ->lockForUpdate()
                ->first();

            if ($po_line === null) {
                continue;
            }

            $po_line->qty_received = $this->formatQuantity(
                min((float) $po_line->qty_ordered, (float) $po_line->qty_received + (float) $qty),
            );
            $po_line->save();
        }
    }

    private function syncPurchaseOrderStatus(PurchaseOrder $purchase_order): void
    {
        $lines = $purchase_order->lines;

        if ($lines->isEmpty()) {
            return;
        }

        $all_received = $lines->every(
            static fn (PurchaseOrderLine $line): bool => $line->qty_received >= $line->qty_ordered,
        );

        if ($all_received) {
            $purchase_order->status = PurchaseOrderStatus::Received->value;
            $purchase_order->saveQuietly();

            return;
        }

        $has_progress = $lines->contains(
            static fn (PurchaseOrderLine $line): bool => $line->qty_received > 0,
        );

        if ($has_progress) {
            $purchase_order->status = PurchaseOrderStatus::Partial->value;
            $purchase_order->saveQuietly();
        }
    }

    /**
     * @return numeric-string
     */
    private function addQuantity(string $left, string $right): string
    {
        return $this->formatQuantity((float) $left + (float) $right);
    }

    /**
     * @return numeric-string
     */
    private function formatQuantity(float $quantity): string
    {
        return number_format($quantity, 4, '.', '');
    }
}
