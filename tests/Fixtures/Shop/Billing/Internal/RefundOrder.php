<?php

declare(strict_types=1);

namespace OpenSolid\ArchonBundle\Tests\Fixtures\Shop\Billing\Internal;

use OpenSolid\ArchonBundle\Tests\Fixtures\Shop\Ordering\Api\FindOrder;

final readonly class RefundOrder
{
    public function __construct(
        public FindOrder $findOrder,
    ) {
    }
}
