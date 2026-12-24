<?php

declare(strict_types=1);

namespace Laraplate\ERP\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Laraplate\Core\Contracts\IsPartOfParent;
use Laraplate\Core\Overrides\Model;
use Laraplate\ERP\Concerns\BelongsToCompany;
use Laraplate\ERP\Enums\ERPTables;
use Laraplate\ERP\Support\ConnectionScopedModels;
use Override;

/**
 * @property int $id
 * @property int $company_id
 * @property int $supplier_return_id
 * @property int|null $purchase_order_line_id
 * @property int|null $goods_receipt_line_id
 * @property int|null $delivery_note_line_id
 * @property int|null $invoice_line_id
 * @property int $item_id
 * @property int $warehouse_id
 * @property numeric-string $quantity
 * @property numeric-string|null $unit_price
 * @property \Carbon\CarbonImmutable $created_at
 * @property \Carbon\CarbonImmutable $updated_at
 * @property \Carbon\CarbonImmutable|null $deleted_at
 * @property bool|null $is_deleted Whether the entity is deleted
 */
final class SupplierReturnLine extends Model implements IsPartOfParent
{
    use BelongsToCompany;

    /**
     * @var string
     */
    #[Override]
    protected $table = ERPTables::SupplierReturnLines->value;

    #[Override]
    protected $fillable = [
        'company_id',
        'supplier_return_id',
        'invoice_line_id',
        'purchase_order_line_id',
        'goods_receipt_line_id',
        'delivery_note_line_id',
        'item_id',
        'warehouse_id',
        'quantity',
        'unit_price',
    ];

    /**
     * The relation to the record this one only exists inside, whose visibility it inherits.
     */
    #[Override]
    public function parentRelation(): string
    {
        return 'supplier_return';
    }

    /**
     * @return BelongsTo<SupplierReturn, $this>
     */
    public function supplier_return(): BelongsTo
    {
        return $this->belongsTo(SupplierReturn::class);
    }

    /**
     * @return BelongsTo<InvoiceLine, $this>
     */
    public function invoice_line(): BelongsTo
    {
        return $this->belongsTo(InvoiceLine::class);
    }

    /**
     * @return BelongsTo<PurchaseOrderLine, $this>
     */
    public function purchase_order_line(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrderLine::class);
    }

    /**
     * @return BelongsTo<GoodsReceiptLine, $this>
     */
    public function goods_receipt_line(): BelongsTo
    {
        return $this->belongsTo(GoodsReceiptLine::class);
    }

    /**
     * @return BelongsTo<DeliveryNoteLine, $this>
     */
    public function delivery_note_line(): BelongsTo
    {
        return $this->belongsTo(DeliveryNoteLine::class);
    }

    /**
     * @return BelongsTo<Item, $this>
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    /**
     * @return BelongsTo<Warehouse, $this>
     */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    /**
     * @return array<string, mixed>
     */
    #[Override]
    public function getRules(): array
    {
        $rules = parent::getRules();
        $rules['create'] = array_merge($rules['create'], [
            'invoice_line_id' => ['nullable', 'integer', 'exists:' . ERPTables::InvoiceLines->value . ',id'],
            'quantity' => ['required', 'numeric', 'min:0.0001'],
            'unit_price' => ['nullable', 'numeric', 'min:0'],
        ]);
        $rules['update'] = array_merge($rules['update'], [
            'invoice_line_id' => ['nullable', 'integer', 'exists:' . ERPTables::InvoiceLines->value . ',id'],
            'quantity' => ['sometimes', 'numeric', 'min:0.0001'],
            'unit_price' => ['nullable', 'numeric', 'min:0'],
        ]);

        return $rules;
    }

    protected static function booted(): void
    {
        self::creating(static function (SupplierReturnLine $line): void {
            if ($line->getAttribute('company_id') !== null || $line->getAttribute('supplier_return_id') === null) {
                return;
            }

            $company_id = ConnectionScopedModels::for($line)
                ->query(SupplierReturn::class)
                ->whereKey($line->supplier_return_id)
                ->value('company_id');

            if (! is_int($company_id)) {
                return;
            }

            $line->company_id = $company_id;
        });
    }

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:4',
            'unit_price' => 'decimal:4',
        ];
    }
}
