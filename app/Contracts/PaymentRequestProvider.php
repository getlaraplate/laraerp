<?php

declare(strict_types=1);

namespace Laraplate\ERP\Contracts;

use Laraplate\ERP\Data\Payments\PaymentCheckout;
use Laraplate\ERP\Models\PaymentRequest;

interface PaymentRequestProvider
{
    public function code(): string;

    public function createCheckout(PaymentRequest $request): PaymentCheckout;
}
