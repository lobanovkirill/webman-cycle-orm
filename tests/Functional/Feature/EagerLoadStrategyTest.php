<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Functional\Feature;

use Cycle\ORM\Select;
use KLobanov\CycleOrm\Kernel;
use KLobanov\CycleOrm\Support\ArrayContextStore;
use KLobanov\CycleOrm\Tests\Fixture\EntityEagerLoad\Post;
use KLobanov\CycleOrm\Tests\Fixture\EntityEagerLoad\User;
use KLobanov\CycleOrm\Tests\Fixture\QueryCounterLogger;

/**
 * The `load:` option of the relation attributes (`#[HasMany(load: 'eager')]`,
 * `#[ManyToMany(load: 'eager')]`, …): relations marked `eager` are loaded
 * automatically on every select of the parent — no explicit `Select::load()`
 * call — while relations with the default `load: 'lazy'` stay promise-based.
 * Observed through the driver query log ({@see QueryCounterLogger}).
 *
 * @internal
 */
final class EagerLoadStrategyTest extends FeatureTestCase
{
    public function testEagerHasManyAndManyToManyLoadAutomatically(): void
    {
        [$kernel, $logger] = $this->seeded();

        $user = $kernel->ormFactory()->orm()->getRepository(User::class)->findByPK(1);

        self::assertInstanceOf(User::class, $user);

        // No Select::load() call, yet both relations are already in the
        // database result set.
        self::assertSame(1, $logger->count('posts'), 'eager hasMany must load automatically');
        self::assertGreaterThanOrEqual(1, $logger->count('tags'), 'eager manyToMany must load automatically');
        $queriesAfterSelect = $logger->count();

        // Property access adds no queries: everything was loaded upfront.
        self::assertCount(2, $user->posts);
        self::assertCount(2, $user->tags);
        self::assertSame($queriesAfterSelect, $logger->count());
    }

    public function testLazyRelationStaysLazyNextToEagerOnes(): void
    {
        [$kernel, $logger] = $this->seeded();

        $post = $kernel->ormFactory()->orm()->getRepository(Post::class)->findByPK(1);

        self::assertInstanceOf(Post::class, $post);
        self::assertSame(0, $logger->count('users'), 'a default load:lazy relation must not load automatically');

        self::assertSame('kirill', $post->user->name);
        self::assertSame(1, $logger->count('users'));
    }

    public function testExplicitLoadStillWorksOnTopOfEagerStrategy(): void
    {
        [$kernel, $logger] = $this->seeded();

        $user = new Select($kernel->ormFactory()->orm(), User::class);
        $user = $user->load('posts')->wherePK(1)->fetchOne();

        self::assertInstanceOf(User::class, $user);
        self::assertCount(2, $user->posts);
        self::assertCount(2, $user->tags);
    }

    /**
     * Seeds a user with two posts and two tags, then reopens a clean,
     * counted context.
     *
     * @return array{Kernel, QueryCounterLogger}
     */
    private function seeded(): array
    {
        $store = new ArrayContextStore();
        $logger = new QueryCounterLogger();
        $kernel = $this->kernel('EntityEagerLoad', store: $store, logger: $logger);

        $user = new User();
        $user->name = 'kirill';
        $user->addPost('webman-cycle-orm');
        $user->addPost('cycle-orm');
        $user->addTag('php');
        $user->addTag('orm');

        $kernel->ormFactory()->entityManager()->persist($user)->run();

        $store->destroy();
        $logger->reset();

        return [$kernel, $logger];
    }
}
