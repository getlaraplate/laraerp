<?php

declare(strict_types=1);

namespace Laraplate\ERP\Database\Seeders;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Laraplate\Core\Authorization\PermissionManifest;
use Laraplate\Core\Models\Permission;
use Laraplate\Core\Models\Setting;
use Laraplate\Core\Overrides\Seeder;
use Laraplate\Core\Seeding\SeedReconciler;
use Laraplate\Core\Services\PresetVersioningService;
use Laraplate\ERP\Casts\EntityType;
use Laraplate\ERP\Models\Account;
use Laraplate\ERP\Models\Company;
use Laraplate\ERP\Models\Entity;
use Laraplate\ERP\Models\FiscalYear;
use Laraplate\ERP\Models\Pivot\Presettable;
use Laraplate\ERP\Models\Preset;
use Laraplate\ERP\Models\TaxCode;
use Laraplate\ERP\Services\Accounting\ChartOfAccountsInstaller;
use Laraplate\ERP\Services\Accounting\FiscalCalendarInstaller;
use Laraplate\ERP\Services\Company\ErpCompanySettings;
use Laraplate\ERP\Support\ConnectionScopedTransaction;
use Spatie\Permission\PermissionRegistrar;

/**
 * Bootstraps the ERP module: default company (tenant), Activity
 * entity, Italian chart of accounts, calendar fiscal year (via FiscalCalendarInstaller),
 * and default Italian tax codes. The activity taxonomy tree is
 * seeded by dev fixtures ({@see DevERPTaxonomySeeder}).
 */
final class ERPDatabaseSeeder extends Seeder
{
    /**
     * @var Collection<string, Entity>
     */
    private Collection $entities;

    public function run(): void
    {
        /** @var Company|null $company */
        $company = null;

        $company_model = new Company;
        $entity_model = new Entity;
        $preset_model = new Preset;
        $presettable_model = new Presettable;
        $account_model = new Account;
        $fiscal_year_model = new FiscalYear;
        $tax_code_model = new TaxCode;
        $setting_model = new Setting;
        $permission_model = new Permission;

        if ($company_model->getConnection()->getSchemaBuilder()->hasTable($company_model->getTable())) {
            Model::unguarded(function () use (&$company): void {
                $company = $this->ensureDefaultCompany();
            });
        }

        if (! $entity_model->getConnection()->getSchemaBuilder()->hasTable($entity_model->getTable())
            || ! $preset_model->getConnection()->getSchemaBuilder()->hasTable($preset_model->getTable())
            || ! $presettable_model->getConnection()->getSchemaBuilder()->hasTable($presettable_model->getTable())) {
            $this->command?->warn('Skipping ERP entity bootstrap: prerequisite Core tables (entities/presets/presettables) are missing.');
        } else {
            Model::unguarded(function (): void {
                $this->defaultEntities();
            });
        }

        if ($company instanceof Company && $account_model->getConnection()->getSchemaBuilder()->hasTable($account_model->getTable())) {
            Model::unguarded(function () use ($company): void {
                resolve(ChartOfAccountsInstaller::class)->installWhenEmpty($company);
            });
        }

        if ($company instanceof Company && $fiscal_year_model->getConnection()->getSchemaBuilder()->hasTable($fiscal_year_model->getTable())) {
            Model::unguarded(function () use ($company): void {
                resolve(FiscalCalendarInstaller::class)->ensureCalendarYear($company, (int) now()->year);
            });
        }

        if ($company instanceof Company && $tax_code_model->getConnection()->getSchemaBuilder()->hasTable($tax_code_model->getTable())) {
            Model::unguarded(function () use ($company): void {
                resolve(ItalianTaxCodesSeeder::class)->seedForCompany($company);
            });
        }

        if ($setting_model->getConnection()->getSchemaBuilder()->hasTable($setting_model->getTable())) {
            Model::unguarded(function (): void {
                $this->ensureGlobalErpSettings();
            });
        }

        if ($permission_model->getConnection()->getSchemaBuilder()->hasTable($permission_model->getTable())) {
            Model::unguarded(function (): void {
                $this->ensureDomainPermissions();
            });
        }
    }

    private function ensureDefaultCompany(): Company
    {
        $this->logOperation(Company::class);

        $existing = (new Company)->newQuery()->withoutGlobalScopes()->where('is_default', true)->orderBy('id')->first();

        if ($existing instanceof Company) {
            $realigned = $this->ensureCompanySettings($existing) ? 1 : 0;
            $this->logOutcome(0, $realigned, 1 - $realigned);

            return $existing;
        }

        /** @var Company $company */
        $company = $this->create(Company::class, [
            'slug' => 'default',
            'name' => 'Default company',
            'legal_name' => null,
            'tax_id' => null,
            'fiscal_country' => 'IT',
            'default_currency' => 'EUR',
            'is_default' => true,
        ]);
        $company->settings = ErpCompanySettings::defaultSettings();
        $company->save();

        $this->logOutcome(1);

        return $company;
    }

    private function ensureGlobalErpSettings(): void
    {
        $this->logOperation(Setting::class);

        $this->logReconciliation(app(SeedReconciler::class)->reconcile(
            self::internalSettingsDefinition('ERP', ErpCompanySettings::globalSettingDefinitions()),
        ));
    }

    /**
     * Fill the settings a newer release added to the company, keeping the values it has.
     * Returns whether the company changed.
     */
    private function ensureCompanySettings(Company $company): bool
    {
        $erp_company_settings = resolve(ErpCompanySettings::class);
        $merged = $erp_company_settings->mergeWithDefaults($company);

        if ($company->settings === $merged) {
            return false;
        }

        $company->settings = $merged;
        $company->save();

        return true;
    }

    private function defaultEntities(): void
    {
        $this->logOperation(Entity::class);

        $entity_model = new Entity;
        $preset_model = new Preset;
        ConnectionScopedTransaction::connection($entity_model, $preset_model);
        $this->entities = $entity_model->newQuery()->withoutGlobalScopes()->get()->keyBy('name');

        $entity_model->getConnection()->transaction(function (): void {
            $created = 0;
            $entities = [
                [
                    'name' => 'activity',
                    'type' => EntityType::Activities,
                    'preset' => 'standard',
                ],
            ];

            foreach ($entities as $entity) {
                if ($this->entities->has($entity['name'])) {
                    continue;
                }

                /** @var Entity $new_entity */
                $new_entity = $this->create(Entity::class, [
                    'name' => $entity['name'],
                    'type' => $entity['type'],
                ]);
                $this->entities->put($entity['name'], $new_entity);

                /** @var Preset $preset */
                $preset = $this->create(Preset::class, [
                    'name' => $entity['preset'],
                    'entity_id' => $new_entity->id,
                ]);

                resolve(PresetVersioningService::class)->createVersion($preset);

                $created++;
            }

            $this->logOutcome($created, 0, count($entities) - $created);
        });
    }

    /**
     * Materializes this module's slice of the permission manifest.
     *
     * `permission:refresh` creates the same names from the same declaration and
     * runs before every module seeder in the graph; this keeps a module seeded in
     * isolation (as the test suites do) self-sufficient.
     */
    private function ensureDomainPermissions(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $permission_model = new Permission;
        $this->logOperation(Permission::class);

        $permission_names = app(PermissionManifest::class)->namesFor('ERP');
        $created = 0;

        foreach ($permission_names as $permission_name) {
            if ($permission_model->newQuery()->firstOrCreate(['name' => $permission_name])->wasRecentlyCreated) {
                $created++;
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->logOutcome($created, 0, count($permission_names) - $created);
    }
}
