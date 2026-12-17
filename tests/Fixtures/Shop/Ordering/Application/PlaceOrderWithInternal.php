<?php

declare(strict_types=1);

namespace OpenSolid\ArchonBundle\Tests\Fixtures\Shop\Ordering\Application;

use OpenSolid\ArchonBundle\Tests\Fixtures\Shop\Billing\Internal\PaymentGateway;

final readonly class PlaceOrderWithInternal
{
    public function __construct(
        public PaymentGateway $gateway,
    ) {
    }
}
