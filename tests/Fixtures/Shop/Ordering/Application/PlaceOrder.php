<?php

declare(strict_types=1);

namespace OpenSolid\ArchonBundle\Tests\Fixtures\Shop\Ordering\Application;

use OpenSolid\ArchonBundle\Tests\Fixtures\Shop\Billing\Api\ChargePayment;

final readonly class PlaceOrder
{
    public function __construct(
        public ChargePayment $chargePayment,
    ) {
    }
}
