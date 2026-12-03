<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Fixture\EntityRepository;

use Cycle\ORM\Select\Repository;

/**
 * Custom repository bound to {@see Product} via the `repository` entity option.
 *
 * @extends Repository<Product>
 */
final class ProductRepository extends Repository
{
    public function findBySku(string $sku): ?Product
    {
        $product = $this->select()->where('sku', $sku)->fetchOne();
        \assert($product === null || $product instanceof Product);

        return $product;
    }
}
