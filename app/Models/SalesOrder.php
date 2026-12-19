<?php

declare(strict_types=1);

namespace Laraplate\ERP\Models;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;
use Laraplate\Core\Contracts\ILockableModel;
use Laraplate\Core\Contracts\IValidatableModel;
use Laraplate\Core\Enums\VersionStrategy;
use Laraplate\Core\Locking\Traits\HasLocks;
use Laraplate\Core\Models\Concerns\HasValidity;
use Laraplate\Core\Overrides\Model;
use Laraplate\ERP\Casts\SalesOrderStatus;
use Laraplate\ERP\Concerns\BelongsToCompany;
use Laraplate\ERP\Database\Factories\SalesOrderFactory;
use Laraplate\ERP\Enums\ERPTables;
use Laraplate\ERP\Events\SalesOrderCancelled;
use Laraplate\ERP\Events\SalesOrderConfirmed;
use Laraplate\ERP\Support\ConnectionScopedModels;
use Override;

/**
 * Party sales order (M3.2) with optional links to a {@see Quotation} and {@see Project}.
 *
 * @property int $id
 * @property int $company_id
 * @property int $party_id
 * @property int|null $quotation_id
 * @property int|null $project_id
 * @property int|null $amends_sales_order_id
 * @property string|null $reference Human-friendly reference until fiscal numbering is bound
 * @property string $currency
 * @property SalesOrderStatus $status
 * @property string|null $notes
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
final class SalesOrder extends Model implements ILockableModel, IValidatableModel
{
    use BelongsToCompany;
    use HasLocks;
    use HasValidity;

    /**
     * @var string
     */
    #[Override]
    protected $table = ERPTables::SalesOrders->value;

    protected VersionStrategy $versionStrategy = VersionStrategy::DIFF;

    #[Override]
    protected $fillable = [
        'party_id',
        'quotation_id',
        'project_id',
        'amends_sales_order_id',
        'reference',
        'currency',
        'status',
        'notes',
    ];

    /**
     * @return BelongsTo<Party,$this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Party::class)->where('is_customer', true);
    }

    /**
     * @return BelongsTo<Quotation,$this>
     */
    public function quotation(): BelongsTo
    {
        return $this->belongsTo(Quotation::class);
    }

    /**
     * @return BelongsTo<Project,$this>
     */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /**
     * @return BelongsTo<SalesOrder,$this>
     */
    public function amended_from(): BelongsTo
    {
        return $this->belongsTo(self::class, 'amends_sales_order_id');
    }

    /**
     * @return HasMany<SalesOrder,$this>
     */
    public function amendments(): HasMany
    {
        return $this->hasMany(self::class, 'amends_sales_order_id');
    }

    /**
     * @return HasMany<SalesOrderLine,$this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(SalesOrderLine::class);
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
            'quotation_id' => ['nullable', 'integer', 'exists:' . ERPTables::Quotations->value . ',id'],
            'project_id' => ['nullable', 'integer', 'exists:' . ERPTables::Projects->value . ',id'],
            'amends_sales_order_id' => ['nullable', 'integer', 'exists:' . ERPTables::SalesOrders->value . ',id'],
            'reference' => ['nullable', 'string', 'max:64'],
            'currency' => ['required', 'string', 'size:3'],
            'status' => ['required', 'string', SalesOrderStatus::validationRule()],
            'notes' => ['nullable', 'string'],
        ]);
        $rules['update'] = array_merge($rules['update'], [
            'party_id' => ['sometimes', 'integer', 'exists:' . ERPTables::Parties->value . ',id'],
            'quotation_id' => ['nullable', 'integer', 'exists:' . ERPTables::Quotations->value . ',id'],
            'project_id' => ['nullable', 'integer', 'exists:' . ERPTables::Projects->value . ',id'],
            'amends_sales_order_id' => ['nullable', 'integer', 'exists:' . ERPTables::SalesOrders->value . ',id'],
            'reference' => ['nullable', 'string', 'max:64'],
            'currency' => ['sometimes', 'string', 'size:3'],
            'status' => ['sometimes', 'string', SalesOrderStatus::validationRule()],
            'notes' => ['nullable', 'string'],
        ]);

        return $rules;
    }

    protected static function booted(): void
    {
        self::saving(static function (SalesOrder $order): void {
            $models = ConnectionScopedModels::for($order);

            if ($order->getAttribute('party_id') !== null) {
                $party = $models->query(Party::class)->whereKey($order->party_id)->first();

                if ($party !== null && ! $party->is_customer) {
                    throw ValidationException::withMessages([
                        'party_id' => ['The selected party must be a customer.'],
                    ]);
                }
            }

            if ($order->exists && $order->isHeaderLocked() && $order->isDirty([
                'party_id',
                'quotation_id',
                'project_id',
                'reference',
                'currency',
            ])) {
                throw ValidationException::withMessages([
                    'status' => ['Confirmed/evaded orders have a locked header and cannot change key fields.'],
                ]);
            }

            if ($order->quotation_id !== null) {
                $quotation = $models->query(Quotation::class)->whereKey($order->quotation_id)->first();

                if ($quotation === null) {
                    throw ValidationException::withMessages([
                        'quotation_id' => ['The selected quotation is invalid.'],
                    ]);
                }

                if ($quotation->party_id !== $order->party_id) {
                    throw ValidationException::withMessages([
                        'quotation_id' => ['The quotation must belong to the same party as this order.'],
                    ]);
                }

                if ($quotation->company_id !== $order->company_id) {
                    throw ValidationException::withMessages([
                        'quotation_id' => ['The quotation must belong to the same company as this order.'],
                    ]);
                }
            }

            if ($order->project_id !== null) {
                $project = $models->query(Project::class)->whereKey($order->project_id)->first();

                if ($project === null) {
                    throw ValidationException::withMessages([
                        'project_id' => ['The selected project is invalid.'],
                    ]);
                }

                if ($project->party_id !== $order->party_id) {
                    throw ValidationException::withMessages([
                        'project_id' => ['The project must belong to the same party as this order.'],
                    ]);
                }

                if ($project->company_id !== $order->company_id) {
                    throw ValidationException::withMessages([
                        'project_id' => ['The project must belong to the same company as this order.'],
                    ]);
                }
            }

            if ($order->exists
                && $order->amends_sales_order_id !== null
                && $order->amends_sales_order_id === $order->id) {
                throw ValidationException::withMessages([
                    'amends_sales_order_id' => ['An order cannot amend itself.'],
                ]);
            }
        });

        self::saved(static function (SalesOrder $order): void {
            if (! $order->isHeaderLocked()) {
                return;
            }

            $models = ConnectionScopedModels::for($order);

            if ($order->quotation_id !== null) {
                $quotation = $models->query(Quotation::class)->whereKey($order->quotation_id)->first();

                if ($quotation !== null && ! $quotation->isLocked()) {
                    $quotation->lock();
                }
            }

            if ($order->project_id === null) {
                return;
            }

            $project = $models->query(Project::class)->whereKey($order->project_id)->first();

            if ($project !== null && ! $project->isLocked()) {
                $project->lock();
            }
        });

        self::created(static function (SalesOrder $order): void {
            if ($order->status === SalesOrderStatus::Confirmed) {
                event(new SalesOrderConfirmed($order));
            }
        });

        self::updated(static function (SalesOrder $order): void {
            if (! $order->wasChanged('status')) {
                return;
            }

            if ($order->status === SalesOrderStatus::Confirmed) {
                event(new SalesOrderConfirmed($order));

                return;
            }

            if ($order->status === SalesOrderStatus::Cancelled) {
                event(new SalesOrderCancelled($order));
            }
        });
    }

    /**
     * @return Factory<self>
     */
    #[Override]
    protected static function newFactory(): Factory
    {
        return SalesOrderFactory::new();
    }

    protected function casts(): array
    {
        return [
            'status' => SalesOrderStatus::class,
        ];
    }

    protected function shouldVersioning(): bool
    {
        return false;
    }

    private function isHeaderLocked(): bool
    {
        return in_array($this->status, [
            SalesOrderStatus::Confirmed,
            SalesOrderStatus::PartiallyEvased,
            SalesOrderStatus::FullyEvased,
        ], true);
    }
}
