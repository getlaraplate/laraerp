<?php

declare(strict_types=1);

namespace Laraplate\ERP\Data\Pricing;

use Laraplate\ERP\Models\PartyPriceRule;
use Laraplate\ERP\Models\PriceListItem;

final readonly class PriceResolutionResult
{
    public function __construct(
        public PriceListItem $priceListItem,
        public string $baseUnitPrice,
        public string $resolvedUnitPrice,
        public ?PartyPriceRule $appliedRule = null,
    ) {}
}
