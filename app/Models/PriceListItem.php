<?php

declare(strict_types=1);

namespace Laraplate\ERP\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;
use Laraplate\Core\Contracts\IsPartOfParent;
use Laraplate\Core\Contracts\IValidatableModel;
use Laraplate\Core\Enums\CoreTables;
use Laraplate\Core\Models\Concerns\HasValidity;
use Laraplate\Core\Overrides\Model;
use Laraplate\ERP\Enums\ERPTables;
use Override;

/**
 * @property int $id
 * @property int $price_list_id
 * @property int|null $taxonomy_id
 * @property int|null $item_id
 * @property string $name The name of the price list item
 * @property string|null $uom Unit of measure label, e.g. h, day
 * @property numeric-string $unit_price Amount in price_lists.currency
 * @property \Carbon\CarbonImmutable $created_at
 * @property \Carbon\CarbonImmutable $updated_at
 * @property \Carbon\CarbonImmutable|null $deleted_at
 * @property bool|null $is_deleted Whether the entity is deleted
 * @property \Carbon\CarbonImmutable|null $valid_from
 * @property \Carbon\CarbonImmutable|null $valid_to
 */
final class PriceListItem extends Model implements IsPartOfParent, IValidatableModel
{
    use HasValidity;

    /**
     * @var string
     */
    #[Override]
    protected $table = ERPTables::PriceListItems->value;

    /**
     * The attributes that are mass assignable.
     */
    #[Override]
    protected $fillable = [
        'price_list_id',
        'item_id',
        'taxonomy_id',
        'name',
        'uom',
        'unit_price',
    ];

    /**
     * @return BelongsTo<Activity, $this>
     */
    public function taxonomy(): BelongsTo
    {
        return $this->belongsTo(Activity::class, 'taxonomy_id');
    }

    /**
     * @return BelongsTo<Item, $this>
     */
    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    /**
     * The relation to the record this one only exists inside, whose visibility it inherits.
     */
    #[Override]
    public function parentRelation(): string
    {
        return 'price_list';
    }

    /**
     * @return BelongsTo<PriceList, $this>
     */
    public function price_list(): BelongsTo
    {
        return $this->belongsTo(PriceList::class);
    }

    /**
     * @return array<string, mixed>
     */
    #[Override]
    public function getRules(): array
    {
        $rules = parent::getRules();
        $rules['create'] = array_merge($rules['create'], [
            'price_list_id' => ['required', 'integer', 'exists:' . ERPTables::PriceLists->value . ',id'],
            'item_id' => ['nullable', 'integer', 'exists:' . ERPTables::Items->value . ',id'],
            'taxonomy_id' => ['nullable', 'integer', 'exists:' . CoreTables::Taxonomies->value . ',id'],
            'name' => ['required', 'string', 'max:255'],
            'uom' => ['nullable', 'string', 'max:64'],
            'unit_price' => ['required', 'numeric', 'min:0'],
        ]);
        $rules['update'] = array_merge($rules['update'], [
            'price_list_id' => ['sometimes', 'integer', 'exists:' . ERPTables::PriceLists->value . ',id'],
            'item_id' => ['nullable', 'integer', 'exists:' . ERPTables::Items->value . ',id'],
            'taxonomy_id' => ['nullable', 'integer', 'exists:' . CoreTables::Taxonomies->value . ',id'],
            'name' => ['sometimes', 'string', 'max:255'],
            'uom' => ['nullable', 'string', 'max:64'],
            'unit_price' => ['sometimes', 'numeric', 'min:0'],
        ]);

        return $rules;
    }

    protected static function booted(): void
    {
        self::saving(static function (PriceListItem $price_list_item): void {
            if (($price_list_item->item_id === null) === ($price_list_item->taxonomy_id === null)) {
                throw ValidationException::withMessages([
                    'item_id' => ['Exactly one of item_id or taxonomy_id is required.'],
                ]);
            }
        });
    }

    protected function casts(): array
    {
        return [
            'unit_price' => 'decimal:4',
        ];
    }
}
