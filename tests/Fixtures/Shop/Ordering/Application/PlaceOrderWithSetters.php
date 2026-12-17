<?php

declare(strict_types=1);

namespace OpenSolid\ArchonBundle\Tests\Fixtures\Shop\Ordering\Application;

use OpenSolid\ArchonBundle\Tests\Fixtures\Shop\Billing\Api\PaymentGatewayInterface;

final class PlaceOrderWithSetters
{
    public ?PaymentGatewayInterface $gateway = null;

    public static function create(PaymentGatewayInterface $gateway): self
    {
        $order = new self();
        $order->gateway = $gateway;

        return $order;
    }

    public function setGateway(PaymentGatewayInterface $gateway): void
    {
        $this->gateway = $gateway;
    }

    public function addGateways(PaymentGatewayInterface ...$gateways): void
    {
        $this->gateway = $gateways[0] ?? null;
    }

    public function setAny(mixed $gateway): void
    {
    }
}
