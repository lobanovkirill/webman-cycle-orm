<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Fixture\EntityMapper;

use Cycle\ORM\Mapper\DatabaseMapper;
use Cycle\ORM\ORMInterface;
use Cycle\ORM\Schema;

/**
 * Custom mapper from the Cycle ORM mapper docs: carries entity data in an
 * array-backed {@see DataEntity} instead of typed properties while keeping
 * the SQL command generation of {@see DatabaseMapper}.
 */
final class CustomMapper extends DatabaseMapper
{
    /**
     * @var class-string<DataEntity>
     */
    private string $class;

    public function __construct(ORMInterface $orm, string $role)
    {
        parent::__construct($orm, $role);

        /** @var class-string<DataEntity> $class */
        $class = $orm->getSchema()->define($role, Schema::ENTITY);
        $this->class = $class;
    }

    /**
     * @param array<string, mixed> $data
     */
    public function init(array $data, ?string $role = null): object
    {
        $class = $this->class;

        return new $class($data);
    }

    /**
     * @param array<string, mixed> $data
     */
    public function hydrate(object $entity, array $data): object
    {
        \assert($entity instanceof DataEntity);

        // Commands hydrate generated columns (e.g. the primary key) with a
        // partial data set; merge so the already carried fields survive.
        $entity->setData($data + $entity->getData());

        return $entity;
    }

    /**
     * @return array<string, mixed>
     */
    public function extract(object $entity): array
    {
        \assert($entity instanceof DataEntity);

        return $entity->getData();
    }

    /**
     * @return array<string, mixed>
     */
    public function fetchFields(object $entity): array
    {
        return array_intersect_key(
            $this->extract($entity),
            $this->columns + $this->parentColumns,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function fetchRelations(object $entity): array
    {
        return array_intersect_key(
            $this->extract($entity),
            $this->relationMap->getRelations(),
        );
    }
}
