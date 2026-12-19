<?php

declare(strict_types=1);

namespace Laraplate\ERP\Models;

use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;
use Laraplate\Core\Overrides\Model;
use Laraplate\CRM\Casts\CounterpartyKind;
use Laraplate\CRM\Enums\CRMTables;
use Laraplate\CRM\Models\Counterparty;
use Laraplate\ERP\Database\Factories\CompanyFactory;
use Laraplate\ERP\Enums\ERPTables;
use Override;

/**
 * Tenant root for the Business / ERP domain.
 *
 * Holds fiscal identity (tax_id, fiscal_country) and the functional currency
 * used as `amount_local` for double-entry journal balancing.
 *
 * @property int $id
 * @property string $slug Stable machine-friendly identifier (used in URLs, configs, etc.)
 * @property string $name Human-friendly display name
 * @property string|null $legal_name Registered legal name; falls back to name when null
 * @property string|null $tax_id Italian P.IVA / EU VAT number / equivalent fiscal id
 * @property string $fiscal_country ISO 3166-1 alpha-2 country code driving fiscal rules
 * @property string $default_currency ISO 4217 functional currency used as amount_local for journal balancing
 * @property bool $is_default At most one company per environment can be the default tenant
 * @property string|null $fiscal_regime FatturaPA RegimeFiscale code, e.g. RF01
 * @property string|null $legal_address_line
 * @property string|null $legal_postal_code
 * @property string|null $legal_city
 * @property string|null $legal_province
 * @property string|null $legal_country
 * @property string|null $rea_office
 * @property string|null $rea_number
 * @property numeric-string|null $share_capital
 * @property bool|null $sole_shareholder
 * @property string|null $liquidation_status FatturaPA StatoLiquidazione code
 * @property int|null $counterparty_id
 * @property \Carbon\CarbonImmutable $created_at
 * @property \Carbon\CarbonImmutable $updated_at
 * @property \Carbon\CarbonImmutable|null $deleted_at
 * @property bool|null $is_deleted Whether the entity is deleted
 * @property array<array-key, mixed>|null $settings Free-form per-company settings (logo, defaults, etc.)
 */
final class Company extends Model
{
    /**
     * @var string
     */
    #[Override]
    protected $table = ERPTables::Companies->value;

    /**
     * The attributes that are mass assignable.
     */
    #[Override]
    protected $fillable = [
        'slug',
        'name',
        'legal_name',
        'tax_id',
        'fiscal_country',
        'fiscal_regime',
        'legal_address_line',
        'legal_postal_code',
        'legal_city',
        'legal_province',
        'legal_country',
        'rea_office',
        'rea_number',
        'share_capital',
        'sole_shareholder',
        'liquidation_status',
        'counterparty_id',
        'default_currency',
        'settings',
        'is_default',
    ];

    /**
     * Resolve the default company (used as bootstrap fallback when no tenant
     * context is active, e.g. CLI seeders or backfill jobs).
     */
    public static function getDefault(): ?self
    {
        return self::query()->withoutGlobalScopes()
            ->where('is_default', true)
            ->orderBy('id')
            ->first();
    }

    /**
     * The company as a subject of the CRM.
     *
     * @return BelongsTo<Counterparty, $this>
     */
    public function counterparty(): BelongsTo
    {
        return $this->belongsTo(Counterparty::class)->withTrashed();
    }

    /**
     * Give the company its identity in the CRM: the counterparty with the same fiscal identity (the tax id read as
     * VAT number, prefixed with the fiscal country when it carries none), else a new one built from the legal data.
     * Explicit on purpose: saving a company never creates CRM data.
     */
    public function ensureCounterparty(): Counterparty
    {
        if ($this->counterparty instanceof Counterparty) {
            return $this->counterparty;
        }

        $tax_id = Counterparty::normalizeIdentifier($this->tax_id);

        if ($tax_id === null) {
            throw ValidationException::withMessages([
                'tax_id' => ['A company needs a tax id to become a counterparty.'],
            ]);
        }

        $country = Counterparty::normalizeIdentifier($this->fiscal_country);
        $vat_number = $country !== null && ! str_starts_with($tax_id, $country) ? $country . $tax_id : $tax_id;

        $counterparty = Counterparty::findByFiscalIdentity($country, $vat_number, null)
            ?? Counterparty::query()->create([
                'name' => $this->legal_name ?? $this->name,
                'kind' => CounterpartyKind::Company->value,
                'vat_number' => $vat_number,
                'fiscal_country' => $country,
                'address_line' => $this->legal_address_line,
                'postal_code' => $this->legal_postal_code,
                'city' => $this->legal_city,
                'province' => $this->legal_province,
                'country' => $this->legal_country,
            ]);

        if ($counterparty->trashed()) {
            $counterparty->restore();
        }

        $this->forceFill(['counterparty_id' => $counterparty->getKey()])->save();

        return $counterparty;
    }

    /**
     * @return HasMany<Account, $this>
     */
    public function accounts(): HasMany
    {
        return $this->hasMany(Account::class);
    }

    /**
     * @return HasMany<FiscalYear, $this>
     */
    public function fiscal_years(): HasMany
    {
        return $this->hasMany(FiscalYear::class);
    }

    /**
     * @return HasMany<DocumentSequence, $this>
     */
    public function document_sequences(): HasMany
    {
        return $this->hasMany(DocumentSequence::class);
    }

    /**
     * @return HasMany<JournalEntry, $this>
     */
    public function journal_entries(): HasMany
    {
        return $this->hasMany(JournalEntry::class);
    }

    /**
     * @return HasMany<TaxCode, $this>
     */
    public function tax_codes(): HasMany
    {
        return $this->hasMany(TaxCode::class);
    }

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
            'slug' => ['required', 'string', 'max:64', 'unique:' . ERPTables::Companies->value . ',slug'],
            'name' => ['required', 'string', 'max:255'],
            'legal_name' => ['nullable', 'string', 'max:255'],
            'tax_id' => ['nullable', 'string', 'max:32'],
            'fiscal_country' => ['required', 'string', 'size:2'],
            'fiscal_regime' => ['nullable', 'string', 'max:4'],
            'legal_address_line' => ['nullable', 'string', 'max:255'],
            'legal_postal_code' => ['nullable', 'string', 'max:16'],
            'legal_city' => ['nullable', 'string', 'max:128'],
            'legal_province' => ['nullable', 'string', 'max:8'],
            'legal_country' => ['nullable', 'string', 'size:2'],
            'rea_office' => ['nullable', 'string', 'max:8'],
            'rea_number' => ['nullable', 'string', 'max:32'],
            'share_capital' => ['nullable', 'numeric', 'min:0'],
            'sole_shareholder' => ['nullable', 'boolean'],
            'liquidation_status' => ['nullable', 'string', 'max:2'],
            'default_currency' => ['required', 'string', 'size:3'],
            'settings' => ['nullable', 'array'],
            'is_default' => ['sometimes', 'boolean'],
            'counterparty_id' => ['nullable', 'integer', 'exists:' . CRMTables::Counterparties->value . ',id'],
        ]);
        $rules['update'] = array_merge($rules['update'], [
            'slug' => ['sometimes', 'string', 'max:64', 'unique:' . ERPTables::Companies->value . ',slug,' . $this->companySlugUniqueId()],
            'name' => ['sometimes', 'string', 'max:255'],
            'legal_name' => ['nullable', 'string', 'max:255'],
            'tax_id' => ['nullable', 'string', 'max:32'],
            'fiscal_country' => ['sometimes', 'string', 'size:2'],
            'fiscal_regime' => ['nullable', 'string', 'max:4'],
            'legal_address_line' => ['nullable', 'string', 'max:255'],
            'legal_postal_code' => ['nullable', 'string', 'max:16'],
            'legal_city' => ['nullable', 'string', 'max:128'],
            'legal_province' => ['nullable', 'string', 'max:8'],
            'legal_country' => ['nullable', 'string', 'size:2'],
            'rea_office' => ['nullable', 'string', 'max:8'],
            'rea_number' => ['nullable', 'string', 'max:32'],
            'share_capital' => ['nullable', 'numeric', 'min:0'],
            'sole_shareholder' => ['nullable', 'boolean'],
            'liquidation_status' => ['nullable', 'string', 'max:2'],
            'default_currency' => ['sometimes', 'string', 'size:3'],
            'settings' => ['nullable', 'array'],
            'is_default' => ['sometimes', 'boolean'],
            'counterparty_id' => ['nullable', 'integer', 'exists:' . CRMTables::Counterparties->value . ',id'],
        ]);

        return $rules;
    }

    /**
     * Enforce a single default company invariant: when a row is flipped to
     * `is_default = true`, every other row is reset to false.
     */
    protected static function booted(): void
    {
        self::saving(function (Company $company): void {
            if (! $company->is_default) {
                return;
            }

            $company->newQueryWithoutScopes()
                ->where('id', '!=', $company->id)
                ->where('is_default', true)
                ->update(['is_default' => false]);
        });
    }

    /**
     * @return Factory<self>
     */
    #[Override]
    protected static function newFactory(): Factory
    {
        return CompanyFactory::new();
    }

    protected function casts(): array
    {
        return [
            'settings' => 'array',
            'is_default' => 'boolean',
            'share_capital' => 'decimal:2',
            'sole_shareholder' => 'boolean',
        ];
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    #[Scope]
    protected function default(Builder $query): Builder
    {
        return $query->where('is_default', true);
    }

    private function companySlugUniqueId(): int|string
    {
        $id = $this->getAttribute('id');

        if (is_int($id) || is_string($id)) {
            return $id;
        }

        return 0;
    }
}
