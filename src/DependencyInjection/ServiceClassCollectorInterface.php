<?php

declare(strict_types=1);

/*
 * This file is part of OpenSolid package.
 *
 * (c) Yonel Ceruto <open@yceruto.dev>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace OpenSolid\ArchonBundle\DependencyInjection;

use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Finds the classes of the services of a container.
 */
interface ServiceClassCollectorInterface
{
    /**
     * @return iterable<string>
     */
    public function collect(ContainerBuilder $container): iterable;
}
