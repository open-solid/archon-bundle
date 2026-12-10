<?php

declare(strict_types=1);

namespace OpenSolid\ArchonBundle\Tests\Fixtures;

use OpenSolid\ArchonBundle\ArchonBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Component\Config\Loader\LoaderInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpKernel\Kernel;

final class TestKernel extends Kernel
{
    /**
     * @param list<class-string> $services
     */
    public function __construct(
        private readonly string $varDir,
        private readonly array $services,
        private readonly string $mode = 'enforce',
    ) {
        parent::__construct('test', true);
    }

    public function registerBundles(): iterable
    {
        return [new FrameworkBundle(), new ArchonBundle()];
    }

    public function registerContainerConfiguration(LoaderInterface $loader): void
    {
        $loader->load(function (ContainerBuilder $container): void {
            $container->loadFromExtension('framework', ['test' => true]);
            $container->loadFromExtension('archon', ['mode' => $this->mode]);

            foreach ($this->services as $class) {
                $container->autowire($class)->setPublic(true);
            }
        });
    }

    public function getProjectDir(): string
    {
        return __DIR__.'/app';
    }

    public function getCacheDir(): string
    {
        return $this->varDir.'/cache';
    }

    public function getLogDir(): string
    {
        return $this->varDir.'/log';
    }
}
