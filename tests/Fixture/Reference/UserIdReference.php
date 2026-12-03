<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Fixture\Reference;

use Cycle\ORM\Reference\ReferenceInterface;

/**
 * Custom reference (the Cycle ORM mapper-reference docs): points at the
 * `user` entity by primary key without loading it.
 */
final class UserIdReference implements ReferenceInterface
{
    private mixed $value = null;

    public function __construct(private readonly int $id) {}

    public function getRole(): string
    {
        return 'user';
    }

    /**
     * @return array{id: int}
     */
    public function getScope(): array
    {
        return ['id' => $this->id];
    }

    public function hasValue(): bool
    {
        return $this->value !== null;
    }

    public function setValue(mixed $value): void
    {
        $this->value = $value;
    }

    public function getValue(): mixed
    {
        return $this->value;
    }
}
