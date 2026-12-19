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
        $purchase_order_lines_table = ERPTables::PurchaseOrderLines->value;
        Schema::create($purchase_order_lines_table, function (Blueprint $table) use ($purchase_order_lines_table): void {
            $table->id();
            $table->foreignId('purchase_order_id')
                ->constrained(ERPTables::PurchaseOrders->value, 'id', "{$purchase_order_lines_table}_purchase_order_id_FK")
                ->cascadeOnDelete();
            MigrateUtils::prefixIndex($table, 'purchase_order_id');
            $table->foreignId('item_id')
                ->nullable()
                ->constrained(ERPTables::Items->value, 'id', "{$purchase_order_lines_table}_item_id_FK")
                ->nullOnDelete();
            MigrateUtils::prefixIndex($table, 'item_id');
            $table->string('name');
            $table->decimal('qty_ordered', 15, 4)->default(1);
            $table->decimal('qty_received', 15, 4)->default(0);
            $table->decimal('qty_returned', 15, 4)->default(0);
            $table->decimal('unit_price', 15, 4)->nullable();

            MigrateUtils::timestamps($table, hasCreateUpdate: true, hasSoftDelete: true, hasLocks: false);
        });

        ERPMigrateUtils::positiveCheck($purchase_order_lines_table, 'pol_qo_pos_ck', 'qty_ordered');
        ERPMigrateUtils::nonNegativeCheck($purchase_order_lines_table, 'pol_qrec_nn_ck', 'qty_received');
        ERPMigrateUtils::nonNegativeCheck($purchase_order_lines_table, 'pol_qret_nn_ck', 'qty_returned');
    }

    public function down(): void
    {
        Schema::dropIfExists(ERPTables::PurchaseOrderLines->value);
    }
};
