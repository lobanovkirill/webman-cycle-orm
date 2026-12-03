<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Fixture\EntityMapper;

/**
 * Array-backed entity for the custom-mapper fixture (the "Database Mapper"
 * example from the Cycle ORM mapper docs): the data lives in a plain array,
 * property access goes through __get.
 *
 * @property mixed $id
 * @property mixed $name
 */
abstract class DataEntity
{
    /**
     * @param array<string, mixed> $data
     */
    public function __construct(private array $data = []) {}

    public function __get(string $name): mixed
    {
        return $this->data[$name] ?? null;
    }

    /**
     * @param array<string, mixed> $data
     */
    final public function setData(array $data): void
    {
        $this->data = $data;
    }

    /**
     * @return array<string, mixed>
     */
    final public function getData(): array
    {
        return $this->data;
    }
}
