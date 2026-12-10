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
use Symfony\Component\DependencyInjection\Definition;

/**
 * Finds the class of a service definition.
 */
final class ServiceClassResolver
{
    public function resolve(ContainerBuilder $container, Definition $definition): ?string
    {
        $class = $definition->getClass();

        if (null === $class) {
            return null;
        }

        // Only a class with a parameter needs the parameter bag, which is slow.
        if (str_contains($class, '%')) {
            $class = $container->getParameterBag()->resolveValue($class);

            if (!\is_string($class)) {
                return null;
            }
        }

        return '\\' === ($class[0] ?? '') ? ltrim($class, '\\') : $class;
    }
}
