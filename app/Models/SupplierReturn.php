<?php

declare(strict_types=1);

namespace Laraplate\ERP\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Laraplate\Core\Contracts\OverridesGenericCrudActions;
use Laraplate\Core\Overrides\Model;
use Laraplate\ERP\Casts\ReturnStatus;
use Laraplate\ERP\Concerns\BelongsToCompany;
use Laraplate\ERP\Enums\ERPTables;
use Override;

/**
 * @property int $id
 * @property int $company_id
 * @property int $party_id
 * @property int|null $purchase_order_id
 * @property int|null $debit_note_invoice_id
 * @property int|null $delivery_note_id
 * @property string|null $reference
 * @property ReturnStatus $status
 * @property \Carbon\CarbonImmutable|null $processed_at
 * @property string|null $notes
 * @property \Carbon\CarbonImmutable $created_at
 * @property \Carbon\CarbonImmutable $updated_at
 * @property \Carbon\CarbonImmutable|null $deleted_at
 * @property bool|null $is_deleted Whether the entity is deleted
 */
final class SupplierReturn extends Model implements OverridesGenericCrudActions
{
    use BelongsToCompany;

    /**
     * @var string
     */
    #[Override]
    protected $table = ERPTables::SupplierReturns->value;

    #[Override]
    protected $fillable = [
        'company_id',
        'party_id',
        'purchase_order_id',
        'debit_note_invoice_id',
        'delivery_note_id',
        'reference',
        'status',
        'processed_at',
        'notes',
    ];

    /**
     * Core's `approve` votes on a pending Modification; here it advances the
     * return from Draft to Approved. Because this model claims the verb, it must
     * never take HasApprovals: DomainActionRegistry refuses that combination at
     * boot rather than letting `approve` mean two things at once.
     *
     * @return list<string>
     */
    #[Override]
    public static function overriddenCrudActions(): array
    {
        return ['approve'];
    }

    /**
     * @return BelongsTo<Party, $this>
     */
    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class);
    }

    /**
     * @return BelongsTo<PurchaseOrder, $this>
     */
    public function purchase_order(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    /**
     * @return BelongsTo<Invoice, $this>
     */
    public function debit_note_invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class, 'debit_note_invoice_id');
    }

    /**
     * @return BelongsTo<DeliveryNote, $this>
     */
    public function delivery_note(): BelongsTo
    {
        return $this->belongsTo(DeliveryNote::class);
    }

    /**
     * @return HasMany<SupplierReturnLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(SupplierReturnLine::class);
    }

    protected function casts(): array
    {
        return [
            'status' => ReturnStatus::class,
            'processed_at' => 'immutable_datetime',
        ];
    }
}
