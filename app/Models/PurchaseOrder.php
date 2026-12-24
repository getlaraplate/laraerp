<?php

declare(strict_types=1);

namespace Laraplate\ERP\Models;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;
use Laraplate\Core\Overrides\Model;
use Laraplate\ERP\Casts\PurchaseOrderStatus;
use Laraplate\ERP\Concerns\BelongsToCompany;
use Laraplate\ERP\Database\Factories\PurchaseOrderFactory;
use Laraplate\ERP\Enums\ERPTables;
use Laraplate\ERP\Support\ConnectionScopedModels;
use Override;

/**
 * @property int $id
 * @property int $company_id
 * @property int $party_id
 * @property string|null $reference
 * @property string $currency
 * @property string $status
 * @property \Carbon\CarbonImmutable|null $ordered_at
 * @property \Carbon\CarbonImmutable $created_at
 * @property \Carbon\CarbonImmutable $updated_at
 * @property \Carbon\CarbonImmutable|null $deleted_at
 * @property bool|null $is_deleted Whether the entity is deleted
 * @property string|null $locked_at The date and time when the entity was locked
 * @property int|null $locked_user_id The user who locked the entity
 * @property string|null $locked_until The moment the lock expires; null means it never does
 * @property string|null $valid_from
 * @property string|null $valid_to
 */
final class PurchaseOrder extends Model
{
    use BelongsToCompany;

    /**
     * @var string
     */
    #[Override]
    protected $table = ERPTables::PurchaseOrders->value;

    /**
     * The attributes that are mass assignable.
     */
    #[Override]
    protected $fillable = [
        'company_id',
        'party_id',
        'reference',
        'currency',
        'status',
        'ordered_at',
    ];

    /**
     * @return BelongsTo<Party,$this>
     */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Party::class)->where('is_supplier', true);
    }

    /**
     * @return HasMany<PurchaseOrderLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(PurchaseOrderLine::class);
    }

    /**
     * @return array<string, mixed>
     */
    #[Override]
    public function getRules(): array
    {
        $rules = parent::getRules();
        $rules['create'] = array_merge($rules['create'], [
            'company_id' => ['required', 'integer', 'exists:' . ERPTables::Companies->value . ',id'],
            'party_id' => ['required', 'integer', 'exists:' . ERPTables::Parties->value . ',id'],
            'reference' => ['nullable', 'string', 'max:64'],
            'currency' => ['required', 'string', 'size:3'],
            'status' => ['required', PurchaseOrderStatus::validationRule()],
            'ordered_at' => ['nullable', 'date'],
        ]);
        $rules['update'] = array_merge($rules['update'], [
            'party_id' => ['sometimes', 'integer', 'exists:' . ERPTables::Parties->value . ',id'],
            'reference' => ['nullable', 'string', 'max:64'],
            'currency' => ['sometimes', 'string', 'size:3'],
            'status' => ['sometimes', PurchaseOrderStatus::validationRule()],
            'ordered_at' => ['nullable', 'date'],
        ]);

        return $rules;
    }

    protected static function booted(): void
    {
        self::saving(static function (PurchaseOrder $purchase_order): void {
            if ($purchase_order->getAttribute('party_id') === null) {
                return;
            }

            $party = ConnectionScopedModels::for($purchase_order)
                ->query(Party::class)
                ->whereKey($purchase_order->party_id)->first();

            if ($party === null) {
                return;
            }

            if (! $party->is_supplier) {
                throw ValidationException::withMessages([
                    'party_id' => ['The selected party must be a supplier.'],
                ]);
            }

            if ((int) $party->company_id !== (int) $purchase_order->company_id) {
                throw ValidationException::withMessages([
                    'party_id' => ['The party must belong to the same company as this purchase order.'],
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
        return PurchaseOrderFactory::new();
    }

    protected function casts(): array
    {
        return [
            'ordered_at' => 'datetime',
        ];
    }
}
