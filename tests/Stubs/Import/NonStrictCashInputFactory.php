<?php

declare(strict_types=1);

namespace Laraplate\ERP\Tests\Stubs\Import;

use Carbon\CarbonImmutable;
use Laraplate\ERP\Casts\MovementType;
use Laraplate\ERP\Import\Data\ExternalCashMovementInput;

final class NonStrictCashInputFactory
{
    public static function withFloatAmount(): ExternalCashMovementInput
    {
        return new ExternalCashMovementInput(
            companyId: 1,
            type: MovementType::Contribution,
            occurredOn: CarbonImmutable::parse('2022-12-03'),
            amount: 5.0,
            currency: 'EUR',
            counterpartyAccountId: 1,
            description: null,
            sourceKey: 'legacy_symfony:nebula',
            externalId: 'payment:float',
            fingerprint: hash('sha256', 'float payment'),
        );
    }
}
