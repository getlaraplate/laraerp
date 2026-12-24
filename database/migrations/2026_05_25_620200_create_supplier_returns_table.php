<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Laraplate\Core\Helpers\MigrateUtils;
use Laraplate\ERP\Casts\ReturnStatus;
use Laraplate\ERP\Enums\ERPTables;
use Laraplate\ERP\Helpers\ERPMigrateUtils;

return new class extends Migration
{
    public function up(): void
    {
        $supplier_returns_table = ERPTables::SupplierReturns->value;

        Schema::create($supplier_returns_table, function (Blueprint $table) use ($supplier_returns_table): void {
            $table->id();
            ERPMigrateUtils::companyForeign($table);
            $table->foreignId('party_id')->constrained(ERPTables::Parties->value, 'id', "{$supplier_returns_table}_party_id_FK")->restrictOnDelete();
            MigrateUtils::prefixIndex($table, 'party_id');
            $table->foreignId('purchase_order_id')->nullable()->constrained(ERPTables::PurchaseOrders->value, 'id', "{$supplier_returns_table}_purchase_order_id_FK")->nullOnDelete();
            MigrateUtils::prefixIndex($table, 'purchase_order_id');
            $table->foreignId('debit_note_invoice_id')->nullable()->constrained(ERPTables::Invoices->value, 'id', "{$supplier_returns_table}_debit_note_invoice_id_FK")->nullOnDelete();
            MigrateUtils::prefixIndex($table, 'debit_note_invoice_id');
            $table->foreignId('delivery_note_id')->nullable()->constrained(ERPTables::DeliveryNotes->value, 'id', "{$supplier_returns_table}_delivery_note_id_FK")->nullOnDelete();
            MigrateUtils::prefixIndex($table, 'delivery_note_id');
            $table->string('reference', 64)->nullable();
            $table->enum('status', array_map(static fn (ReturnStatus $status): string => $status->value, ReturnStatus::cases()))->default(ReturnStatus::Draft->value);
            $table->timestamp('processed_at')->nullable();
            $table->text('notes')->nullable();

            MigrateUtils::timestamps($table, hasCreateUpdate: true, hasSoftDelete: true);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(ERPTables::SupplierReturns->value);
    }
};
