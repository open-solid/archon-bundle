<?php

declare(strict_types=1);

namespace OpenSolid\ArchonBundle\Tests\Fixtures\Module\Billing\Internal;

use OpenSolid\ArchonBundle\Tests\Fixtures\Module\Billing\Api\PaymentGatewayInterface;

final class PaymentGateway implements PaymentGatewayInterface
{
    public function charge(int $amount): string
    {
        return 'payment-'.$amount;
    }
}
