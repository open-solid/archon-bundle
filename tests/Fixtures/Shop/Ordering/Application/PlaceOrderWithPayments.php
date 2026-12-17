<?php

declare(strict_types=1);

namespace OpenSolid\ArchonBundle\Tests\Fixtures\Shop\Ordering\Application;

use OpenSolid\ArchonBundle\Tests\Fixtures\Shop\Payments\Api\CardCharger;

final readonly class PlaceOrderWithPayments
{
    public function __construct(
        public CardCharger $cardCharger,
    ) {
    }
}
