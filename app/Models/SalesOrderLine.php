<?php

declare(strict_types=1);

namespace Laraplate\ERP\Models;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;
use Laraplate\Core\Contracts\ILockableModel;
use Laraplate\Core\Contracts\IsPartOfParent;
use Laraplate\Core\Locking\Traits\HasLocks;
use Laraplate\Core\Overrides\Model;
use Laraplate\ERP\Casts\SalesOrderLineStatus;
use Laraplate\ERP\Database\Factories\SalesOrderLineFactory;
use Laraplate\ERP\Enums\ERPTables;
use Override;

/**
 * Line item on a {@see SalesOrder}.
 *
 * @property int $id
 * @property int $sales_order_id
 * @property int|null $quotation_item_id
 * @property int|null $item_id
 * @property string $name
 * @property numeric-string $qty_ordered
 * @property numeric-string $qty_delivered
 * @property numeric-string $qty_invoiced
 * @property numeric-string $qty_returned
 * @property numeric-string|null $unit_price
 * @property SalesOrderLineStatus $status
 * @property \Carbon\CarbonImmutable $created_at
 * @property \Carbon\CarbonImmutable $updated_at
 * @property \Carbon\CarbonImmutable|null $deleted_at
 * @property bool|null $is_deleted Whether the entity is deleted
 * @property \Carbon\CarbonImmutable|null $locked_at The date and time when the entity was locked
 * @property int|null $locked_user_id The user who locked the entity
 * @property \Carbon\CarbonImmutable|null $locked_until The moment the lock expires; null means it never does
 */
final class SalesOrderLine extends Model implements ILockableModel, IsPartOfParent
{
    use HasLocks;

    /**
     * Commercial fields that become immutable after the line enters a document chain.
     *
     * @var list<string>
     */
    private const array LOCKED_COMMERCIAL_FIELDS = [
        'sales_order_id',
        'quotation_item_id',
        'item_id',
        'name',
        'qty_ordered',
        'unit_price',
    ];

    /**
     * @var string
     */
    #[Override]
    protected $table = ERPTables::SalesOrderLines->value;

    /**
     * The attributes that are mass assignable.
     */
    #[Override]
    protected $fillable = [
        'sales_order_id',
        'quotation_item_id',
        'item_id',
        'name',
        'qty_ordered',
        'qty_delivered',
        'qty_invoiced',
        'qty_returned',
        'unit_price',
        'status',
    ];

    /**
     * Fulfilment is not an edit.
     *
     * A line in a document chain is frozen so that nobody can restate what was agreed. Delivering,
     * invoicing and returning against it are the very things the chain exists to record, and they
     * move quantities and the derived status. The database says the same in finer detail: the
     * trigger on this table names the commercial fields one by one and leaves the rest alone.
     *
     * Derived from the two lists already declared above so the three cannot drift apart.
     *
     * @return list<string>
     */
    public function attributesWritableWhileLocked(): array
    {
        return array_values(array_diff($this->getFillable(), self::LOCKED_COMMERCIAL_FIELDS));
    }

    /**
     * The relation to the record this one only exists inside, whose visibility it inherits.
     */
    #[Override]
    public function parentRelation(): string
    {
        return 'sales_order';
    }

    /**
     * @return BelongsTo<SalesOrder, $this>
     */
    public function sales_order(): BelongsTo
    {
        return $this->belongsTo(SalesOrder::class);
    }

    /**
     * @return BelongsTo<Item, $this>
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    /**
     * @return BelongsTo<QuotationItem, $this>
     */
    public function quotation_item(): BelongsTo
    {
        return $this->belongsTo(QuotationItem::class);
    }

    /**
     * @return array<string, mixed>
     */
    #[Override]
    public function getRules(): array
    {
        $rules = parent::getRules();
        $rules['create'] = array_merge($rules['create'], [
            'sales_order_id' => ['required', 'integer', 'exists:' . ERPTables::SalesOrders->value . ',id'],
            'quotation_item_id' => ['nullable', 'integer', 'exists:' . ERPTables::QuotationItems->value . ',id'],
            'item_id' => ['nullable', 'integer', 'exists:' . ERPTables::Items->value . ',id'],
            'name' => ['required', 'string', 'max:255'],
            'qty_ordered' => ['required', 'numeric', 'min:0.0001'],
            'qty_delivered' => ['sometimes', 'numeric', 'min:0'],
            'qty_invoiced' => ['sometimes', 'numeric', 'min:0'],
            'qty_returned' => ['sometimes', 'numeric', 'min:0'],
            'unit_price' => ['nullable', 'numeric', 'min:0'],
            'status' => ['required', 'string', SalesOrderLineStatus::validationRule()],
        ]);
        $rules['update'] = array_merge($rules['update'], [
            'sales_order_id' => ['sometimes', 'integer', 'exists:' . ERPTables::SalesOrders->value . ',id'],
            'quotation_item_id' => ['nullable', 'integer', 'exists:' . ERPTables::QuotationItems->value . ',id'],
            'item_id' => ['nullable', 'integer', 'exists:' . ERPTables::Items->value . ',id'],
            'name' => ['sometimes', 'string', 'max:255'],
            'qty_ordered' => ['sometimes', 'numeric', 'min:0.0001'],
            'qty_delivered' => ['sometimes', 'numeric', 'min:0'],
            'qty_invoiced' => ['sometimes', 'numeric', 'min:0'],
            'qty_returned' => ['sometimes', 'numeric', 'min:0'],
            'unit_price' => ['nullable', 'numeric', 'min:0'],
            'status' => ['sometimes', 'string', SalesOrderLineStatus::validationRule()],
        ]);

        return $rules;
    }

    protected static function booted(): void
    {
        self::saving(static function (SalesOrderLine $line): void {
            if ($line->exists && $line->getOriginal('locked_at') !== null) {
                $dirty_fields = array_keys($line->getDirty());
                $protected_fields = array_intersect($dirty_fields, self::LOCKED_COMMERCIAL_FIELDS);

                if ($protected_fields !== []) {
                    throw ValidationException::withMessages(array_fill_keys(
                        $protected_fields,
                        ['Commercial fields cannot be changed after the line enters a document chain.'],
                    ));
                }
            }

            $line_is_progressed = $line->qty_delivered > 0 || $line->qty_invoiced > 0;

            if (! $line->exists || ! $line_is_progressed) {
                return;
            }

            if (! $line->isDirty('qty_ordered')) {
                return;
            }

            throw ValidationException::withMessages([
                'qty_ordered' => ['qty_ordered cannot be changed after delivery or invoicing has started.'],
            ]);
        });

        self::deleting(static function (SalesOrderLine $line): void {
            if ($line->locked_at === null) {
                return;
            }

            throw ValidationException::withMessages([
                'locked_at' => ['A sales order line in a document chain cannot be deleted.'],
            ]);
        });
    }

    /**
     * @return Factory<self>
     */
    #[Override]
    protected static function newFactory(): Factory
    {
        return SalesOrderLineFactory::new();
    }

    protected function casts(): array
    {
        return [
            'status' => SalesOrderLineStatus::class,
            'qty_ordered' => 'decimal:4',
            'qty_delivered' => 'decimal:4',
            'qty_invoiced' => 'decimal:4',
            'qty_returned' => 'decimal:4',
            'unit_price' => 'decimal:4',
        ];
    }
}
