<?php

declare(strict_types=1);

use Laraplate\ERP\Models\Movement;

// A driver that returns every column as a string (pdo_odbc on Db2, oci8) must still give integer keys.

it('reads its company, counterparty and journal entry keys as integers when the driver returns them as strings', function (): void {
    $movement = (new Movement)->setRawAttributes([
        'company_id' => '2',
        'counterparty_account_id' => '5',
        'posted_journal_entry_id' => '1',
    ]);

    expect($movement->company_id)->toBe(2)
        ->and($movement->counterparty_account_id)->toBe(5)
        ->and($movement->posted_journal_entry_id)->toBe(1)
        ->and((new Movement)->setRawAttributes(['posted_journal_entry_id' => null])->posted_journal_entry_id)->toBeNull();
});
