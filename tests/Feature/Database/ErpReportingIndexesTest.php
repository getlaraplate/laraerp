<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Laraplate\ERP\Enums\ERPTables;

uses(RefreshDatabase::class);

dataset('erp_reporting_indexes', [
    'journal entries by company and posting date' => [ERPTables::JournalEntries->value, 'erp_journal_entries_company_posted_at_idx', ['company_id', 'posted_at']],
    'stock cost layers by company, item, warehouse and remaining qty' => [ERPTables::StockCostLayers->value, 'erp_stock_cost_layers_fifo_idx', ['company_id', 'item_id', 'warehouse_id', 'qty_remaining']],
    'payments by company, direction, currency and date' => [ERPTables::Payments->value, 'erp_payments_company_dir_ccy_date_idx', ['company_id', 'direction', 'currency_doc', 'payment_date']],
    'e-invoice submissions by provider and external id' => [ERPTables::EInvoiceSubmissions->value, 'erp_e_invoice_submissions_provider_external_idx', ['provider_code', 'external_id']],
    'e-invoice submissions by provider and status' => [ERPTables::EInvoiceSubmissions->value, 'erp_e_invoice_submissions_provider_status_idx', ['provider_code', 'status']],
]);

it('creates the reporting index', function (string $table, string $index, array $columns): void {
    expect(Schema::hasIndex($table, $index))->toBeTrue();

    $indexed_columns = array_map(
        static fn (array $definition): array => $definition['columns'],
        Schema::getIndexes($table),
    );

    expect($indexed_columns)->toContain($columns);
})->with('erp_reporting_indexes');
