<?php

declare(strict_types=1);

namespace OpenSolid\ArchonBundle\Tests\Fixtures\Module\Billing\Internal;

use OpenSolid\ArchonBundle\Tests\Fixtures\Module\Ordering\Api\FindOrder;

final readonly class RefundOrder
{
    public function __construct(
        public FindOrder $findOrder,
    ) {
    }
}
