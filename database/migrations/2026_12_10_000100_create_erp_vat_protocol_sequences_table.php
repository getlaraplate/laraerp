<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laraplate\Core\Helpers\MigrateUtils;
use Laraplate\ERP\Enums\ERPTables;
use Laraplate\ERP\Helpers\ERPMigrateUtils;

return new class extends Migration
{
    public function up(): void
    {
        $sequences_table = ERPTables::VatProtocolSequences->value;
        Schema::create($sequences_table, function (Blueprint $table) use ($sequences_table): void {
            $table->id();
            ERPMigrateUtils::companyForeign($table);
            $table->string('register_type', 16);
            $table->foreignId('fiscal_year_id')
                ->constrained(ERPTables::FiscalYears->value, 'id', "{$sequences_table}_fiscal_year_id_FK")
                ->restrictOnDelete();
            MigrateUtils::prefixIndex($table, 'fiscal_year_id');
            $table->unsignedBigInteger('last_number')->default(0);

            $table->unique(
                ['company_id', 'register_type', 'fiscal_year_id'],
                "{$sequences_table}_company_type_fy_UN",
            );

            MigrateUtils::timestamps(
                $table,
                hasCreateUpdate: true,
                hasSoftDelete: true,
            );
        });

        $this->seedFromExistingEntries();
    }

    public function down(): void
    {
        Schema::dropIfExists(ERPTables::VatProtocolSequences->value);
    }

    /**
     * Seeds one counter per company, register type and fiscal year from the highest protocol number already issued.
     */
    public function seedFromExistingEntries(): void
    {
        $connection = $this->getConnection() ?? config('database.default');
        $db = DB::connection($connection);
        $now = now();

        $db->table(ERPTables::VatRegisterEntries->value)
            ->select('company_id', 'register_type', 'fiscal_year_id')
            ->selectRaw('MAX(protocol_number) AS highest_protocol_number')
            ->groupBy('company_id', 'register_type', 'fiscal_year_id')
            ->orderBy('company_id')
            ->orderBy('register_type')
            ->orderBy('fiscal_year_id')
            ->get()
            ->chunk(500)
            ->each(function ($rows) use ($db, $now): void {
                $db->table(ERPTables::VatProtocolSequences->value)->insert(
                    $rows->map(static fn (object $row): array => [
                        'company_id' => $row->company_id,
                        'register_type' => $row->register_type,
                        'fiscal_year_id' => $row->fiscal_year_id,
                        'last_number' => (int) $row->highest_protocol_number,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ])->all(),
                );
            });
    }
};
