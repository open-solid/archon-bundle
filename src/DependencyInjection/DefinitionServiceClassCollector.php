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
 * Reads the classes from the service definitions.
 *
 * It does not include abstract services and synthetic services, such as the kernel.
 */
final readonly class DefinitionServiceClassCollector implements ServiceClassCollectorInterface
{
    public function __construct(
        private ServiceClassResolver $classResolver = new ServiceClassResolver(),
    ) {
    }

    public function collect(ContainerBuilder $container): iterable
    {
        foreach ($container->getDefinitions() as $definition) {
            if ($definition->isAbstract() || $definition->isSynthetic()) {
                continue;
            }

            if (null !== $class = $this->classResolver->resolve($container, $definition)) {
                yield $class;
            }
        }
    }
}
