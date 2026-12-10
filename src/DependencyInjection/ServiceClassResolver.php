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
 * Finds the class of a service definition.
 */
final class ServiceClassResolver
{
    public function resolve(ContainerBuilder $container, string $id): ?string
    {
        $class = $container->getDefinition($id)->getClass();

        if (null === $class) {
            return null;
        }

        $class = $container->getParameterBag()->resolveValue($class);

        return \is_string($class) ? ltrim($class, '\\') : null;
    }
}
