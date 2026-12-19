<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Laraplate\Core\Casts\SettingTypeEnum;
use Laraplate\Core\Models\Setting;
use Laraplate\Core\Services\PerModelSettingResolver;
use Laraplate\Core\Services\SettingsCacheCoordinator;
use Laraplate\ERP\Models\Company;
use Laraplate\ERP\Services\Company\ErpCompanySettings;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    app(SettingsCacheCoordinator::class)->flushAll();
});

it('exposes conservative default erp settings', function (): void {
    $defaults = ErpCompanySettings::defaultSettings();

    expect($defaults)->toHaveKey('erp')
        ->and(data_get($defaults, ErpCompanySettings::PRICE_TOLERANCE_PERCENT))->toBe(0)
        ->and(data_get($defaults, ErpCompanySettings::QTY_TOLERANCE_PERCENT))->toBe(0)
        ->and(data_get($defaults, ErpCompanySettings::INVOICE_GENERATION_MODE))
        ->toBe(ErpCompanySettings::INVOICE_GENERATION_MODE_EXPANDED)
        ->and(data_get($defaults, ErpCompanySettings::AUTO_CREATE_NOTES_ON_COMPLETE))->toBeFalse();
});

it('merges defaults without overwriting existing company values', function (): void {
    $company = Company::factory()->create(['slug' => 'settings-merge', 'name' => 'Settings Merge']);
    $company->settings = [
        'erp' => [
            'three_way_match' => [
                'price_tolerance_percent' => 3,
            ],
        ],
    ];
    $company->save();

    $service = app(ErpCompanySettings::class);
    $merged = $service->mergeWithDefaults($company);

    expect(data_get($merged, ErpCompanySettings::PRICE_TOLERANCE_PERCENT))->toBe(3)
        ->and(data_get($merged, ErpCompanySettings::QTY_TOLERANCE_PERCENT))->toBe(0)
        ->and(data_get($merged, ErpCompanySettings::INVOICE_GENERATION_MODE))
        ->toBe(ErpCompanySettings::INVOICE_GENERATION_MODE_EXPANDED);
});

it('reads three-way match tolerances from company settings json', function (): void {
    $company = Company::factory()->create(['slug' => 'settings-co', 'name' => 'Settings Co']);
    $company->settings = [
        'erp' => [
            'three_way_match' => [
                'price_tolerance_percent' => 5.5,
                'qty_tolerance_percent' => 2.0,
            ],
        ],
    ];
    $company->save();

    $service = app(ErpCompanySettings::class);

    expect($service->priceTolerancePercent($company))->toBe(5.5)
        ->and($service->qtyTolerancePercent($company))->toBe(2.0);
});

it('falls back to global setting rows when company json omits the key', function (): void {
    Setting::factory()->persistedWithoutApprovalCapture()->create([
        'name' => ErpCompanySettings::settingName(ErpCompanySettings::PRICE_TOLERANCE_PERCENT),
        'value' => 4.5,
        'type' => SettingTypeEnum::Float,
        'group_name' => ErpCompanySettings::GLOBAL_SETTINGS_GROUP,
        'description' => 'test',
    ]);

    app(PerModelSettingResolver::class)->flush();

    $company = Company::factory()->create(['slug' => 'settings-global', 'name' => 'Settings Global']);

    $service = app(ErpCompanySettings::class);

    expect($service->priceTolerancePercent($company))->toBe(4.5);
});

it('defaults three-way match tolerances to zero when settings are missing', function (): void {
    $company = Company::factory()->create(['slug' => 'settings-default', 'name' => 'Settings Default']);

    $service = app(ErpCompanySettings::class);

    expect($service->priceTolerancePercent($company))->toBe(0.0)
        ->and($service->qtyTolerancePercent($company))->toBe(0.0);
});

it('reads invoice generation mode from company settings', function (): void {
    $company = Company::factory()->create(['slug' => 'settings-mode', 'name' => 'Settings Mode']);
    $company->settings = [
        'erp' => [
            'invoice_generation_mode' => ErpCompanySettings::INVOICE_GENERATION_MODE_COMPACT,
        ],
    ];
    $company->save();

    expect(app(ErpCompanySettings::class)->invoiceGenerationMode($company))
        ->toBe(ErpCompanySettings::INVOICE_GENERATION_MODE_COMPACT);
});

it('falls back to expanded invoice generation mode for invalid values', function (): void {
    $company = Company::factory()->create(['slug' => 'settings-mode-invalid', 'name' => 'Settings Mode Invalid']);
    $company->settings = [
        'erp' => [
            'invoice_generation_mode' => 'unsupported',
        ],
    ];
    $company->save();

    expect(app(ErpCompanySettings::class)->invoiceGenerationMode($company))
        ->toBe(ErpCompanySettings::INVOICE_GENERATION_MODE_EXPANDED);
});

it('reads return auto note creation from company settings', function (): void {
    $company = Company::factory()->create(['slug' => 'settings-return-notes', 'name' => 'Settings Return Notes']);
    $company->settings = [
        'erp' => [
            'returns' => [
                'auto_create_notes_on_complete' => true,
            ],
        ],
    ];
    $company->save();

    expect(app(ErpCompanySettings::class)->autoCreateNotesOnComplete($company))->toBeTrue();
});

it('keeps company-backed settings selectable where appropriate, with names within the Setting limit', function (): void {
    $definitions = collect(ErpCompanySettings::globalSettingDefinitions())->keyBy('name');

    expect($definitions->get(ErpCompanySettings::settingName(ErpCompanySettings::INVOICE_GENERATION_MODE))['choices'])
        ->toBe([
            ErpCompanySettings::INVOICE_GENERATION_MODE_EXPANDED,
            ErpCompanySettings::INVOICE_GENERATION_MODE_COMPACT,
        ]);

    foreach ($definitions->keys() as $name) {
        expect(mb_strlen((string) $name))->toBeLessThanOrEqual(255);
    }
});
