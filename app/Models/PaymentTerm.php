<?php

declare(strict_types=1);

namespace Laraplate\ERP\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Laraplate\Core\Contracts\IActivatableModel;
use Laraplate\Core\Models\Concerns\HasActivation;
use Laraplate\Core\Overrides\Model;
use Laraplate\ERP\Concerns\BelongsToCompany;
use Laraplate\ERP\Enums\ERPTables;
use Override;

/**
 * @property int $id
 * @property int $company_id
 * @property string $name
 * @property string|null $description
 * @property bool $is_active
 * @property \Carbon\CarbonImmutable $created_at
 * @property \Carbon\CarbonImmutable $updated_at
 * @property \Carbon\CarbonImmutable|null $deleted_at
 * @property bool|null $is_deleted Whether the entity is deleted
 * @property list<array{days?: int|string, percent?: float|int|string}> $rate_lines
 */
final class PaymentTerm extends Model implements IActivatableModel
{
    use BelongsToCompany, HasActivation;

    /**
     * @var string
     */
    #[Override]
    protected $table = ERPTables::PaymentTerms->value;

    /**
     * The attributes that are mass assignable.
     */
    #[Override]
    protected $fillable = [
        'company_id',
        'name',
        'description',
        'rate_lines',
        'is_active',
    ];

    /**
     * @return HasMany<Invoice, $this>
     */
    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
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
            'name' => ['required', 'string', 'max:128'],
            'description' => ['nullable', 'string'],
            'rate_lines' => ['required', 'json'],
            'is_active' => ['boolean'],
        ]);
        $rules['update'] = array_merge($rules['update'], [
            'name' => ['sometimes', 'string', 'max:128'],
            'description' => ['nullable', 'string'],
            'rate_lines' => ['sometimes', 'json'],
            'is_active' => ['boolean'],
        ]);

        return $rules;
    }

    protected function casts(): array
    {
        return [
            'rate_lines' => 'array',
            'is_active' => 'boolean',
        ];
    }
}
