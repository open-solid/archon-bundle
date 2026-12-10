<?php

declare(strict_types=1);

namespace OpenSolid\ArchonBundle;

use OpenSolid\ArchonBundle\DependencyInjection\Compiler\ArchitecturePass;
use OpenSolid\ArchonBundle\Exception\InvalidArchitectureException;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\Config\Resource\FileExistenceResource;
use Symfony\Component\Config\Resource\FileResource;
use Symfony\Component\DependencyInjection\Compiler\PassConfig;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

final class ArchonBundle extends AbstractBundle
{
    private const DEFAULT_FILE = '%kernel.project_dir%/config/archon.php';

    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->scalarNode('architecture_file')
                    ->info('The PHP file that returns a closure to declare the architecture. The default is "'.self::DEFAULT_FILE.'".')
                    ->defaultNull()
                ->end()
            ->end()
        ;
    }

    public function build(ContainerBuilder $container): void
    {
        parent::build($container);

        $container->addCompilerPass(new ArchitecturePass(), PassConfig::TYPE_BEFORE_REMOVING);
    }

    /**
     * @param array{architecture_file: ?string} $config
     */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $isDefault = null === $config['architecture_file'];
        $file = $builder->getParameterBag()->resolveValue($config['architecture_file'] ?? self::DEFAULT_FILE);

        if (!is_file($file)) {
            if (!$isDefault) {
                throw new InvalidArchitectureException(\sprintf('The architecture file "%s" does not exist.', $file));
            }

            $builder->addResource(new FileExistenceResource($file));

            return;
        }

        $builder->addResource(new FileResource($file));

        $configure = (static fn (string $file): mixed => require $file)($file);

        if (!$configure instanceof \Closure) {
            throw new InvalidArchitectureException(\sprintf('The architecture file "%s" must return a closure that accepts an "%s" object.', $file, Architecture::class));
        }

        $architecture = new Architecture();
        $configure($architecture);

        $builder->setParameter(ArchitecturePass::PARAMETER, $architecture->toArray());
    }
}
