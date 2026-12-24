<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Laraplate\Core\Helpers\MigrateUtils;
use Laraplate\ERP\Casts\StockMovementDirection;
use Laraplate\ERP\Enums\ERPTables;
use Laraplate\ERP\Helpers\ERPMigrateUtils;

return new class extends Migration
{
    public function up(): void
    {
        $stock_movements_table = ERPTables::StockMovements->value;
        Schema::create($stock_movements_table, function (Blueprint $table) use ($stock_movements_table): void {
            $table->id();
            ERPMigrateUtils::companyForeign($table);
            $table->foreignId('item_id')
                ->constrained(ERPTables::Items->value, 'id', "{$stock_movements_table}_item_id_FK")
                ->restrictOnDelete();
            MigrateUtils::prefixIndex($table, 'item_id');
            $table->foreignId('warehouse_id')
                ->constrained(ERPTables::Warehouses->value, 'id', "{$stock_movements_table}_warehouse_id_FK")
                ->restrictOnDelete();
            MigrateUtils::prefixIndex($table, 'warehouse_id');
            $table->enum('direction', StockMovementDirection::values())->index("{$stock_movements_table}_direction_IDX");
            $table->decimal('quantity', 15, 4)->comment('Always positive; sign implied by direction');
            $table->decimal('unit_cost', 15, 4)->nullable()->comment('Document or computed unit cost for this movement');
            $table->string('source_type')->nullable();
            $table->unsignedBigInteger('source_id')->nullable();

            MigrateUtils::timestamps($table, hasCreateUpdate: true, hasSoftDelete: true);

            $table->index(['company_id', 'item_id', 'warehouse_id'], "{$stock_movements_table}_company_item_wh_idx");
            $table->index(['source_type', 'source_id'], "{$stock_movements_table}_source_idx");
        });

        ERPMigrateUtils::positiveCheck($stock_movements_table, 'sm_qty_pos_ck', 'quantity');
        ERPMigrateUtils::nullableNonNegativeCheck($stock_movements_table, 'sm_uc_nn_ck', 'unit_cost');
    }

    public function down(): void
    {
        Schema::dropIfExists(ERPTables::StockMovements->value);
    }
};
