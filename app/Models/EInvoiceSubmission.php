<?php

declare(strict_types=1);

namespace Laraplate\ERP\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Laraplate\Core\Overrides\Model;
use Laraplate\ERP\Casts\EInvoiceSubmissionStatus;
use Laraplate\ERP\Concerns\BelongsToCompany;
use Laraplate\ERP\Enums\ERPTables;
use Override;

/**
 * Tracks outbound e-invoice submission attempts per invoice and logical provider.
 *
 * @property int $id
 * @property int $company_id
 * @property int $invoice_id
 * @property string $provider_code Logical gateway id, e.g. sdi, peppol
 * @property string|null $external_id Id returned by the provider
 * @property EInvoiceSubmissionStatus $status
 * @property string|null $last_payload_path Optional storage path for last outbound artifact
 * @property \Carbon\CarbonImmutable|null $submitted_at
 * @property \Carbon\CarbonImmutable $created_at
 * @property \Carbon\CarbonImmutable $updated_at
 * @property \Carbon\CarbonImmutable|null $deleted_at
 * @property bool|null $is_deleted Whether the entity is deleted
 * @property array<array-key, mixed>|null $response_payload Last provider response snapshot
 */
final class EInvoiceSubmission extends Model
{
    use BelongsToCompany;

    /**
     * @var string
     */
    #[Override]
    protected $table = ERPTables::EInvoiceSubmissions->value;

    /**
     * The attributes that are mass assignable.
     */
    #[Override]
    protected $fillable = [
        'company_id',
        'invoice_id',
        'provider_code',
        'external_id',
        'status',
        'last_payload_path',
        'submitted_at',
        'response_payload',
    ];

    /**
     * @return BelongsTo<Invoice, $this>
     */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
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
            'provider_code' => ['required', 'string', 'max:64'],
            'external_id' => ['nullable', 'string', 'max:191'],
            'status' => ['required', 'string', EInvoiceSubmissionStatus::validationRule()],
            'last_payload_path' => ['nullable', 'string'],
            'submitted_at' => ['nullable', 'date'],
            'response_payload' => ['nullable', 'json'],
        ]);

        $rules['update'] = array_merge($rules['update'], [
            'invoice_id' => ['sometimes', 'integer', 'exists:' . ERPTables::Invoices->value . ',id'],
            'provider_code' => ['sometimes', 'string', 'max:64'],
            'external_id' => ['nullable', 'string', 'max:191'],
            'status' => ['sometimes', 'string', EInvoiceSubmissionStatus::validationRule()],
            'last_payload_path' => ['nullable', 'string'],
            'submitted_at' => ['nullable', 'date'],
            'response_payload' => ['nullable', 'json'],
        ]);

        return $rules;
    }

    protected function casts(): array
    {
        return [
            'status' => EInvoiceSubmissionStatus::class,
            'submitted_at' => 'immutable_datetime',
            'response_payload' => 'array',
        ];
    }

    protected function shouldVersioning(): bool
    {
        return false;
    }
}
