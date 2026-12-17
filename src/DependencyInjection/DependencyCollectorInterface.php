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

use OpenSolid\ArchonBundle\Model\ArchitectureDefinition;
use OpenSolid\ArchonBundle\Model\ServiceDependency;
use Symfony\Component\DependencyInjection\ContainerBuilder;

/**
 * Finds the dependencies between the services of a container.
 */
interface DependencyCollectorInterface
{
    /**
     * Include same-layer dependencies when the source layer restricts module access.
     *
     * @return iterable<ServiceDependency>
     */
    public function collect(ContainerBuilder $container, ArchitectureDefinition $architecture): iterable;
}
