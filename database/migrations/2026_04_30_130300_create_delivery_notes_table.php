<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Laraplate\Core\Helpers\MigrateUtils;
use Laraplate\ERP\Casts\DeliveryNoteDirection;
use Laraplate\ERP\Enums\ERPTables;
use Laraplate\ERP\Helpers\ERPMigrateUtils;

return new class extends Migration
{
    public function up(): void
    {
        $delivery_notes_table = ERPTables::DeliveryNotes->value;
        Schema::create($delivery_notes_table, function (Blueprint $table) use ($delivery_notes_table): void {
            $table->id();
            ERPMigrateUtils::companyForeign($table);
            $table->foreignId('sales_order_id')
                ->nullable()
                ->constrained(ERPTables::SalesOrders->value, 'id', "{$delivery_notes_table}_sales_order_id_FK")
                ->nullOnDelete();
            MigrateUtils::prefixIndex($table, 'sales_order_id');
            $table->enum('direction', DeliveryNoteDirection::values())
                ->default(DeliveryNoteDirection::Outbound->value)
                ->index("{$delivery_notes_table}_direction_IDX");
            $table->string('reference', 64)->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('posted_at')->nullable();
            $table->timestamp('inventory_posted_at')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('cogs_journal_entry_id')
                ->nullable()
                ->constrained(ERPTables::JournalEntries->value, 'id', "{$delivery_notes_table}_cogs_journal_entry_id_FK")
                ->nullOnDelete();
            MigrateUtils::prefixIndex($table, 'cogs_journal_entry_id');

            MigrateUtils::timestamps(
                $table,
                hasCreateUpdate: true,
                hasSoftDelete: true,
                hasLocks: true,
                hasValidity: true,
                isValidityRequired: false,
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(ERPTables::DeliveryNotes->value);
    }
};
