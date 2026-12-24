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
        $journal_entries_table = ERPTables::JournalEntries->value;
        Schema::create($journal_entries_table, function (Blueprint $table) use ($journal_entries_table): void {
            $table->id();
            ERPMigrateUtils::companyForeign($table);
            $table->foreignId('fiscal_period_id')
                ->nullable()
                ->constrained(ERPTables::FiscalPeriods->value, 'id', "{$journal_entries_table}_fiscal_period_id_FK")
                ->restrictOnDelete();
            MigrateUtils::prefixIndex($table, 'fiscal_period_id');
            $table->timestamp('posted_at')->nullable()->comment('Null until posted; immutable after set');
            $table->unsignedBigInteger('posted_by')->nullable()->index()->comment('users.id when posted; no FK for module isolation');
            $table->nullableMorphs('reference', "{$journal_entries_table}_reference_idx");
            $table->text('description')->nullable();
            $table->foreignId('reverses_journal_entry_id')
                ->nullable()
                ->constrained($journal_entries_table, 'id', "{$journal_entries_table}_reverses_entry_id_FK")
                ->restrictOnDelete()
                ->comment('Set on reversal vouchers pointing at the original posted entry');
            MigrateUtils::prefixIndex($table, 'reverses_journal_entry_id');
            $table->text('reversal_reason')->nullable();

            MigrateUtils::timestamps(
                $table,
                hasCreateUpdate: true,
                hasSoftDelete: true,
            );

            $table->index(['company_id', 'posted_at'], "{$journal_entries_table}_company_posted_at_idx");
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(ERPTables::JournalEntries->value);
    }
};
