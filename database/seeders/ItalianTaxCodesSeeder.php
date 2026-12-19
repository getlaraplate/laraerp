<?php

declare(strict_types=1);

namespace Laraplate\ERP\Database\Seeders;

use Laraplate\Core\Overrides\Seeder;
use Laraplate\Core\Seeding\Contracts\DeclaresSeedDependencies;
use Laraplate\ERP\Casts\TaxKind;
use Laraplate\ERP\Models\Company;
use Laraplate\ERP\Models\TaxCode;
use Laraplate\ERP\Support\ConnectionScopedModels;
use Override;

/**
 * Dev / default Italian VAT and sample withholding rows for a {@see Company}.
 *
 * Rate changes must add **new** {@see TaxCode} rows; never mutate historical codes.
 */
final class ItalianTaxCodesSeeder extends Seeder implements DeclaresSeedDependencies
{
    /**
     * @var list<array{code: string, kind: TaxKind, rate: string, label: string}>
     */
    private const array ROWS = [
        ['code' => 'IT_VAT_22', 'kind' => TaxKind::Vat, 'rate' => '22.0000', 'label' => 'IVA 22%'],
        ['code' => 'IT_VAT_10', 'kind' => TaxKind::Vat, 'rate' => '10.0000', 'label' => 'IVA 10%'],
        ['code' => 'IT_VAT_4', 'kind' => TaxKind::Vat, 'rate' => '4.0000', 'label' => 'IVA 4%'],
        ['code' => 'IT_VAT_0', 'kind' => TaxKind::Vat, 'rate' => '0.0000', 'label' => 'IVA 0% / esente'],
        ['code' => 'IT_WH_SAMPLE_23', 'kind' => TaxKind::Withholding, 'rate' => '23.0000', 'label' => 'Sample withholding 23% on gross (illustrative)'],
    ];

    /**
     * Ordering relative to {@see ERPDatabaseSeeder} used to only hold because `E` sorts before
     * `I` in the graph's deterministic tie-break — this seeder's own `run()` looks up the default
     * company created by `ERPDatabaseSeeder::ensureDefaultCompany()`, so the edge must be explicit.
     *
     * @return list<class-string>
     */
    #[Override]
    public static function dependsOn(): array
    {
        return [ERPDatabaseSeeder::class];
    }

    public function run(): void
    {
        $tax_code_model = new TaxCode;

        if (! $tax_code_model->getConnection()->getSchemaBuilder()->hasTable($tax_code_model->getTable())) {
            $this->command?->warn('ItalianTaxCodesSeeder skipped: tax_codes table is missing.');

            return;
        }

        $company = (new Company)->newQuery()->withoutGlobalScopes()->where('is_default', true)->orderBy('id')->first();

        if (! $company instanceof Company) {
            $this->command?->warn('ItalianTaxCodesSeeder skipped: no default company.');

            return;
        }

        $this->seedForCompany($company);
    }

    public function seedForCompany(Company $company): void
    {
        $this->logOperation(TaxCode::class);

        $effective = '2000-01-01';
        $tax_codes = ConnectionScopedModels::for($company)->query(TaxCode::class)->withoutGlobalScopes();
        $created = 0;

        foreach (self::ROWS as $row) {
            $tax_code = (clone $tax_codes)->firstOrCreate(
                [
                    'company_id' => $company->id,
                    'code' => $row['code'],
                ],
                [
                    'kind' => $row['kind'],
                    'country' => 'IT',
                    'rate' => $row['rate'],
                    'label' => $row['label'],
                    'is_active' => true,
                    'effective_from' => $effective,
                    'replaced_by_tax_code_id' => null,
                    'meta' => null,
                ],
            );

            if ($tax_code->wasRecentlyCreated) {
                $created++;
            }
        }

        $this->logOutcome($created, 0, count(self::ROWS) - $created);
    }
}
