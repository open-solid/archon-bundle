<?php

declare(strict_types=1);

use OpenSolid\ArchonBundle\Config\Architecture;

return static function (Architecture $architecture): void {
    $architecture
        ->layer('Application')->canUse('Api')
        ->layer('Api')->canUse('Internal')
        ->layer('Internal')
        ->preventCircularDependencies()
    ;
};
