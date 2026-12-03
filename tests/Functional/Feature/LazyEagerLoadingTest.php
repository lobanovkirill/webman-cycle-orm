<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Functional\Feature;

use Cycle\ORM\Select;
use KLobanov\CycleOrm\Kernel;
use KLobanov\CycleOrm\Support\ArrayContextStore;
use KLobanov\CycleOrm\Tests\Fixture\EntityPromise\Post;
use KLobanov\CycleOrm\Tests\Fixture\EntityPromise\User;
use KLobanov\CycleOrm\Tests\Fixture\EntityRelation\Author;
use KLobanov\CycleOrm\Tests\Fixture\QueryCounterLogger;

/**
 * Lazy vs eager relation loading of the default proxy mapper, observed
 * through the driver query log ({@see QueryCounterLogger}):
 *
 *  - lazy: fetching the parent issues no relation query; the first property
 *    access resolves the promise with exactly one extra query, repeated
 *    accesses reuse the loaded value;
 *  - eager (`Select::load()`): the relation is loaded upfront and property
 *    access adds zero queries.
 *
 * @internal
 */
final class LazyEagerLoadingTest extends FeatureTestCase
{
    public function testLazyHasManyLoadsOnFirstAccess(): void
    {
        [$kernel, $store, $logger] = $this->seededAuthors();

        $author = $kernel->ormFactory()->orm()->getRepository(Author::class)->findByPK(1);

        self::assertInstanceOf(Author::class, $author);
        self::assertSame(1, $logger->count(), 'fetching the parent must not load the collection');
        self::assertSame(0, $logger->count('books'));

        // First access resolves the promise: exactly one query against books.
        self::assertCount(2, $author->books);
        self::assertSame(2, $logger->count());
        self::assertSame(1, $logger->count('books'));

        // The promise is resolved once; repeated access hits no database.
        self::assertCount(2, $author->books);
        self::assertSame(2, $logger->count());
    }

    public function testEagerHasManyLoadsUpfront(): void
    {
        [$kernel, $store, $logger] = $this->seededAuthors();

        $author = new Select($kernel->ormFactory()->orm(), Author::class);
        $author = $author->load('books')->wherePK(1)->fetchOne();

        self::assertInstanceOf(Author::class, $author);
        self::assertSame(1, $logger->count('books'), 'load() must fetch the collection upfront');
        $queriesAfterLoad = $logger->count();

        // The collection is already materialized: access adds no queries.
        self::assertCount(2, $author->books);
        self::assertSame($queriesAfterLoad, $logger->count());
    }

    public function testLazyBelongsToLoadsOnFirstAccess(): void
    {
        [$kernel, $store, $logger] = $this->seededPosts();

        $post = $kernel->ormFactory()->orm()->getRepository(Post::class)->findByPK(1);

        self::assertInstanceOf(Post::class, $post);
        self::assertSame(0, $logger->count('users'), 'fetching the post must not load the author');

        self::assertInstanceOf(User::class, $post->user);
        self::assertSame('kirill', $post->user->name);
        self::assertSame(1, $logger->count('users'));

        // Resolved once, reused afterwards.
        self::assertSame('kirill', $post->user->name);
        self::assertSame(1, $logger->count('users'));
    }

    public function testEagerBelongsToLoadsUpfront(): void
    {
        [$kernel, $store, $logger] = $this->seededPosts();

        $post = new Select($kernel->ormFactory()->orm(), Post::class);
        $post = $post->load('user')->wherePK(1)->fetchOne();

        self::assertInstanceOf(Post::class, $post);
        self::assertSame(1, $logger->count('users'), 'load() must fetch the relation upfront');
        $queriesAfterLoad = $logger->count();

        self::assertInstanceOf(User::class, $post->user);
        self::assertSame('kirill', $post->user->name);
        self::assertSame($queriesAfterLoad, $logger->count());
    }

    /**
     * Seeds an author with two books and reopens a clean, counted context.
     *
     * @return array{Kernel, ArrayContextStore, QueryCounterLogger}
     */
    private function seededAuthors(): array
    {
        $store = new ArrayContextStore();
        $logger = new QueryCounterLogger();
        $kernel = $this->kernel('EntityRelation', store: $store, logger: $logger);

        $author = new Author();
        $author->name = 'kirill';
        $author->addBook('webman-cycle-orm');
        $author->addBook('cycle-orm');

        $kernel->ormFactory()->entityManager()->persist($author)->run();

        // A fresh context: new connection and ORM heap, counted from zero.
        $store->destroy();
        $logger->reset();

        return [$kernel, $store, $logger];
    }

    /**
     * Seeds a user with one post and reopens a clean, counted context.
     *
     * @return array{Kernel, ArrayContextStore, QueryCounterLogger}
     */
    private function seededPosts(): array
    {
        $store = new ArrayContextStore();
        $logger = new QueryCounterLogger();
        $kernel = $this->kernel('EntityPromise', store: $store, logger: $logger);

        $user = new User();
        $user->name = 'kirill';

        $post = new Post();
        $post->title = 'lazy';
        $post->user = $user;

        $kernel->ormFactory()->entityManager()->persist($user)->persist($post)->run();

        $store->destroy();
        $logger->reset();

        return [$kernel, $store, $logger];
    }
}
