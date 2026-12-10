<?php

declare(strict_types=1);

namespace OpenSolid\ArchonBundle\Tests\Fixtures\Module\Billing\Api;

use OpenSolid\ArchonBundle\Tests\Fixtures\Module\Billing\Internal\PaymentGateway;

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
