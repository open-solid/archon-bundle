<?php

declare(strict_types=1);

namespace OpenSolid\ArchonBundle\Tests\Fixtures\Shop\Ordering\Application;

use OpenSolid\ArchonBundle\Tests\Fixtures\Shop\Billing\Api\PaymentGatewayInterface;
use OpenSolid\ArchonBundle\Tests\Fixtures\Shop\Billing\Internal\PaymentGateway;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

final readonly class PlaceOrderWithNamedService
{
    public function __construct(
        #[Autowire(service: PaymentGateway::class)]
        public PaymentGatewayInterface $gateway,
    ) {
    }
}
