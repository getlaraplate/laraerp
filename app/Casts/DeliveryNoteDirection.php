<?php

declare(strict_types=1);

namespace Laraplate\ERP\Casts;

enum DeliveryNoteDirection: string
{
    case Outbound = 'outbound';
    case Inbound = 'inbound';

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
