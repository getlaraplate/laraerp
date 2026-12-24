<?php

declare(strict_types=1);

namespace Laraplate\ERP\Exceptions;

use RuntimeException;

/**
 * Thrown when a posted journal header or line is mutated or removed outside {@see \Laraplate\ERP\Services\Accounting\JournalPostingService}.
 */
final class PostedJournalImmutableException extends RuntimeException
{
    public static function make(): self
    {
        return new self('Posted journal entries and their lines cannot be updated or deleted.');
    }
}
