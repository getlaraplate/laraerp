<?php

declare(strict_types=1);

namespace Laraplate\ERP\Models;

use Laraplate\Core\Overrides\Model;
use Laraplate\ERP\Casts\VatRegisterType;
use Laraplate\ERP\Concerns\BelongsToCompany;
use Laraplate\ERP\Enums\ERPTables;
use Override;

/**
 * Last VAT register protocol number issued per company, register type and fiscal year (increments under row lock).
 *
 * @property int $id
 * @property int $company_id
 * @property VatRegisterType $register_type
 * @property int $fiscal_year_id
 * @property int $last_number
 * @property \Carbon\CarbonImmutable $created_at
 * @property \Carbon\CarbonImmutable $updated_at
 * @property \Carbon\CarbonImmutable|null $deleted_at
 * @property bool|null $is_deleted Whether the entity is deleted
 */
final class VatProtocolSequence extends Model
{
    use BelongsToCompany;

    /**
     * @var string
     */
    #[Override]
    protected $table = ERPTables::VatProtocolSequences->value;

    /**
     * The attributes that are mass assignable.
     */
    #[Override]
    protected $fillable = [
        'company_id',
        'register_type',
        'fiscal_year_id',
        'last_number',
    ];

    protected function casts(): array
    {
        return [
            'register_type' => VatRegisterType::class,
            'fiscal_year_id' => 'integer',
            'last_number' => 'integer',
        ];
    }
}
