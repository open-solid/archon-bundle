<?php

declare(strict_types=1);

namespace OpenSolid\ArchonBundle\Tests\Fixtures\Shop\Billing\Api;

use OpenSolid\ArchonBundle\Tests\Fixtures\Shop\Billing\Internal\PaymentGateway;

final readonly class ChargePayment
{
    public function __construct(
        private PaymentGateway $gateway,
    ) {
    }

    public function __invoke(int $amount): string
    {
        return $this->gateway->charge($amount);
    }
}
