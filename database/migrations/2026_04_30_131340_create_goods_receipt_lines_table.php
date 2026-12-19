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
        $goods_receipt_lines_table = ERPTables::GoodsReceiptLines->value;
        Schema::create($goods_receipt_lines_table, function (Blueprint $table) use ($goods_receipt_lines_table): void {
            $table->id();
            ERPMigrateUtils::companyForeign($table);
            $table->foreignId('goods_receipt_id')
                ->constrained(ERPTables::GoodsReceipts->value, 'id', "{$goods_receipt_lines_table}_goods_receipt_id_FK")
                ->cascadeOnDelete();
            $table->foreignId('item_id')
                ->constrained(ERPTables::Items->value, 'id', "{$goods_receipt_lines_table}_item_id_FK")
                ->restrictOnDelete();
            MigrateUtils::prefixIndex($table, 'item_id');
            $table->foreignId('warehouse_id')
                ->constrained(ERPTables::Warehouses->value, 'id', "{$goods_receipt_lines_table}_warehouse_id_FK")
                ->restrictOnDelete();
            MigrateUtils::prefixIndex($table, 'warehouse_id');
            $table->decimal('quantity', 15, 4);
            $table->decimal('qty_returned', 15, 4)->default(0);
            $table->decimal('unit_cost', 15, 4);
            $table->foreignId('purchase_order_line_id')
                ->nullable()
                ->constrained(ERPTables::PurchaseOrderLines->value, 'id', "{$goods_receipt_lines_table}_purchase_order_line_id_FK")
                ->nullOnDelete();
            MigrateUtils::prefixIndex($table, 'purchase_order_line_id');

            MigrateUtils::timestamps($table, hasCreateUpdate: true, hasSoftDelete: true, hasLocks: false);

            $table->index(['goods_receipt_id'], "{$goods_receipt_lines_table}_goods_receipt_id_idx");
            $table->index(
                ['company_id', 'item_id', 'warehouse_id'],
                "{$goods_receipt_lines_table}_company_item_wh_idx",
            );
        });

        ERPMigrateUtils::positiveCheck($goods_receipt_lines_table, 'grl_qty_pos_ck', 'quantity');
        ERPMigrateUtils::nonNegativeCheck($goods_receipt_lines_table, 'grl_qret_nn_ck', 'qty_returned');
        ERPMigrateUtils::nonNegativeCheck($goods_receipt_lines_table, 'grl_uc_nn_ck', 'unit_cost');
    }

    public function down(): void
    {
        Schema::dropIfExists(ERPTables::GoodsReceiptLines->value);
    }
};
