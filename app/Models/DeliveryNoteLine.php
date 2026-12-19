<?php

declare(strict_types=1);

namespace Laraplate\ERP\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Laraplate\Core\Contracts\IsPartOfParent;
use Laraplate\Core\Overrides\Model;
use Laraplate\ERP\Concerns\BelongsToCompany;
use Laraplate\ERP\Enums\ERPTables;
use Laraplate\ERP\Models\Pivot\InvoiceLineHasDeliveryNoteLine;
use Laraplate\ERP\Support\ConnectionScopedModels;
use Override;

/**
 * Line on a {@see DeliveryNote} driving stock movement and optional SO evasion.
 *
 * @property int $id
 * @property int $company_id
 * @property int $delivery_note_id
 * @property int $item_id
 * @property int $warehouse_id
 * @property numeric-string $quantity
 * @property int|null $sales_order_line_id
 * @property \Carbon\CarbonImmutable $created_at
 * @property \Carbon\CarbonImmutable $updated_at
 * @property \Carbon\CarbonImmutable|null $deleted_at
 * @property bool|null $is_deleted Whether the entity is deleted
 */
final class DeliveryNoteLine extends Model implements IsPartOfParent
{
    use BelongsToCompany;

    /**
     * @var string
     */
    #[Override]
    protected $table = ERPTables::DeliveryNoteLines->value;

    /**
     * The attributes that are mass assignable.
     */
    #[Override]
    protected $fillable = [
        'company_id',
        'delivery_note_id',
        'item_id',
        'warehouse_id',
        'quantity',
        'sales_order_line_id',
    ];

    /**
     * The relation to the record this one only exists inside, whose visibility it inherits.
     */
    #[Override]
    public function parentRelation(): string
    {
        return 'delivery_note';
    }

    /**
     * @return BelongsTo<DeliveryNote, $this>
     */
    public function delivery_note(): BelongsTo
    {
        return $this->belongsTo(DeliveryNote::class);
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
     * @return BelongsTo<SalesOrderLine, $this>
     */
    public function sales_order_line(): BelongsTo
    {
        return $this->belongsTo(SalesOrderLine::class);
    }

    /**
     * @return BelongsToMany<InvoiceLine, $this>
     */
    public function invoice_lines(): BelongsToMany
    {
        return $this->belongsToMany(
            InvoiceLine::class,
            ERPTables::InvoiceLineDeliveryNoteLine->value,
        )->using(InvoiceLineHasDeliveryNoteLine::class)->withPivot('quantity')->withTimestamps();
    }

    /**
     * The invoice link this line was loaded through (`InvoiceLine::delivery_note_lines()`), null when the line
     * was loaded another way and carries no pivot.
     */
    public function invoiceLink(): ?InvoiceLineHasDeliveryNoteLine
    {
        $pivot = $this->relationLoaded('pivot') ? $this->getRelation('pivot') : null;

        return $pivot instanceof InvoiceLineHasDeliveryNoteLine ? $pivot : null;
    }

    /**
     * @return array<string, mixed>
     */
    #[Override]
    public function getRules(): array
    {
        $rules = parent::getRules();
        $rules['create'] = array_merge($rules['create'], [
            'quantity' => ['required', 'numeric', 'min:0.0001'],
        ]);
        $rules['update'] = array_merge($rules['update'], [
            'quantity' => ['sometimes', 'numeric', 'min:0.0001'],
        ]);

        return $rules;
    }

    protected static function booted(): void
    {
        self::saving(static function (DeliveryNoteLine $line): void {
            if ($line->sales_order_line_id === null) {
                return;
            }

            $line->setRelation('sales_order_line', self::salesOrderLineForLifecycle($line));
        });

        self::saved(static function (DeliveryNoteLine $line): void {
            if ($line->sales_order_line_id === null) {
                return;
            }

            $sales_order_line = $line->getRelation('sales_order_line');

            if ($sales_order_line instanceof SalesOrderLine && ! $sales_order_line->isLocked()) {
                $sales_order_line->lock();
            }
        });
    }

    protected function shouldVersioning(): bool
    {
        return false;
    }

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:4',
        ];
    }

    private static function salesOrderLineForLifecycle(self $line): ?SalesOrderLine
    {
        if ($line->relationLoaded('sales_order_line')) {
            $sales_order_line = $line->getRelation('sales_order_line');

            if (
                $sales_order_line instanceof SalesOrderLine
                && (string) $sales_order_line->getKey() === (string) $line->sales_order_line_id
            ) {
                ConnectionScopedModels::for($line, $sales_order_line)->model(SalesOrderLine::class);
                $sales_order_line->setConnection($line->getConnection()->getName());

                return $sales_order_line;
            }
        }

        return ConnectionScopedModels::for($line)
            ->query(SalesOrderLine::class)
            ->find($line->sales_order_line_id);
    }
}
