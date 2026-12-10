<?php

declare(strict_types=1);

use OpenSolid\ArchonBundle\Config\Architecture;

return static function (Architecture $architecture): void {
    $architecture
        ->module('Ordering')
            ->namespace('OpenSolid\ArchonBundle\Tests\Fixtures\Module\Ordering')
            ->imports('Billing')
            ->exports('Api')
        ->module('Billing')
            ->namespace('OpenSolid\ArchonBundle\Tests\Fixtures\Module\Billing')
            ->exports('Api')
        ->preventCircularDependencies()
    ;
};
