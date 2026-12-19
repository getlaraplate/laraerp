<?php

declare(strict_types=1);

namespace Laraplate\ERP\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Laraplate\Core\Contracts\RestrictsCrudWrites;
use Laraplate\Core\Models\Concerns\DeniesGenericCrudWrites;
use Laraplate\Core\Overrides\Model;
use Laraplate\ERP\Casts\VatRegisterType;
use Laraplate\ERP\Concerns\BelongsToCompany;
use Laraplate\ERP\Enums\ERPTables;
use Override;

/**
 * Single-tax-code row inside an Italian VAT register (registro IVA).
 *
 * @property int $id
 * @property int $company_id
 * @property int $invoice_id
 * @property VatRegisterType $register_type
 * @property int $protocol_number
 * @property \Carbon\CarbonImmutable $registration_date
 * @property int $fiscal_year_id
 * @property int $tax_code_id
 * @property numeric-string $taxable_amount
 * @property numeric-string $tax_amount
 * @property \Carbon\CarbonImmutable $created_at
 * @property \Carbon\CarbonImmutable $updated_at
 * @property \Carbon\CarbonImmutable|null $deleted_at
 * @property bool|null $is_deleted Whether the entity is deleted
 */
final class VatRegisterEntry extends Model implements RestrictsCrudWrites
{
    use BelongsToCompany;
    use DeniesGenericCrudWrites;

    /**
     * @var string
     */
    #[Override]
    protected $table = ERPTables::VatRegisterEntries->value;

    /**
     * The attributes that are mass assignable.
     */
    #[Override]
    protected $fillable = [
        'company_id',
        'invoice_id',
        'register_type',
        'protocol_number',
        'registration_date',
        'fiscal_year_id',
        'tax_code_id',
        'taxable_amount',
        'tax_amount',
    ];

    /**
     * @return BelongsTo<Invoice, $this>
     */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    /**
     * @return BelongsTo<FiscalYear, $this>
     */
    public function fiscal_year(): BelongsTo
    {
        return $this->belongsTo(FiscalYear::class);
    }

    /**
     * @return BelongsTo<TaxCode, $this>
     */
    public function tax_code(): BelongsTo
    {
        return $this->belongsTo(TaxCode::class);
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
            'invoice_id' => ['required', 'integer', 'exists:' . ERPTables::Invoices->value . ',id'],
            'register_type' => ['required', 'string', VatRegisterType::validationRule()],
            'protocol_number' => ['required', 'integer', 'min:1'],
            'registration_date' => ['required', 'date'],
            'fiscal_year_id' => ['required', 'integer', 'exists:' . ERPTables::FiscalYears->value . ',id'],
            'tax_code_id' => ['required', 'integer', 'exists:' . ERPTables::TaxCodes->value . ',id'],
            'taxable_amount' => ['required', 'numeric'],
            'tax_amount' => ['required', 'numeric'],
        ]);
        $rules['update'] = array_merge($rules['update'], [
            'invoice_id' => ['sometimes', 'integer', 'exists:' . ERPTables::Invoices->value . ',id'],
            'register_type' => ['sometimes', 'string', VatRegisterType::validationRule()],
            'protocol_number' => ['sometimes', 'integer', 'min:1'],
            'registration_date' => ['sometimes', 'date'],
            'fiscal_year_id' => ['sometimes', 'integer', 'exists:' . ERPTables::FiscalYears->value . ',id'],
            'tax_code_id' => ['sometimes', 'integer', 'exists:' . ERPTables::TaxCodes->value . ',id'],
            'taxable_amount' => ['sometimes', 'numeric'],
            'tax_amount' => ['sometimes', 'numeric'],
        ]);

        return $rules;
    }

    protected function casts(): array
    {
        return [
            'register_type' => VatRegisterType::class,
            'registration_date' => 'date',
            'taxable_amount' => 'decimal:4',
            'tax_amount' => 'decimal:4',
            'protocol_number' => 'integer',
        ];
    }
}
