<?php

declare(strict_types=1);

namespace Laraplate\ERP\Models;

use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;
use Laraplate\Core\Enums\VersionStrategy;
use Laraplate\Core\Overrides\Model;
use Laraplate\ERP\Casts\InvoiceDirection;
use Laraplate\ERP\Casts\InvoiceType;
use Laraplate\ERP\Concerns\BelongsToCompany;
use Laraplate\ERP\Database\Factories\InvoiceFactory;
use Laraplate\ERP\Enums\ERPTables;
use Laraplate\ERP\Observers\InvoiceObserver;
use Override;

/**
 * Minimal commercial invoice header (M2/M3 bridge): full lifecycle comes in M3.5.
 *
 * @property int $id
 * @property int $company_id
 * @property int|null $party_id
 * @property InvoiceDirection $direction
 * @property InvoiceType $invoice_type
 * @property int|null $credited_invoice_id
 * @property string|null $reference Assigned by DocumentNumberAllocator at posting time
 * @property string $currency
 * @property \Carbon\CarbonImmutable|null $posted_at
 * @property int|null $journal_entry_id
 * @property string|null $notes
 * @property int|null $payment_term_id
 * @property string|null $einvoice_transmission_format FatturaPA transmission format, e.g. FPR12 or FPA12
 * @property string|null $einvoice_recipient_code
 * @property string|null $einvoice_pec_email
 * @property \Carbon\CarbonImmutable $created_at
 * @property \Carbon\CarbonImmutable $updated_at
 * @property \Carbon\CarbonImmutable|null $deleted_at
 * @property bool|null $is_deleted Whether the entity is deleted
 */
#[ObservedBy([InvoiceObserver::class])]
final class Invoice extends Model
{
    use BelongsToCompany;

    /**
     * When true, purchase invoice posting skips three-way match hard failures.
     */
    public bool $forceThreeWayMatchOnPosting = false;

    /**
     * @var string
     */
    #[Override]
    protected $table = ERPTables::Invoices->value;

    protected VersionStrategy $versionStrategy = VersionStrategy::DIFF;

    #[Override]
    protected $fillable = [
        'company_id',
        'party_id',
        'direction',
        'invoice_type',
        'credited_invoice_id',
        'reference',
        'einvoice_transmission_format',
        'einvoice_recipient_code',
        'einvoice_pec_email',
        'currency',
        'posted_at',
        'journal_entry_id',
        'payment_term_id',
        'notes',
    ];

    /**
     * @return BelongsTo<Party, $this>
     */
    public function party(): BelongsTo
    {
        return $this->belongsTo(Party::class);
    }

    /**
     * @return BelongsTo<Invoice, $this>
     */
    public function credited_invoice(): BelongsTo
    {
        return $this->belongsTo(self::class, 'credited_invoice_id');
    }

    /**
     * @return HasMany<Invoice, $this>
     */
    public function credit_notes(): HasMany
    {
        return $this->hasMany(self::class, 'credited_invoice_id');
    }

    /**
     * @return BelongsTo<JournalEntry, $this>
     */
    public function journal_entry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class);
    }

    /**
     * @return HasMany<InvoiceLine, $this>
     */
    public function lines(): HasMany
    {
        return $this->hasMany(InvoiceLine::class);
    }

    /**
     * @return HasMany<EInvoiceSubmission, $this>
     */
    public function eInvoiceSubmissions(): HasMany
    {
        return $this->hasMany(EInvoiceSubmission::class);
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
            'party_id' => ['nullable', 'integer', 'exists:' . ERPTables::Parties->value . ',id'],
            'direction' => ['required', 'string', InvoiceDirection::validationRule()],
            'invoice_type' => ['required', 'string', InvoiceType::validationRule()],
            'credited_invoice_id' => ['nullable', 'integer', 'exists:' . ERPTables::Invoices->value . ',id'],
            'currency' => ['required', 'string', 'size:3'],
            'reference' => ['nullable', 'string', 'max:64'],
            'einvoice_transmission_format' => ['nullable', 'string', 'max:5'],
            'einvoice_recipient_code' => ['nullable', 'string', 'max:7'],
            'einvoice_pec_email' => ['nullable', 'email', 'max:255'],
            'posted_at' => ['nullable', 'date'],
            'notes' => ['nullable', 'string'],
        ]);
        $rules['update'] = array_merge($rules['update'], [
            'direction' => ['sometimes', 'string', InvoiceDirection::validationRule()],
            'party_id' => ['nullable', 'integer', 'exists:' . ERPTables::Parties->value . ',id'],
            'invoice_type' => ['sometimes', 'string', InvoiceType::validationRule()],
            'credited_invoice_id' => ['nullable', 'integer', 'exists:' . ERPTables::Invoices->value . ',id'],
            'reference' => ['nullable', 'string', 'max:64'],
            'einvoice_transmission_format' => ['nullable', 'string', 'max:5'],
            'einvoice_recipient_code' => ['nullable', 'string', 'max:7'],
            'einvoice_pec_email' => ['nullable', 'email', 'max:255'],
            'currency' => ['sometimes', 'string', 'size:3'],
            'posted_at' => ['nullable', 'date'],
            'journal_entry_id' => ['nullable', 'integer', 'exists:' . ERPTables::JournalEntries->value . ',id'],
            'notes' => ['nullable', 'string'],
        ]);

        return $rules;
    }

    protected static function booted(): void
    {
        self::saving(static function (Invoice $invoice): void {
            if ($invoice->invoice_type !== InvoiceType::Invoice && $invoice->credited_invoice_id !== null) {
                $original = $invoice->newQueryWithoutScopes()->find((int) $invoice->credited_invoice_id);

                if ($original === null) {
                    throw ValidationException::withMessages([
                        'credited_invoice_id' => ['The credited invoice does not exist.'],
                    ]);
                }

                if ((int) $original->company_id !== (int) $invoice->company_id) {
                    throw ValidationException::withMessages([
                        'credited_invoice_id' => ['The credited invoice must belong to the same company.'],
                    ]);
                }
            }
        });
    }

    /**
     * @return Factory<self>
     */
    #[Override]
    protected static function newFactory(): Factory
    {
        return InvoiceFactory::new();
    }

    protected function casts(): array
    {
        return [
            'direction' => InvoiceDirection::class,
            'invoice_type' => InvoiceType::class,
            'posted_at' => 'immutable_datetime',
        ];
    }

    protected function shouldVersioning(): bool
    {
        return false;
    }
}
