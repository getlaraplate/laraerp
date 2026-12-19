<?php

declare(strict_types=1);

namespace Laraplate\ERP\Models;

use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Validation\ValidationException;
use Laraplate\Core\Contracts\ILockableModel;
use Laraplate\Core\Contracts\IValidatableModel;
use Laraplate\Core\Locking\Traits\HasLocks;
use Laraplate\Core\Models\Concerns\HasValidity;
use Laraplate\Core\Overrides\Model;
use Laraplate\CRM\Enums\CRMTables;
use Laraplate\CRM\Models\Opportunity;
use Laraplate\ERP\Casts\QuoteStatus;
use Laraplate\ERP\Concerns\BelongsToCompany;
use Laraplate\ERP\Enums\ERPTables;
use Laraplate\ERP\Observers\QuotationObserver;
use Laraplate\ERP\Support\ConnectionScopedModels;
use Override;

/**
 * @property int $id
 * @property int $company_id
 * @property int $party_id
 * @property int|null $opportunity_id
 * @property string $currency ISO 4217 for document amounts
 * @property string|null $notes The notes of the quotation
 * @property QuoteStatus $status The status of the quotation
 * @property int $version The revision number of the quotation
 * @property int|null $revises_quotation_id
 * @property \Carbon\CarbonImmutable $created_at
 * @property \Carbon\CarbonImmutable $updated_at
 * @property \Carbon\CarbonImmutable|null $deleted_at
 * @property bool|null $is_deleted Whether the entity is deleted
 * @property \Carbon\CarbonImmutable|null $locked_at The date and time when the entity was locked
 * @property int|null $locked_user_id The user who locked the entity
 * @property \Carbon\CarbonImmutable|null $locked_until The moment the lock expires; null means it never does
 * @property \Carbon\CarbonImmutable|null $valid_from
 * @property \Carbon\CarbonImmutable|null $valid_to
 */
#[ObservedBy([QuotationObserver::class])]
final class Quotation extends Model implements ILockableModel, IValidatableModel
{
    use BelongsToCompany;
    use HasLocks;
    use HasValidity;

    /**
     * @var string
     */
    #[Override]
    protected $table = ERPTables::Quotations->value;

    /**
     * The attributes that are mass assignable.
     */
    #[Override]
    protected $fillable = [
        'party_id',
        'opportunity_id',
        'currency',
        'notes',
        'status',
        'version',
        'revises_quotation_id',
    ];

    /**
     * @return BelongsTo<Party, $this>
     */
    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class);
    }

    /**
     * @return BelongsTo<Opportunity, $this>
     */
    public function opportunity(): BelongsTo
    {
        return $this->belongsTo(Opportunity::class);
    }

    /**
     * @return HasMany<QuotationItem, $this>
     */
    public function quotation_items(): HasMany
    {
        return $this->hasMany(QuotationItem::class);
    }

    /**
     * @return HasMany<SalesOrder, $this>
     */
    public function sales_orders(): HasMany
    {
        return $this->hasMany(SalesOrder::class);
    }

    /**
     * @return BelongsTo<Quotation, $this>
     */
    public function revised_from(): BelongsTo
    {
        return $this->belongsTo(self::class, 'revises_quotation_id');
    }

    /**
     * @return HasOne<Quotation, $this>
     */
    public function revision(): HasOne
    {
        return $this->hasOne(self::class, 'revises_quotation_id');
    }

    /**
     * @return array<string, mixed>
     */
    #[Override]
    public function getRules(): array
    {
        $rules = parent::getRules();
        $rules['create'] = array_merge($rules['create'], [
            'party_id' => ['required', 'integer', 'exists:' . ERPTables::Parties->value . ',id'],
            'opportunity_id' => ['nullable', 'integer', 'exists:' . CRMTables::Opportunities->value . ',id'],
            'currency' => ['required', 'string', 'size:3'],
            'notes' => ['nullable', 'string'],
            'status' => ['required', 'string', QuoteStatus::validationRule()],
            'version' => ['sometimes', 'integer', 'min:0', 'max:255'],
            'revises_quotation_id' => ['nullable', 'integer', 'exists:' . ERPTables::Quotations->value . ',id'],
        ]);
        $rules['update'] = array_merge($rules['update'], [
            'party_id' => ['sometimes', 'integer', 'exists:' . ERPTables::Parties->value . ',id'],
            'opportunity_id' => ['nullable', 'integer', 'exists:' . CRMTables::Opportunities->value . ',id'],
            'currency' => ['sometimes', 'string', 'size:3'],
            'notes' => ['nullable', 'string'],
            'status' => ['sometimes', 'string', QuoteStatus::validationRule()],
            'version' => ['sometimes', 'integer', 'min:0', 'max:255'],
            'revises_quotation_id' => ['nullable', 'integer', 'exists:' . ERPTables::Quotations->value . ',id'],
        ]);

        return $rules;
    }

    protected static function booted(): void
    {
        self::saving(static function (Quotation $quotation): void {
            if ($quotation->opportunity_id === null) {
                return;
            }

            $models = ConnectionScopedModels::for($quotation);

            $opportunity = $models->query(Opportunity::class)
                ->whereKey($quotation->opportunity_id)
                ->first();

            if (! $opportunity instanceof Opportunity) {
                throw ValidationException::withMessages([
                    'opportunity_id' => ['The selected opportunity is invalid.'],
                ]);
            }

            $party = $quotation->getAttribute('party_id') === null
                ? null
                : $models->query(Party::class)->whereKey($quotation->party_id)->first();

            if ($party instanceof Party && $opportunity->counterparty_id !== $party->counterparty_id) {
                throw ValidationException::withMessages([
                    'opportunity_id' => ['The opportunity must belong to the same counterparty as this quotation.'],
                ]);
            }
        });
    }

    protected function casts(): array
    {
        return [
            'status' => QuoteStatus::class,
            'version' => 'integer',
        ];
    }
}
