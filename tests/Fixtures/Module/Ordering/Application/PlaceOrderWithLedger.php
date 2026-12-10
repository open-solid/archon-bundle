<?php

declare(strict_types=1);

namespace OpenSolid\ArchonBundle\Tests\Fixtures\Module\Ordering\Application;

use OpenSolid\ArchonBundle\Tests\Fixtures\Module\Ledger\Api\Journal;

final readonly class PlaceOrderWithLedger
{
    public function __construct(
        public Journal $journal,
    ) {
    }
}
