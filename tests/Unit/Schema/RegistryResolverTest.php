<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Unit\Schema;

use Cycle\Database\DatabaseProviderInterface;
use Cycle\ORM\Schema;
use Cycle\ORM\SchemaInterface;
use Cycle\Schema\Registry;
use KLobanov\CycleOrm\Contract\RegistryProviderInterface;
use KLobanov\CycleOrm\Contract\SchemaFactoryInterface;
use KLobanov\CycleOrm\Schema\ArraySchemaFactory;
use KLobanov\CycleOrm\Schema\CachedSchemaFactory;
use KLobanov\CycleOrm\Schema\RegistryResolver;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * @internal
 */
#[AllowMockObjectsWithoutExpectations]
#[CoversClass(RegistryResolver::class)]
final class RegistryResolverTest extends TestCase
{
    public function testResolvesRegistryFromProvider(): void
    {
        $provider = new FakeRegistryProvider($this->createMock(DatabaseProviderInterface::class));
        $resolver = new RegistryResolver();

        self::assertSame($provider->registry(), $resolver->resolve($provider));
    }

    public function testReturnsNullForArraySchemaFactory(): void
    {
        $resolver = new RegistryResolver();

        self::assertNull($resolver->resolve(new ArraySchemaFactory([])));
    }

    public function testUnwrapsCachedDecorator(): void
    {
        $provider = new FakeRegistryProvider($this->createMock(DatabaseProviderInterface::class));
        $resolver = new RegistryResolver();
        $factory = new CachedSchemaFactory($provider, '/nonexistent/schema.php');

        self::assertSame($provider->registry(), $resolver->resolve($factory));
    }

    public function testFreshForcesRecompilation(): void
    {
        $provider = new FakeRegistryProvider($this->createMock(DatabaseProviderInterface::class));
        $resolver = new RegistryResolver();

        $first = $resolver->fresh($provider);
        $second = $resolver->fresh($provider);

        self::assertNotSame($first, $second);
        self::assertSame(2, $provider->compilations);
    }
}

/**
 * Schema factory stub backed by a compilation registry.
 */
final class FakeRegistryProvider implements SchemaFactoryInterface, RegistryProviderInterface
{
    public int $compilations = 0;

    private ?Registry $registry = null;

    public function __construct(
        private readonly DatabaseProviderInterface $dbal,
    ) {}

    public function build(): SchemaInterface
    {
        $this->registry();

        return new Schema([]);
    }

    public function registry(): Registry
    {
        return $this->registry ??= $this->compile();
    }

    public function freshRegistry(): Registry
    {
        $this->registry = null;

        return $this->compile();
    }

    private function compile(): Registry
    {
        ++$this->compilations;

        return new Registry($this->dbal);
    }
}
