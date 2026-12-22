<?php

declare(strict_types=1);

// rename-module-namespace: skip-file

use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Laraplate\Core\Tests\Stubs\Database\StoredClassNamesFixture;

uses(RefreshDatabase::class)->group('engines');

/*
 * ERP's data migration rewrites the Laraplate class names stored in the reference of the journal entries and in the
 * source of the stock movements and reservations. Opaque labels such as `purchase-order` and application values
 * stay as they are, a second run changes nothing, and down() puts the old names back.
 */

/**
 * @return array<string, list<string>>
 */
function erp_stored_class_name_columns(): array
{
    return [
        'erp_journal_entries' => ['reference_type'],
        'erp_stock_movements' => ['source_type'],
        'erp_stock_reservations' => ['source_type'],
    ];
}

function erp_stored_class_names_migration(): Migration
{
    return require base_path('Modules/ERP/database/migrations/2026_12_19_100000_rename_stored_erp_class_names.php');
}

beforeEach(function (): void {
    StoredClassNamesFixture::bindNamespace();
});

it('names columns the schema has', function (): void {
    foreach (erp_stored_class_name_columns() as $table => $columns) {
        foreach ($columns as $column) {
            expect(Schema::hasColumn($table, $column))->toBeTrue("{$table}.{$column}");
        }
    }
});

it('rewrites the reference and source types, is idempotent and goes back', function (): void {
    $fixture = StoredClassNamesFixture::open(erp_stored_class_name_columns());
    $original = ['Modules\\ERP\\Models\\DeliveryNoteLine', ...StoredClassNamesFixture::FOREIGN_VALUES];

    try {
        foreach (erp_stored_class_name_columns() as $table => $columns) {
            $fixture->seed($table, $columns[0], $original);
        }

        $migration = erp_stored_class_names_migration();
        $migration->up();

        foreach (erp_stored_class_name_columns() as $table => $columns) {
            expect($fixture->values($table, $columns[0]))->toBe(['Laraplate\\ERP\\Models\\DeliveryNoteLine', ...StoredClassNamesFixture::FOREIGN_VALUES]);
        }

        $migration->up();

        foreach (erp_stored_class_name_columns() as $table => $columns) {
            expect($fixture->values($table, $columns[0]))->toBe(['Laraplate\\ERP\\Models\\DeliveryNoteLine', ...StoredClassNamesFixture::FOREIGN_VALUES]);
        }

        $migration->down();

        foreach (erp_stored_class_name_columns() as $table => $columns) {
            expect($fixture->values($table, $columns[0]))->toBe($original);
        }
    } finally {
        $fixture->close();
    }
});
