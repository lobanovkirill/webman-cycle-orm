<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Functional\Mapper;

use KLobanov\CycleOrm\Support\ArrayContextStore;
use KLobanov\CycleOrm\Tests\Fixture\EntityPromise\Post;
use KLobanov\CycleOrm\Tests\Fixture\EntityPromise\User;
use KLobanov\CycleOrm\Tests\Functional\Feature\FeatureTestCase;

/**
 * Promise loading of the default proxy mapper: a relation property typed
 * `User|ReferenceInterface` is hydrated with an unresolved promise and the
 * entity is fetched lazily on the first property access.
 *
 * @internal
 */
final class PromiseTest extends FeatureTestCase
{
    public function testLazyRelationResolutionThroughPromise(): void
    {
        $store = new ArrayContextStore();
        $kernel = $this->kernel('EntityPromise', store: $store);

        $user = new User();
        $user->name = 'kirill';

        $post = new Post();
        $post->title = 'lazy';
        $post->user = $user;

        $entityManager = $kernel->ormFactory()->entityManager();
        $entityManager->persist($user)->persist($post)->run();

        // A fresh context: new ORM heap, nothing pre-loaded.
        $store->destroy();

        $found = $kernel->ormFactory()->orm()->getRepository(Post::class)->findByPK($post->id);

        self::assertInstanceOf(Post::class, $found);

        // First access resolves the promise and loads the user lazily.
        self::assertInstanceOf(User::class, $found->user);
        self::assertSame('kirill', $found->user->name);
    }
}
