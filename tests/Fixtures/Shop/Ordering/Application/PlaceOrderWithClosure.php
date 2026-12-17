<?php

declare(strict_types=1);

namespace OpenSolid\ArchonBundle\Tests\Fixtures\Shop\Ordering\Application;

use OpenSolid\ArchonBundle\Tests\Fixtures\Shop\Billing\Api\PaymentGatewayInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireServiceClosure;

final readonly class PlaceOrderWithClosure
{
    /**
     * @param \Closure(): PaymentGatewayInterface $gateway
     */
    public function __construct(
        #[AutowireServiceClosure(PaymentGatewayInterface::class)]
        public \Closure $gateway,
    ) {
    }
}
