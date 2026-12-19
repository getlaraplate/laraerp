<?php

declare(strict_types=1);

namespace Laraplate\ERP\Models;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Laraplate\Core\Contracts\RestrictsCrudWrites;
use Laraplate\Core\Models\Concerns\DeniesGenericCrudWrites;
use Laraplate\Core\Overrides\Model;
use Laraplate\ERP\Concerns\BelongsToCompany;
use Laraplate\ERP\Database\Factories\StockReservationFactory;
use Laraplate\ERP\Enums\ERPTables;
use Laraplate\ERP\Enums\StockReservationState;
use Override;

/**
 * A quantity of an item held back for a document that ERP does not know about.
 *
 * `source_type` / `source_id` are deliberately opaque columns, not a morph relation: the reserving
 * document may live in a module ERP must never import or resolve, so there is no `source()`.
 *
 * @property int $id
 * @property int $company_id
 * @property int $item_id
 * @property int|null $warehouse_id
 * @property string $source_type Opaque label of the reserving document; never resolved by ERP
 * @property int $source_id Opaque id of the reserving document within source_type
 * @property numeric-string $quantity Always positive; the quantity held back from availability
 * @property StockReservationState $state soft | hard | consumed | released
 * @property \Carbon\CarbonImmutable|null $expires_at When a live reservation lapses; null means it does not expire
 * @property \Carbon\CarbonImmutable $created_at
 * @property \Carbon\CarbonImmutable $updated_at
 * @property \Carbon\CarbonImmutable|null $deleted_at
 * @property bool|null $is_deleted Whether the entity is deleted
 */
final class StockReservation extends Model implements RestrictsCrudWrites
{
    use BelongsToCompany;
    use DeniesGenericCrudWrites;

    /**
     * @var string
     */
    #[Override]
    protected $table = ERPTables::StockReservations->value;

    /**
     * The attributes that are mass assignable.
     */
    #[Override]
    protected $fillable = [
        'company_id',
        'item_id',
        'warehouse_id',
        'source_type',
        'source_id',
        'quantity',
        'state',
        'expires_at',
    ];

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
            'source_type' => ['required', 'string', 'max:255'],
            'source_id' => ['required', 'integer', 'min:1'],
            'quantity' => ['required', 'numeric', 'min:0.0001'],
            'state' => ['required', 'string', StockReservationState::validationRule()],
            'expires_at' => ['nullable', 'date'],
        ]);
        $rules['update'] = array_merge($rules['update'], [
            'source_type' => ['sometimes', 'string', 'max:255'],
            'source_id' => ['sometimes', 'integer', 'min:1'],
            'quantity' => ['sometimes', 'numeric', 'min:0.0001'],
            'state' => ['sometimes', 'string', StockReservationState::validationRule()],
            'expires_at' => ['nullable', 'date'],
        ]);

        return $rules;
    }

    /**
     * @return Factory<self>
     */
    #[Override]
    protected static function newFactory(): Factory
    {
        return StockReservationFactory::new();
    }

    /**
     * Restrict the query to reservations that still hold quantity back (soft or hard).
     *
     * @param  Builder<StockReservation>  $query
     * @return Builder<StockReservation>
     */
    #[Scope]
    protected function active(Builder $query): Builder
    {
        return $query->whereIn('state', [StockReservationState::Soft, StockReservationState::Hard]);
    }

    /**
     * @return array<string, string>
     */
    #[Override]
    protected function casts(): array
    {
        return [
            'state' => StockReservationState::class,
            'quantity' => 'decimal:4',
            'expires_at' => 'datetime',
        ];
    }

    protected function shouldVersioning(): bool
    {
        return false;
    }
}
