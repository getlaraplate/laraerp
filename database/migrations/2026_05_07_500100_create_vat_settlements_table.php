<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Laraplate\Core\Helpers\MigrateUtils;
use Laraplate\ERP\Enums\ERPTables;
use Laraplate\ERP\Helpers\ERPMigrateUtils;

return new class extends Migration
{
    public function up(): void
    {
        $vat_settlements_table = ERPTables::VatSettlements->value;
        Schema::create($vat_settlements_table, function (Blueprint $table) use ($vat_settlements_table): void {
            $table->id();
            ERPMigrateUtils::companyForeign($table);
            $table->foreignId('fiscal_period_id')
                ->constrained(ERPTables::FiscalPeriods->value, 'id', "{$vat_settlements_table}_fiscal_period_id_FK")
                ->restrictOnDelete();
            MigrateUtils::prefixIndex($table, 'fiscal_period_id');
            $table->decimal('vat_sales', 15, 4)->default(0);
            $table->decimal('vat_purchases', 15, 4)->default(0);
            $table->decimal('previous_credit', 15, 4)->default(0);
            $table->decimal('settlement_amount', 15, 4)->default(0);
            $table->string('status', 16)->default('draft');
            $table->timestamp('confirmed_at')->nullable();
            $table->foreignId('confirmed_by')->nullable();

            $table->unique(
                ['company_id', 'fiscal_period_id'],
                "{$vat_settlements_table}_period_unique",
            );

            MigrateUtils::timestamps(
                $table,
                hasCreateUpdate: true,
                hasSoftDelete: true,
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(ERPTables::VatSettlements->value);
    }
};
