<?php

declare(strict_types=1);

namespace OpenSolid\ArchonBundle\Tests\Fixtures\Shop\Billing\Api;

interface PaymentGatewayInterface
{
    public function charge(int $amount): string;
}
