<?php

declare(strict_types=1);

namespace Laraplate\ERP\Casts;

enum StockMovementDirection: string
{
    case In = 'in';
    case Out = 'out';

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public static function validationRule(): string
    {
        return 'in:' . implode(',', self::values());
    }
}
