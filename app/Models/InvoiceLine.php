<?php

declare(strict_types=1);

namespace Laraplate\ERP\Models;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Laraplate\Core\Contracts\IsPartOfParent;
use Laraplate\Core\Overrides\Model;
use Laraplate\ERP\Casts\MatchStatus;
use Laraplate\ERP\Database\Factories\InvoiceLineFactory;
use Laraplate\ERP\Enums\ERPTables;
use Laraplate\ERP\Models\Pivot\InvoiceLineHasDeliveryNoteLine;
use Override;

/**
 * Invoice line with optional live FK and immutable fiscal snapshot at posting.
 *
 * @property int $id
 * @property int $invoice_id
 * @property int $line_no
 * @property string|null $description
 * @property numeric-string $quantity
 * @property numeric-string $qty_returned
 * @property numeric-string $unit_price
 * @property int|null $tax_code_id
 * @property int|null $sales_order_line_id
 * @property string|null $tax_code Snapshot: TaxCode.code at posting
 * @property numeric-string|null $tax_rate Snapshot: percentage frozen at posting
 * @property string|null $tax_label Snapshot: human label at posting
 * @property int|null $purchase_order_line_id
 * @property int|null $goods_receipt_line_id
 * @property MatchStatus|null $match_status Three-way match result
 * @property \Carbon\CarbonImmutable $created_at
 * @property \Carbon\CarbonImmutable $updated_at
 * @property \Carbon\CarbonImmutable|null $deleted_at
 * @property bool|null $is_deleted Whether the entity is deleted
 * @property array<array-key, mixed>|null $match_discrepancy Details of price/qty discrepancies
 */
final class InvoiceLine extends Model implements IsPartOfParent
{
    /**
     * @var string
     */
    #[Override]
    protected $table = ERPTables::InvoiceLines->value;

    /**
     * The attributes that are mass assignable.
     */
    #[Override]
    protected $fillable = [
        'invoice_id',
        'line_no',
        'description',
        'quantity',
        'qty_returned',
        'unit_price',
        'tax_code_id',
        'sales_order_line_id',
        'tax_code',
        'tax_rate',
        'tax_label',
        'purchase_order_line_id',
        'goods_receipt_line_id',
        'match_status',
        'match_discrepancy',
    ];

    /**
     * The relation to the record this one only exists inside, whose visibility it inherits.
     */
    #[Override]
    public function parentRelation(): string
    {
        return 'invoice';
    }

    /**
     * @return BelongsTo<Invoice, $this>
     */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    /**
     * Optional link to the {@see TaxCode} row used when the line was built (snapshot columns remain authoritative).
     *
     * @return BelongsTo<TaxCode, $this>
     */
    public function applied_tax_code(): BelongsTo
    {
        return $this->belongsTo(TaxCode::class, 'tax_code_id');
    }

    /**
     * @return BelongsTo<SalesOrderLine, $this>
     */
    public function sales_order_line(): BelongsTo
    {
        return $this->belongsTo(SalesOrderLine::class);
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
     * @return BelongsToMany<DeliveryNoteLine, $this>
     */
    public function delivery_note_lines(): BelongsToMany
    {
        return $this->belongsToMany(
            DeliveryNoteLine::class,
            ERPTables::InvoiceLineDeliveryNoteLine->value,
        )->using(InvoiceLineHasDeliveryNoteLine::class)->withPivot('quantity')->withTimestamps();
    }

    /**
     * @return array<string, mixed>
     */
    #[Override]
    public function getRules(): array
    {
        $rules = parent::getRules();
        $rules['create'] = array_merge($rules['create'], [
            'invoice_id' => ['required', 'integer', 'exists:' . ERPTables::Invoices->value . ',id'],
            'line_no' => ['required', 'integer', 'min:1', 'max:65535'],
            'description' => ['nullable', 'string'],
            'quantity' => ['required', 'numeric', 'min:0.0001'],
            'qty_returned' => ['sometimes', 'numeric', 'min:0'],
            'unit_price' => ['required', 'numeric'],
            'tax_code_id' => ['nullable', 'integer', 'exists:' . ERPTables::TaxCodes->value . ',id'],
            'sales_order_line_id' => ['nullable', 'integer', 'exists:' . ERPTables::SalesOrderLines->value . ',id'],
            'tax_code' => ['nullable', 'string', 'max:64'],
            'tax_rate' => ['nullable', 'numeric'],
            'tax_label' => ['nullable', 'string', 'max:255'],
        ]);
        $rules['update'] = array_merge($rules['update'], [
            'line_no' => ['sometimes', 'integer', 'min:1', 'max:65535'],
            'description' => ['nullable', 'string'],
            'quantity' => ['sometimes', 'numeric', 'min:0.0001'],
            'qty_returned' => ['sometimes', 'numeric', 'min:0'],
            'unit_price' => ['sometimes', 'numeric'],
            'tax_code_id' => ['nullable', 'integer', 'exists:' . ERPTables::TaxCodes->value . ',id'],
            'sales_order_line_id' => ['nullable', 'integer', 'exists:' . ERPTables::SalesOrderLines->value . ',id'],
            'tax_code' => ['nullable', 'string', 'max:64'],
            'tax_rate' => ['nullable', 'numeric'],
            'tax_label' => ['nullable', 'string', 'max:255'],
        ]);

        return $rules;
    }

    /**
     * @return Factory<self>
     */
    #[Override]
    protected static function newFactory(): Factory
    {
        return InvoiceLineFactory::new();
    }

    protected function casts(): array
    {
        return [
            'line_no' => 'integer',
            'quantity' => 'decimal:4',
            'qty_returned' => 'decimal:4',
            'unit_price' => 'decimal:4',
            'tax_rate' => 'decimal:4',
            'match_status' => MatchStatus::class,
            'match_discrepancy' => 'array',
        ];
    }

    protected function shouldVersioning(): bool
    {
        return false;
    }
}
