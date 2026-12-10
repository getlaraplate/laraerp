<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Modules\ERP\Enums\ERPTables;

return new class extends Migration
{
    public function up(): void
    {
        foreach ($this->indexes() as $name => $definition) {
            if (Schema::hasIndex($definition['table'], $name)) {
                continue;
            }

            Schema::table($definition['table'], static function (Blueprint $table) use ($definition, $name): void {
                $table->index($definition['columns'], $name);
            });
        }
    }

    public function down(): void
    {
        foreach ($this->indexes() as $name => $definition) {
            if (! Schema::hasIndex($definition['table'], $name)) {
                continue;
            }

            Schema::table($definition['table'], static function (Blueprint $table) use ($name): void {
                $table->dropIndex($name);
            });
        }
    }

    /**
     * @return array<string, array{table: string, columns: list<string>}> index name => definition
     */
    private function indexes(): array
    {
        return [
            'erp_journal_entries_company_posted_at_idx' => [
                'table' => ERPTables::JournalEntries->value,
                'columns' => ['company_id', 'posted_at'],
            ],
            'erp_stock_cost_layers_fifo_idx' => [
                'table' => ERPTables::StockCostLayers->value,
                'columns' => ['company_id', 'item_id', 'warehouse_id', 'qty_remaining'],
            ],
            'erp_payments_company_dir_ccy_date_idx' => [
                'table' => ERPTables::Payments->value,
                'columns' => ['company_id', 'direction', 'currency_doc', 'payment_date'],
            ],
            'erp_e_invoice_submissions_provider_external_idx' => [
                'table' => ERPTables::EInvoiceSubmissions->value,
                'columns' => ['provider_code', 'external_id'],
            ],
            'erp_e_invoice_submissions_provider_status_idx' => [
                'table' => ERPTables::EInvoiceSubmissions->value,
                'columns' => ['provider_code', 'status'],
            ],
        ];
    }
};
