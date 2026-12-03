<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Functional\Feature;

use KLobanov\CycleOrm\Tests\Fixture\EntityRepository\Product;
use KLobanov\CycleOrm\Tests\Fixture\EntityRepository\ProductRepository;
use PHPUnit\Framework\Attributes\CoversNothing;

/**
 * Cycle ORM feature: custom repositories bound via #[Entity(repository: …)].
 *
 * @internal
 */
#[CoversNothing]
final class RepositoryTest extends FeatureTestCase
{
    public function testCustomRepositoryIsResolvedAndItsFinderWorks(): void
    {
        $kernel = $this->kernel('EntityRepository');

        $product = new Product();
        $product->sku = 'SKU-1';
        $product->name = 'Keyboard';

        $kernel->ormFactory()->entityManager()->persist($product)->run();

        $repository = $kernel->ormFactory()->orm()->getRepository(Product::class);

        self::assertInstanceOf(ProductRepository::class, $repository);

        $found = $repository->findBySku('SKU-1');

        self::assertInstanceOf(Product::class, $found);
        self::assertSame('Keyboard', $found->name);
        self::assertNull($repository->findBySku('SKU-404'));
    }
}
