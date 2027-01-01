<?php

declare(strict_types=1);

namespace Laraplate\ERP\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Laraplate\Core\Overrides\Model;
use Laraplate\ERP\Casts\DocumentType;
use Laraplate\ERP\Concerns\BelongsToCompany;
use Laraplate\ERP\Enums\ERPTables;
use Override;

/**
 * Per-company document number sequence state (increments under row lock).
 *
 * @property int $id
 * @property int $company_id
 * @property DocumentType $document_type Which document stream this row advances
 * @property int $fiscal_year Calendar/fiscal year bucket; 0 = not reset by fiscal year (e.g. operational quotes)
 * @property int $last_number
 * @property bool $gap_allowed When true, holes in the numeric sequence may exist by policy
 * @property string $prefix Prepended to the formatted number
 * @property int $padding Zero-padding width for the numeric segment
 * @property string|null $format_pattern Optional template; tokens: {prefix},{suffix},{number},{YYYY}; null = built-in fiscal layout
 * @property string $suffix Trailing segment inserted by {suffix} or default layout
 * @property \Carbon\CarbonImmutable $created_at
 * @property \Carbon\CarbonImmutable $updated_at
 * @property \Carbon\CarbonImmutable|null $deleted_at
 * @property bool|null $is_deleted Whether the entity is deleted
 */
final class DocumentSequence extends Model
{
    use BelongsToCompany;

    /**
     * @var string
     */
    #[Override]
    protected $table = ERPTables::DocumentSequences->value;

    /**
     * The attributes that are mass assignable.
     */
    #[Override]
    protected $fillable = [
        'company_id',
        'document_type',
        'fiscal_year',
        'last_number',
        'gap_allowed',
        'prefix',
        'padding',
        'format_pattern',
        'suffix',
    ];

    /**
     * @return array<string, mixed>
     */
    #[Override]
    public function getRules(): array
    {
        $rules = parent::getRules();
        $rules['create'] = array_merge($rules['create'], [
            'company_id' => ['required', 'integer', 'exists:' . ERPTables::Companies->value . ',id'],
            'document_type' => ['required', 'string', DocumentType::validationRule()],
            'fiscal_year' => ['required', 'integer', 'min:0', 'max:2100'],
            'last_number' => ['required', 'integer', 'min:0'],
            'gap_allowed' => ['sometimes', 'boolean'],
            'prefix' => ['sometimes', 'nullable', 'string', 'max:32'],
            'padding' => ['sometimes', 'integer', 'min:1', 'max:12'],
            'format_pattern' => ['nullable', 'string', 'max:255'],
            'suffix' => ['sometimes', 'nullable', 'string', 'max:32'],
        ]);
        $rules['update'] = array_merge($rules['update'], [
            'document_type' => ['sometimes', 'string', DocumentType::validationRule()],
            'fiscal_year' => ['sometimes', 'integer', 'min:0', 'max:2100'],
            'gap_allowed' => ['sometimes', 'boolean'],
            'prefix' => ['sometimes', 'nullable', 'string', 'max:32'],
            'padding' => ['sometimes', 'integer', 'min:1', 'max:12'],
            'format_pattern' => ['nullable', 'string', 'max:255'],
            'suffix' => ['sometimes', 'nullable', 'string', 'max:32'],
        ]);

        return $rules;
    }

    /**
     * An empty field of a form or of a request arrives as null, and the column takes an empty string.
     *
     * @return Attribute<string, string|null>
     */
    protected function prefix(): Attribute
    {
        return Attribute::set(static fn (?string $value): string => $value ?? '');
    }

    /**
     * @return Attribute<string, string|null>
     */
    protected function suffix(): Attribute
    {
        return Attribute::set(static fn (?string $value): string => $value ?? '');
    }

    protected function casts(): array
    {
        return [
            'document_type' => DocumentType::class,
            'fiscal_year' => 'integer',
            'last_number' => 'integer',
            'gap_allowed' => 'boolean',
            'padding' => 'integer',
        ];
    }
}
