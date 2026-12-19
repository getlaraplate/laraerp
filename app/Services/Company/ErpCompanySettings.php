<?php

declare(strict_types=1);

namespace Laraplate\ERP\Services\Company;

use Laraplate\Core\Casts\SettingTypeEnum;
use Laraplate\Core\Models\Setting;
use Laraplate\Core\Services\PerModelSettingResolver;
use Laraplate\ERP\Models\Company;

/**
 * Reads ERP settings with resolution order:
 * company JSON ({@see Company::$settings}) → global {@see Setting} row → code defaults.
 *
 * Keys use dot notation, e.g. `erp.three_way_match.price_tolerance_percent`.
 */
final class ErpCompanySettings
{
    public const string PRICE_TOLERANCE_PERCENT = 'erp.three_way_match.price_tolerance_percent';

    public const string QTY_TOLERANCE_PERCENT = 'erp.three_way_match.qty_tolerance_percent';

    public const string INVOICE_GENERATION_MODE = 'erp.invoice_generation_mode';

    public const string AUTO_CREATE_NOTES_ON_COMPLETE = 'erp.returns.auto_create_notes_on_complete';

    public const string INVOICE_GENERATION_MODE_EXPANDED = 'expanded';

    public const string INVOICE_GENERATION_MODE_COMPACT = 'compact';

    public const string GLOBAL_SETTINGS_GROUP = 'erp';

    public function __construct(
        private readonly PerModelSettingResolver $settings,
    ) {}

    /**
     * The global setting row is named without the module prefix: the module lives in its own column.
     */
    public static function settingName(string $key): string
    {
        return str_starts_with($key, 'erp.') ? mb_substr($key, 4) : $key;
    }

    /**
     * Default ERP settings seeded for new companies and backfilled when missing.
     *
     * @return array<string, mixed>
     */
    public static function defaultSettings(): array
    {
        return [
            'erp' => [
                'three_way_match' => [
                    'price_tolerance_percent' => 0,
                    'qty_tolerance_percent' => 0,
                ],
                'invoice_generation_mode' => self::INVOICE_GENERATION_MODE_EXPANDED,
                'returns' => [
                    'auto_create_notes_on_complete' => false,
                ],
            ],
        ];
    }

    /**
     * Global {@see Setting} rows (group {@see GLOBAL_SETTINGS_GROUP}) aligned with {@see defaultSettings()}.
     *
     * Every row carries the same column set (`encrypted`, `choices` included even when null):
     * {@see \Laraplate\Core\Seeding\SeedReconciler} batches these rows into a single `upsert()`,
     * which requires a uniform column set across the whole batch.
     *
     * @return list<array{name: string, value: mixed, encrypted: bool, choices: ?list<string>, type: SettingTypeEnum, group_name: string, description: string}>
     */
    public static function globalSettingDefinitions(): array
    {
        return [
            [
                'name' => self::settingName(self::PRICE_TOLERANCE_PERCENT),
                'value' => 0,
                'encrypted' => false,
                'choices' => null,
                'type' => SettingTypeEnum::Float,
                'group_name' => self::GLOBAL_SETTINGS_GROUP,
                'description' => 'Three-way match price tolerance (percent)',
            ],
            [
                'name' => self::settingName(self::QTY_TOLERANCE_PERCENT),
                'value' => 0,
                'encrypted' => false,
                'choices' => null,
                'type' => SettingTypeEnum::Float,
                'group_name' => self::GLOBAL_SETTINGS_GROUP,
                'description' => 'Three-way match quantity tolerance (percent)',
            ],
            [
                'name' => self::settingName(self::INVOICE_GENERATION_MODE),
                'value' => self::INVOICE_GENERATION_MODE_EXPANDED,
                'encrypted' => false,
                'choices' => [self::INVOICE_GENERATION_MODE_EXPANDED, self::INVOICE_GENERATION_MODE_COMPACT],
                'type' => SettingTypeEnum::String,
                'group_name' => self::GLOBAL_SETTINGS_GROUP,
                'description' => 'Invoice line generation mode (expanded or compact)',
            ],
            [
                'name' => self::settingName(self::AUTO_CREATE_NOTES_ON_COMPLETE),
                'value' => false,
                'encrypted' => false,
                'choices' => null,
                'type' => SettingTypeEnum::Boolean,
                'group_name' => self::GLOBAL_SETTINGS_GROUP,
                'description' => 'Automatically create credit/debit note drafts when returns are completed',
            ],
        ];
    }

    /**
     * Merge {@see defaultSettings()} under existing company settings (existing values win).
     *
     * @return array<string, mixed>
     */
    public function mergeWithDefaults(Company $company): array
    {
        $current = is_array($company->settings) ? $company->settings : [];

        return array_replace_recursive(self::defaultSettings(), $current);
    }

    public function get(Company $company, string $key, mixed $default = null): mixed
    {
        $settings = $company->settings;

        if (is_array($settings)) {
            $company_value = data_get($settings, $key);

            if ($company_value !== null) {
                return $company_value;
            }
        }

        $global_value = $this->settings->value(self::settingName($key), null);

        if ($global_value !== null) {
            return $global_value;
        }

        $code_default = data_get(self::defaultSettings(), $key, $default);

        return $code_default ?? $default;
    }

    public function float(Company $company, string $key, float $default = 0.0): float
    {
        $value = $this->get($company, $key, $default);

        return is_numeric($value) ? (float) $value : $default;
    }

    public function priceTolerancePercent(Company $company): float
    {
        return $this->float($company, self::PRICE_TOLERANCE_PERCENT, 0.0);
    }

    public function qtyTolerancePercent(Company $company): float
    {
        return $this->float($company, self::QTY_TOLERANCE_PERCENT, 0.0);
    }

    public function invoiceGenerationMode(Company $company): string
    {
        $mode = $this->get($company, self::INVOICE_GENERATION_MODE, self::INVOICE_GENERATION_MODE_EXPANDED);

        return in_array($mode, [self::INVOICE_GENERATION_MODE_EXPANDED, self::INVOICE_GENERATION_MODE_COMPACT], true)
            ? (string) $mode
            : self::INVOICE_GENERATION_MODE_EXPANDED;
    }

    public function autoCreateNotesOnComplete(Company $company): bool
    {
        return (bool) $this->get($company, self::AUTO_CREATE_NOTES_ON_COMPLETE, false);
    }
}
