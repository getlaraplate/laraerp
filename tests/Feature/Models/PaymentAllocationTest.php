<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Laraplate\ERP\Models\Payment;
use Laraplate\ERP\Models\PaymentAllocation;
use Laraplate\ERP\Models\PaymentScheduleLine;

it('defines payment and schedule line relationships', function (): void {
    $allocation = new PaymentAllocation;

    expect($allocation->payment())->toBeInstanceOf(BelongsTo::class)
        ->and($allocation->schedule_line())->toBeInstanceOf(BelongsTo::class)
        ->and($allocation->payment()->getRelated())->toBeInstanceOf(Payment::class)
        ->and($allocation->schedule_line()->getRelated())->toBeInstanceOf(PaymentScheduleLine::class);
});
