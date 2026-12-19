<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Laraplate\Core\Helpers\MigrateUtils;
use Laraplate\ERP\Casts\PaymentDirection;
use Laraplate\ERP\Enums\ERPTables;
use Laraplate\ERP\Helpers\ERPMigrateUtils;

return new class extends Migration
{
    public function up(): void
    {
        $payments_table = ERPTables::Payments->value;
        Schema::create($payments_table, function (Blueprint $table) use ($payments_table): void {
            $table->id();
            ERPMigrateUtils::companyForeign($table);
            $table->foreignId('party_id')
                ->constrained(ERPTables::Parties->value, 'id', "{$payments_table}_party_id_FK")
                ->restrictOnDelete();
            MigrateUtils::prefixIndex($table, 'party_id');
            $table->enum('direction', array_map(
                static fn (PaymentDirection $d): string => $d->value,
                PaymentDirection::cases(),
            ));
            $table->date('payment_date');
            ERPMigrateUtils::moneyColumns($table);
            $table->string('reference', 64)->nullable();
            $table->foreignId('bank_account_id')
                ->nullable()
                ->constrained(ERPTables::BankAccounts->value, 'id', "{$payments_table}_bank_account_id_FK")
                ->nullOnDelete();
            MigrateUtils::prefixIndex($table, 'bank_account_id');
            $table->foreignId('journal_entry_id')
                ->nullable()
                ->constrained(ERPTables::JournalEntries->value, 'id', "{$payments_table}_journal_entry_id_FK")
                ->restrictOnDelete();
            MigrateUtils::prefixIndex($table, 'journal_entry_id');
            $table->text('notes')->nullable();

            MigrateUtils::timestamps(
                $table,
                hasCreateUpdate: true,
                hasSoftDelete: true,
            );

            $table->index(['company_id', 'direction', 'currency_doc', 'payment_date'], "{$payments_table}_company_dir_ccy_date_idx");
        });
    }

    public function down(): void
    {
        Schema::dropIfExists(ERPTables::Payments->value);
    }
};
