<?php

declare(strict_types=1);

use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Migrations\Migration;
use Laraplate\Core\Database\StoredClassNameRewriter;
use Laraplate\ERP\Enums\ERPTables;

/**
 * Rewrites the Laraplate class names stored in the ERP tables, once the modules have left their old root. Before
 * that, and on a fresh database, it changes nothing.
 *
 * The source of a stock movement or reservation and the reference of a journal entry hold either a morph class or
 * an opaque label such as `fx_revaluation`: only the class names change.
 */
return new class() extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        /** @var ConnectionInterface $connection */
        $connection = app('db')->connection();
        $rewriter = app(StoredClassNameRewriter::class);

        foreach ($this->classNameColumns() as [$table, $column]) {
            $rewriter->forward($connection, $table, $column);
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        /** @var ConnectionInterface $connection */
        $connection = app('db')->connection();
        $rewriter = app(StoredClassNameRewriter::class);

        foreach ($this->classNameColumns() as [$table, $column]) {
            $rewriter->backward($connection, $table, $column);
        }
    }

    /**
     * @return list<array{0: string, 1: string}>
     */
    private function classNameColumns(): array
    {
        return [
            [ERPTables::JournalEntries->value, 'reference_type'],
            [ERPTables::StockMovements->value, 'source_type'],
            [ERPTables::StockReservations->value, 'source_type'],
        ];
    }
};
