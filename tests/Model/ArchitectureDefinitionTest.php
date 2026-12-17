<?php

declare(strict_types=1);

namespace OpenSolid\ArchonBundle\Tests\Model;

use OpenSolid\ArchonBundle\Model\ArchitectureDefinition;
use OpenSolid\ArchonBundle\Model\LayerDefinition;
use PHPUnit\Framework\TestCase;

final class ArchitectureDefinitionTest extends TestCase
{
    public function testLayerByNamespaceSegment(): void
    {
        $architecture = new ArchitectureDefinition([new LayerDefinition('Domain'), new LayerDefinition('Application')]);

        self::assertSame('Domain', $architecture->layerOf('App\Shared\Core\Domain\Money')?->name);
        self::assertSame('Domain', $architecture->layerOf('App\Store\Product\Domain\Model\Item')?->name);
        self::assertSame('Application', $architecture->layerOf('App\Domain\Application\Handler')?->name);
        self::assertNull($architecture->layerOf('App\DomainExtra\Money'));
        self::assertNull($architecture->layerOf('App\Domain'));
        self::assertNull($architecture->layerOf('Domain'));
    }

    public function testExplicitNamespacesTakePriority(): void
    {
        $architecture = new ArchitectureDefinition([
            new LayerDefinition('Domain'),
            new LayerDefinition('Legacy', 'App\Old'),
            new LayerDefinition('Adapter', 'App\Old\Bridge'),
        ]);

        self::assertSame('Adapter', $architecture->layerOf('App\Old\Bridge\Domain\Handler')?->name);
        self::assertSame('Legacy', $architecture->layerOf('App\Old\Domain\Money')?->name);
        self::assertNull($architecture->layerOf('App\Older\Service'));
        self::assertNull($architecture->layerOf('App\Legacy\Service'));
    }

    public function testMustCover(): void
    {
        $architecture = new ArchitectureDefinition(coveredNamespaces: ['App\Layer', 'Shop']);

        self::assertTrue($architecture->mustCover('App\Layer\Billing\Gateway'));
        self::assertTrue($architecture->mustCover('Shop\Cart'));
        self::assertFalse($architecture->mustCover('App\Kernel'));
        self::assertFalse($architecture->mustCover('App\LayerExtra\Gateway'));
        self::assertTrue($architecture->mustCover('App\Layer\Billing\Other'));
        self::assertTrue($architecture->mustCover('App\Layer'));
        self::assertFalse($architecture->mustCover('Kernel'));
        self::assertFalse((new ArchitectureDefinition())->mustCover('App\Layer\Billing\Gateway'));
    }
}
