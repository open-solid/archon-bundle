<?php

declare(strict_types=1);

namespace OpenSolid\ArchonBundle\Tests\Fixtures\Module\Ordering\Application;

use OpenSolid\ArchonBundle\Tests\Fixtures\Module\Payments\Api\CardCharger;

final readonly class PlaceOrderWithPayments
{
    public function __construct(
        public CardCharger $cardCharger,
    ) {
    }
}
