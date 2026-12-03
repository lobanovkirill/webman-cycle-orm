<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Functional\Mapper;

use Cycle\ORM\Reference\Reference;
use KLobanov\CycleOrm\Support\ArrayContextStore;
use KLobanov\CycleOrm\Tests\Fixture\EntityPromise\Post;
use KLobanov\CycleOrm\Tests\Fixture\EntityPromise\User;
use KLobanov\CycleOrm\Tests\Fixture\Reference\UserIdReference;
use KLobanov\CycleOrm\Tests\Functional\Feature\FeatureTestCase;

/**
 * References (the Cycle ORM mapper-reference docs): a belongs-to relation
 * can be persisted pointing at a not-loaded entity — either through the
 * generic {@see Reference} or through a custom {@see ReferenceInterface}
 * implementation.
 *
 * @internal
 */
final class ReferenceTest extends FeatureTestCase
{
    public function testPersistThroughGenericAndCustomReferences(): void
    {
        $store = new ArrayContextStore();
        $kernel = $this->kernel('EntityPromise', store: $store);
        $entityManager = $kernel->ormFactory()->entityManager();

        $user = new User();
        $user->name = 'kirill';
        $entityManager->persist($user)->run();

        $post = new Post();
        $post->title = 'with generic reference';
        $post->user = new Reference('user', ['id' => $user->id]);
        $entityManager->persist($post)->run();

        $anotherPost = new Post();
        $anotherPost->title = 'with custom reference';
        $anotherPost->user = new UserIdReference($user->id);
        $entityManager->persist($anotherPost)->run();

        $database = $kernel->databaseManager()->database();

        // Both posts point at the existing user; no extra user row appeared.
        self::assertSame('1', (string)$database->query('SELECT COUNT(*) FROM users')->fetchColumn());
        self::assertSame(
            '2',
            (string)$database->query('SELECT COUNT(*) FROM posts WHERE user_id = ' . $user->id)->fetchColumn(),
        );

        // Loading the relation resolves the references into the real entity;
        // a fresh context (fresh heap) forces a database read instead of the
        // identity map returning the in-memory Reference.
        $store->destroy();

        $found = $kernel->ormFactory()->orm()->getRepository(Post::class)->findByPK($post->id);

        self::assertInstanceOf(Post::class, $found);
        self::assertInstanceOf(User::class, $found->user);
        self::assertSame('kirill', $found->user->name);
    }
}
