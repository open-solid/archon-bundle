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

namespace OpenSolid\ArchonBundle;

use OpenSolid\ArchonBundle\Command\DebugArchitectureCommand;
use OpenSolid\ArchonBundle\Config\Architecture;
use OpenSolid\ArchonBundle\Config\Mode;
use OpenSolid\ArchonBundle\DependencyInjection\Compiler\ArchitecturePass;
use OpenSolid\ArchonBundle\Exception\InvalidArchitectureException;
use OpenSolid\ArchonBundle\Report\ArchitectureReport;
use Symfony\Component\Config\Definition\Configurator\DefinitionConfigurator;
use Symfony\Component\Console\Application;
use Symfony\Component\DependencyInjection\Compiler\PassConfig;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;

final class ArchonBundle extends AbstractBundle
{
    private const DEFAULT_FILE = '%kernel.project_dir%/config/archon.php';

    public function configure(DefinitionConfigurator $definition): void
    {
        $definition->rootNode()
            ->children()
                ->enumNode('mode')
                    ->info('"enforce": a violation stops the container compilation. "report": the container compiles, and the "debug:architecture" command shows the violations.')
                    ->values(array_column(Mode::cases(), 'value'))
                    ->defaultValue(Mode::Enforce->value)
                ->end()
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
     * @param array{mode: string, architecture_file: ?string} $config
     */
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $container->services()
            ->set(ArchitecturePass::REPORT_SERVICE, ArchitectureReport::class)
                ->args([$config['mode']])
        ;

        if (class_exists(Application::class)) {
            $container->services()
                ->set('archon.command.debug_architecture', DebugArchitectureCommand::class)
                    ->args([service(ArchitecturePass::REPORT_SERVICE)])
                    ->tag('console.command')
            ;
        }

        $builder->setParameter(ArchitecturePass::MODE_PARAMETER, $config['mode']);

        $isDefault = null === $config['architecture_file'];
        $file = $builder->getParameterBag()->resolveValue($config['architecture_file'] ?? self::DEFAULT_FILE);

        if (!\is_string($file)) {
            throw new InvalidArchitectureException('The "archon.architecture_file" option must be a string.');
        }

        // Also tracks the file, so a change to it rebuilds the container.
        if (!$builder->fileExists($file)) {
            if ($isDefault) {
                return;
            }

            throw new InvalidArchitectureException(\sprintf('The architecture file "%s" does not exist.', $file));
        }

        $configure = (static fn (string $file): mixed => require $file)($file);

        if (!$configure instanceof \Closure) {
            throw new InvalidArchitectureException(\sprintf('The architecture file "%s" must return a closure that accepts an "%s" object.', $file, Architecture::class));
        }

        $architecture = new Architecture();
        $configure($architecture);

        $builder->setParameter(ArchitecturePass::ARCHITECTURE_PARAMETER, $architecture->toArray());
    }
}
