<?php

declare(strict_types=1);

namespace OpenSolid\ArchonBundle\Tests\Fixtures\Shop\Ordering\Application;

use OpenSolid\ArchonBundle\Tests\Fixtures\Shop\Billing\Api\PaymentGatewayInterface;

final readonly class PlaceOrderWithContract
{
    public function __construct(
        public PaymentGatewayInterface $gateway,
    ) {
    }
}
