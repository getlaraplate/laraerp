<?php

declare(strict_types=1);

namespace Laraplate\ERP\Models;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;
use Laraplate\Core\Contracts\IsPartOfParent;
use Laraplate\Core\Overrides\Model;
use Laraplate\ERP\Database\Factories\PurchaseOrderLineFactory;
use Laraplate\ERP\Enums\ERPTables;
use Laraplate\ERP\Support\ConnectionScopedModels;
use Override;

/**
 * Line on a {@see PurchaseOrder} tracking ordered vs received quantities.
 *
 * @property int $id
 * @property int $purchase_order_id
 * @property int|null $item_id
 * @property string $name
 * @property numeric-string $qty_ordered
 * @property numeric-string $qty_received
 * @property numeric-string $qty_returned
 * @property numeric-string|null $unit_price
 * @property \Carbon\CarbonImmutable $created_at
 * @property \Carbon\CarbonImmutable $updated_at
 * @property \Carbon\CarbonImmutable|null $deleted_at
 * @property bool|null $is_deleted Whether the entity is deleted
 */
final class PurchaseOrderLine extends Model implements IsPartOfParent
{
    /**
     * @var string
     */
    #[Override]
    protected $table = ERPTables::PurchaseOrderLines->value;

    /**
     * The attributes that are mass assignable.
     */
    #[Override]
    protected $fillable = [
        'purchase_order_id',
        'item_id',
        'name',
        'qty_ordered',
        'qty_received',
        'qty_returned',
        'unit_price',
    ];

    /**
     * The relation to the record this one only exists inside, whose visibility it inherits.
     */
    #[Override]
    public function parentRelation(): string
    {
        return 'purchase_order';
    }

    /**
     * @return BelongsTo<PurchaseOrder, $this>
     */
    public function purchase_order(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    /**
     * @return BelongsTo<Item, $this>
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    /**
     * @return array<string, mixed>
     */
    #[Override]
    public function getRules(): array
    {
        $rules = parent::getRules();
        $rules['create'] = array_merge($rules['create'], [
            'purchase_order_id' => ['required', 'integer', 'exists:' . ERPTables::PurchaseOrders->value . ',id'],
            'item_id' => ['nullable', 'integer', 'exists:' . ERPTables::Items->value . ',id'],
            'name' => ['required', 'string', 'max:255'],
            'qty_ordered' => ['required', 'numeric', 'min:0.0001'],
            'qty_received' => ['sometimes', 'numeric', 'min:0'],
            'qty_returned' => ['sometimes', 'numeric', 'min:0'],
            'unit_price' => ['nullable', 'numeric', 'min:0'],
        ]);
        $rules['update'] = array_merge($rules['update'], [
            'purchase_order_id' => ['sometimes', 'integer', 'exists:' . ERPTables::PurchaseOrders->value . ',id'],
            'item_id' => ['nullable', 'integer', 'exists:' . ERPTables::Items->value . ',id'],
            'name' => ['sometimes', 'string', 'max:255'],
            'qty_ordered' => ['sometimes', 'numeric', 'min:0.0001'],
            'qty_received' => ['sometimes', 'numeric', 'min:0'],
            'qty_returned' => ['sometimes', 'numeric', 'min:0'],
            'unit_price' => ['nullable', 'numeric', 'min:0'],
        ]);

        return $rules;
    }

    protected static function booted(): void
    {
        self::saving(static function (PurchaseOrderLine $line): void {
            $line_is_progressed = $line->qty_received > 0;

            if ($line->exists && $line_is_progressed && $line->isDirty('qty_ordered')) {
                throw ValidationException::withMessages([
                    'qty_ordered' => ['qty_ordered cannot be changed after goods have been received on this line.'],
                ]);
            }

            if ($line->item_id === null) {
                return;
            }

            $models = ConnectionScopedModels::for($line);
            $purchase_order = self::purchaseOrderForLifecycle($line, $models);

            if (! $purchase_order instanceof PurchaseOrder) {
                return;
            }

            $item = $models->query(Item::class)->whereKey($line->item_id)->first();

            if ($item === null) {
                throw ValidationException::withMessages([
                    'item_id' => ['The selected item is invalid.'],
                ]);
            }

            if ($item->company_id !== $purchase_order->company_id) {
                throw ValidationException::withMessages([
                    'item_id' => ['The item must belong to the same company as the purchase order.'],
                ]);
            }
        });
    }

    /**
     * @return Factory<self>
     */
    #[Override]
    protected static function newFactory(): Factory
    {
        return PurchaseOrderLineFactory::new();
    }

    protected function shouldVersioning(): bool
    {
        return false;
    }

    protected function casts(): array
    {
        return [
            'qty_ordered' => 'decimal:4',
            'qty_received' => 'decimal:4',
            'qty_returned' => 'decimal:4',
            'unit_price' => 'decimal:4',
        ];
    }

    private static function purchaseOrderForLifecycle(
        self $line,
        ConnectionScopedModels $models,
    ): ?PurchaseOrder {
        if ($line->relationLoaded('purchase_order')) {
            $purchase_order = $line->getRelation('purchase_order');

            if (
                $purchase_order instanceof PurchaseOrder
                && (string) $purchase_order->getKey() === (string) $line->purchase_order_id
            ) {
                ConnectionScopedModels::for($line, $purchase_order)->model(PurchaseOrder::class);
                $purchase_order->setConnection($line->getConnection()->getName());

                return $purchase_order;
            }
        }

        return $models->query(PurchaseOrder::class)
            ->whereKey($line->purchase_order_id)
            ->first();
    }
}
