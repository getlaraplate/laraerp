<?php

declare(strict_types=1);

namespace Laraplate\ERP\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;
use Laraplate\Core\Overrides\Model;
use Laraplate\ERP\Casts\VatSettlementStatus;
use Laraplate\ERP\Concerns\BelongsToCompany;
use Laraplate\ERP\Enums\ERPTables;
use Override;

/**
 * Periodic VAT settlement (liquidazione IVA) for Italian compliance.
 *
 * @property int $id
 * @property int $company_id
 * @property int $fiscal_period_id
 * @property numeric-string $vat_sales
 * @property numeric-string $vat_purchases
 * @property numeric-string $previous_credit
 * @property numeric-string $settlement_amount
 * @property VatSettlementStatus $status
 * @property \Carbon\CarbonImmutable|null $confirmed_at
 * @property int|null $confirmed_by
 * @property \Carbon\CarbonImmutable $created_at
 * @property \Carbon\CarbonImmutable $updated_at
 * @property \Carbon\CarbonImmutable|null $deleted_at
 * @property bool|null $is_deleted Whether the entity is deleted
 */
final class VatSettlement extends Model
{
    use BelongsToCompany;

    /**
     * @var string
     */
    #[Override]
    protected $table = ERPTables::VatSettlements->value;

    /**
     * The attributes that are mass assignable.
     */
    #[Override]
    protected $fillable = [
        'company_id',
        'fiscal_period_id',
        'vat_sales',
        'vat_purchases',
        'previous_credit',
        'settlement_amount',
        'status',
        'confirmed_at',
        'confirmed_by',
    ];

    /**
     * @return BelongsTo<FiscalPeriod, $this>
     */
    public function fiscal_period(): BelongsTo
    {
        return $this->belongsTo(FiscalPeriod::class);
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
            'fiscal_period_id' => ['required', 'integer', 'exists:' . ERPTables::FiscalPeriods->value . ',id'],
            'vat_sales' => ['sometimes', 'numeric'],
            'vat_purchases' => ['sometimes', 'numeric'],
            'previous_credit' => ['sometimes', 'numeric'],
            'settlement_amount' => ['sometimes', 'numeric'],
            'status' => ['sometimes', 'string', VatSettlementStatus::validationRule()],
        ]);
        $rules['update'] = array_merge($rules['update'], [
            'fiscal_period_id' => ['sometimes', 'integer', 'exists:' . ERPTables::FiscalPeriods->value . ',id'],
            'vat_sales' => ['sometimes', 'numeric'],
            'vat_purchases' => ['sometimes', 'numeric'],
            'previous_credit' => ['sometimes', 'numeric'],
            'settlement_amount' => ['sometimes', 'numeric'],
            'status' => ['sometimes', 'string', VatSettlementStatus::validationRule()],
        ]);

        return $rules;
    }

    protected static function booted(): void
    {
        self::saving(static function (VatSettlement $settlement): void {
            if (! $settlement->exists) {
                return;
            }

            if (! self::isConfirmedStatus($settlement->getOriginal('status'))) {
                return;
            }

            if (! $settlement->isDirty()) {
                return;
            }

            throw ValidationException::withMessages([
                'status' => ['A confirmed VAT settlement cannot be modified.'],
            ]);
        });

        self::deleting(static function (VatSettlement $settlement): void {
            if (! self::isConfirmedStatus($settlement->status)) {
                return;
            }

            throw ValidationException::withMessages([
                'status' => ['A confirmed VAT settlement cannot be deleted.'],
            ]);
        });
    }

    protected function casts(): array
    {
        return [
            'vat_sales' => 'decimal:4',
            'vat_purchases' => 'decimal:4',
            'previous_credit' => 'decimal:4',
            'settlement_amount' => 'decimal:4',
            'status' => VatSettlementStatus::class,
            'confirmed_at' => 'immutable_datetime',
        ];
    }

    private static function isConfirmedStatus(mixed $status): bool
    {
        if ($status instanceof VatSettlementStatus) {
            return $status === VatSettlementStatus::Confirmed;
        }

        return $status === VatSettlementStatus::Confirmed->value;
    }
}
