<?php

declare(strict_types=1);

namespace OpenSolid\ArchonBundle\Tests\Fixtures\Module\Ordering\Application;

use OpenSolid\ArchonBundle\Tests\Fixtures\Module\Billing\Api\PaymentGatewayInterface;

final readonly class PlaceOrderWithContract
{
    public function __construct(
        public PaymentGatewayInterface $gateway,
    ) {
    }
}
