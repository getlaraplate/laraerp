<?php

declare(strict_types=1);

namespace Laraplate\ERP\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Laraplate\Core\Contracts\IsPartOfParent;
use Laraplate\Core\Models\User;
use Laraplate\Core\Overrides\Model;
use Laraplate\ERP\Enums\ERPTables;
use Override;

/**
 * @property int $id
 * @property int $partner_pool_id
 * @property int $movement_id
 * @property int $user_id
 * @property numeric-string $owed_amount
 * @property numeric-string $paid_amount
 * @property \Carbon\CarbonImmutable $created_at
 * @property \Carbon\CarbonImmutable $updated_at
 * @property \Carbon\CarbonImmutable|null $deleted_at
 * @property bool|null $is_deleted Whether the entity is deleted
 */
final class MovementAllocation extends Model implements IsPartOfParent
{
    #[Override]
    protected $table = ERPTables::MovementAllocations->value;

    #[Override]
    protected $fillable = ['partner_pool_id', 'movement_id', 'user_id', 'owed_amount', 'paid_amount'];

    public function partner_pool(): BelongsTo
    {
        return $this->belongsTo(PartnerPool::class);
    }

    /**
     * The relation to the record this one only exists inside, whose visibility it inherits.
     */
    #[Override]
    public function parentRelation(): string
    {
        return 'movement';
    }

    public function movement(): BelongsTo
    {
        return $this->belongsTo(Movement::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    #[Override]
    public function getRules(): array
    {
        $rules = parent::getRules();
        $attributes = [
            'partner_pool_id' => ['required', 'integer', 'exists:' . ERPTables::PartnerPools->value . ',id'],
            'movement_id' => ['required', 'integer', 'exists:' . ERPTables::Movements->value . ',id'],
            'user_id' => ['required', 'integer'],
            'owed_amount' => ['required', 'numeric', 'min:0'],
            'paid_amount' => ['required', 'numeric', 'min:0'],
        ];
        $rules['create'] = array_merge($rules['create'], $attributes);
        $rules['update'] = array_merge($rules['update'], $attributes);

        return $rules;
    }

    protected function casts(): array
    {
        return ['owed_amount' => 'decimal:4', 'paid_amount' => 'decimal:4'];
    }
}
