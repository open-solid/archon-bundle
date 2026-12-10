<?php

declare(strict_types=1);

namespace OpenSolid\ArchonBundle\Tests\Fixtures\Module\Ordering\Application;

use OpenSolid\ArchonBundle\Tests\Fixtures\Module\Billing\Internal\PaymentGateway;

final readonly class PlaceOrderWithInternal
{
    public function __construct(
        public PaymentGateway $gateway,
    ) {
    }
}
