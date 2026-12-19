<?php

declare(strict_types=1);

namespace Laraplate\ERP\Exceptions;

use RuntimeException;

/**
 * Raised when a bank statement that already holds an import is imported again.
 */
final class BankStatementAlreadyImportedException extends RuntimeException
{
    public static function forStatement(int $statement_id): self
    {
        return new self(sprintf('Bank statement %d has already been imported.', $statement_id));
    }
}
