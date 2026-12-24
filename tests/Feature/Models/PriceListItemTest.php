<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Laraplate\ERP\Models\Activity;
use Laraplate\ERP\Models\Item;
use Laraplate\ERP\Models\PriceList;
use Laraplate\ERP\Models\PriceListItem;

it('defines item, taxonomy and price list relationships', function (): void {
    $item = new PriceListItem;

    expect($item->taxonomy())->toBeInstanceOf(BelongsTo::class)
        ->and($item->taxonomy()->getRelated())->toBeInstanceOf(Activity::class)
        ->and($item->item())->toBeInstanceOf(BelongsTo::class)
        ->and($item->item()->getRelated())->toBeInstanceOf(Item::class)
        ->and($item->price_list())->toBeInstanceOf(BelongsTo::class)
        ->and($item->price_list()->getRelated())->toBeInstanceOf(PriceList::class);
});
