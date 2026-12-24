<?php

declare(strict_types=1);

namespace Laraplate\ERP\Casts;

enum PaymentDirection: string
{
    case Inbound = 'inbound';
    case Outbound = 'outbound';

    /**
     * @return array<string>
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
