<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Integration\Relation;

use KLobanov\CycleOrm\Tests\Fixture\EntityRelationMorphed\MorphedComment;
use KLobanov\CycleOrm\Tests\Fixture\EntityRelationMorphed\MorphedPost;
use KLobanov\CycleOrm\Tests\Fixture\EntityRelationMorphed\MorphedUser;
use KLobanov\CycleOrm\Tests\Fixture\EntityRelationMorphed\MorphedVideo;
use KLobanov\CycleOrm\Tests\Integration\CoroutineOrmTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use support\Context;

/**
 * Morphed relations: MorphedHasMany / MorphedHasOne on the parents and
 * BelongsToMorphed on the children. One child table serves several parent
 * types, discriminated by the morph key — the writes must commit and the
 * polymorphic navigation must resolve the concrete parent class, inside any
 * supported runtime.
 *
 * @internal
 */
final class MorphedRelationTest extends CoroutineOrmTestCase
{
    private const string ENTITIES = 'EntityRelationMorphed';

    #[DataProvider('runtimes')]
    public function testMorphedHasManyWithSharedChildTable(string $runtime): void
    {
        $kernel = $this->buildKernel(self::ENTITIES, 'morphed-many-' . $runtime);
        $this->syncTables($kernel);
        $this->cleanTables($kernel, 'morph_comments', 'morph_posts', 'morph_videos');

        $this->runInRuntime($runtime, static function () use ($kernel): void {
            $post = new MorphedPost();
            $post->title = 'webman-cycle-orm';
            $post->addComment('first');
            $post->addComment('second');

            $video = new MorphedVideo();
            $video->url = 'https://example.com/tutorial.mp4';
            $video->addComment('third');

            $em = $kernel->ormFactory()->entityManager();
            $em->persist($post)->persist($video)->run();
        });

        Context::destroy();

        $database = $kernel->databaseManager()->database();

        self::assertSame('3', (string)$database->query('SELECT COUNT(*) FROM morph_comments')->fetchColumn());
        // Both parent types share the child table, discriminated by the role.
        self::assertSame(
            '2',
            (string)$database->query('SELECT COUNT(DISTINCT commentable_role) FROM morph_comments')->fetchColumn(),
        );

        $orm = $kernel->ormFactory()->orm();

        $post = self::select($orm, MorphedPost::class)
            ->load('comments')
            ->where('title', 'webman-cycle-orm')
            ->fetchOne();

        self::assertInstanceOf(MorphedPost::class, $post);
        self::assertCount(2, $post->comments);

        $video = self::select($orm, MorphedVideo::class)
            ->load('comments')
            ->where('url', 'https://example.com/tutorial.mp4')
            ->fetchOne();

        self::assertInstanceOf(MorphedVideo::class, $video);
        self::assertCount(1, $video->comments);

        // BelongsToMorphed navigation resolves the concrete parent class.
        $comment = self::select($orm, MorphedComment::class)
            ->load('commentable')
            ->where('text', 'third')
            ->fetchOne();

        self::assertInstanceOf(MorphedComment::class, $comment);
        self::assertInstanceOf(MorphedVideo::class, $comment->commentable);
        self::assertSame($video->id, $comment->commentable->getId());
    }

    #[DataProvider('runtimes')]
    public function testMorphedHasOne(string $runtime): void
    {
        $kernel = $this->buildKernel(self::ENTITIES, 'morphed-one-' . $runtime);
        $this->syncTables($kernel);
        $this->cleanTables($kernel, 'morph_avatars', 'morph_users');

        $this->runInRuntime($runtime, static function () use ($kernel): void {
            $user = new MorphedUser();
            $user->username = 'kirill';
            $user->setAvatar('/avatars/kirill.png');

            $kernel->ormFactory()->entityManager()->persist($user)->run();
        });

        Context::destroy();

        $database = $kernel->databaseManager()->database();

        self::assertSame('1', (string)$database->query('SELECT COUNT(*) FROM morph_users')->fetchColumn());
        self::assertSame('1', (string)$database->query('SELECT COUNT(*) FROM morph_avatars')->fetchColumn());

        $user = self::select($kernel->ormFactory()->orm(), MorphedUser::class)
            ->load('avatar')
            ->where('username', 'kirill')
            ->fetchOne();

        self::assertInstanceOf(MorphedUser::class, $user);
        self::assertNotNull($user->avatar);
        self::assertSame('/avatars/kirill.png', $user->avatar->url);

        // Inverse navigation: avatar -> owner (belongsToMorphed).
        self::assertInstanceOf(MorphedUser::class, $user->avatar->owner);
        self::assertSame($user->id, $user->avatar->owner->getId());
    }
}
