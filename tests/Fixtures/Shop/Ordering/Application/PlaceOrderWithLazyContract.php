<?php

declare(strict_types=1);

namespace OpenSolid\ArchonBundle\Tests\Fixtures\Shop\Ordering\Application;

use OpenSolid\ArchonBundle\Tests\Fixtures\Shop\Billing\Api\PaymentGatewayInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class PlaceOrderWithLazyContract
{
    public function __construct(
        #[Autowire(lazy: true)]
        public PaymentGatewayInterface $gateway,
    ) {
    }
}
