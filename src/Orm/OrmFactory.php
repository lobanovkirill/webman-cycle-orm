<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Orm;

use Cycle\Database\DatabaseProviderInterface;
use Cycle\ORM\Entity\Behavior\EventDrivenCommandGenerator;
use Cycle\ORM\EntityManager;
use Cycle\ORM\EntityManagerInterface;
use Cycle\ORM\Factory;
use Cycle\ORM\Heap\Heap;
use Cycle\ORM\ORM;
use Cycle\ORM\ORMInterface;
use Cycle\ORM\SchemaInterface;
use Cycle\ORM\Transaction\CommandGeneratorInterface;
use KLobanov\CycleOrm\Contract\ContextStoreInterface;
use KLobanov\CycleOrm\Contract\OrmFactoryInterface;
use KLobanov\CycleOrm\Contract\SchemaFactoryInterface;
use Psr\Container\ContainerInterface;
use Spiral\Core\Container;

/**
 * - The schema and the ORM graph are built **lazily** on first use, so worker
 *   boot (and plain CLI commands) never touch the database unnecessarily.
 * - Every request/coroutine receives an ORM clone with a *fresh heap*, so entity
 *   identity maps never leak between requests.
 * - With a PSR-11 container provided, `cycle/entity-behavior` listeners are
 *   executed through an EventDrivenCommandGenerator.
 */
final class OrmFactory implements OrmFactoryInterface
{
    public const string CONTEXT_KEY = 'webman_cycle.orm';

    private ?ORMInterface $instance = null;

    /**
     * @param SchemaFactoryInterface $schemaFactory schema source (built lazily)
     * @param ContextStoreInterface $store request/coroutine context
     * @param array<class-string, class-string>|null $defaultSchemaClasses
     * @param ContainerInterface|null $behaviorContainer PSR-11 container used to
     *      resolve entity-behavior listeners; null disables behaviors
     */
    public function __construct(
        private readonly DatabaseProviderInterface $dbal,
        private readonly SchemaFactoryInterface $schemaFactory,
        private readonly ContextStoreInterface $store,
        private readonly ?array $defaultSchemaClasses = null,
        private readonly ?ContainerInterface $behaviorContainer = null,
    ) {}

    public function orm(): ORMInterface
    {
        if (!$this->store->has(self::CONTEXT_KEY)) {
            $this->store->set(self::CONTEXT_KEY, $this->shared()->with(heap: new Heap()));
        }

        $orm = $this->store->get(self::CONTEXT_KEY);
        \assert($orm instanceof ORMInterface);

        return $orm;
    }

    public function entityManager(): EntityManagerInterface
    {
        return new EntityManager($this->orm());
    }

    /**
     * The compiled schema (memoized, built on first use).
     */
    public function schema(): SchemaInterface
    {
        return $this->shared()->getSchema();
    }

    /**
     * Lazily builds the per-process shared ORM instance.
     */
    private function shared(): ORMInterface
    {
        return $this->instance ??= $this->buildOrm();
    }

    private function buildOrm(): ORMInterface
    {
        $schema = $this->schemaFactory->build();

        // Cycle resolves mappers/sources through a Spiral container; the
        // adapter keeps those resolutions in the caller's fiber so that
        // connection leases are never bound to short-lived internal fibers
        // (see the FiberSafeContainerFactory docblock for the full story).
        $factory = new Factory($this->dbal, factory: new FiberSafeContainerFactory(new Container()));

        if ($this->defaultSchemaClasses !== null && $this->defaultSchemaClasses !== []) {
            $factory = $factory->withDefaultSchemaClasses($this->defaultSchemaClasses);
        }

        return new ORM(
            factory: $factory,
            schema: $schema,
            commandGenerator: $this->commandGenerator($schema),
        );
    }

    private function commandGenerator(SchemaInterface $schema): ?CommandGeneratorInterface
    {
        if ($this->behaviorContainer === null) {
            return null;
        }

        return new EventDrivenCommandGenerator($schema, $this->behaviorContainer);
    }
}
