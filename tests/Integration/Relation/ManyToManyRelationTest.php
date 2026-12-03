<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Integration\Relation;

use KLobanov\CycleOrm\Tests\Fixture\EntityRelationManyToMany\Article;
use KLobanov\CycleOrm\Tests\Fixture\EntityRelationManyToMany\Tag;
use KLobanov\CycleOrm\Tests\Integration\CoroutineOrmTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use support\Context;

/**
 * ManyToMany: the pivot rows must be created and removed by the ORM inside
 * any supported runtime, and the relation must load from both sides through
 * a fresh ORM heap.
 *
 * @internal
 */
final class ManyToManyRelationTest extends CoroutineOrmTestCase
{
    private const string ENTITIES = 'EntityRelationManyToMany';

    #[DataProvider('runtimes')]
    public function testCascadePersistAndLoadFromBothSides(string $runtime): void
    {
        $kernel = $this->buildKernel(self::ENTITIES, 'many-to-many-' . $runtime);
        $this->syncTables($kernel);
        $this->cleanTables($kernel, 'm2m_article_tags', 'm2m_tags', 'm2m_articles');

        $this->runInRuntime($runtime, static function () use ($kernel): void {
            $article = new Article();
            $article->title = 'webman-cycle-orm';
            $article->addTag('php');
            $article->addTag('orm');

            $kernel->ormFactory()->entityManager()->persist($article)->run();
        });

        Context::destroy();

        $database = $kernel->databaseManager()->database();

        self::assertSame('1', (string)$database->query('SELECT COUNT(*) FROM m2m_articles')->fetchColumn());
        self::assertSame('2', (string)$database->query('SELECT COUNT(*) FROM m2m_tags')->fetchColumn());
        self::assertSame('2', (string)$database->query('SELECT COUNT(*) FROM m2m_article_tags')->fetchColumn());

        $orm = $kernel->ormFactory()->orm();

        $article = self::select($orm, Article::class)
            ->load('tags')
            ->where('title', 'webman-cycle-orm')
            ->fetchOne();

        self::assertInstanceOf(Article::class, $article);
        self::assertCount(2, $article->tags);

        // Inverse side: tag -> articles.
        $tag = self::select($orm, Tag::class)
            ->load('articles')
            ->where('name', 'php')
            ->fetchOne();

        self::assertInstanceOf(Tag::class, $tag);
        self::assertCount(1, $tag->articles);
        self::assertSame('webman-cycle-orm', $tag->articles[0]->title);
    }

    #[DataProvider('runtimes')]
    public function testRemovingAItemDeletesOnlyThePivotRow(string $runtime): void
    {
        $kernel = $this->buildKernel(self::ENTITIES, 'many-to-many-remove-' . $runtime);
        $this->syncTables($kernel);
        $this->cleanTables($kernel, 'm2m_article_tags', 'm2m_tags', 'm2m_articles');

        $this->runInRuntime($runtime, static function () use ($kernel): void {
            $article = new Article();
            $article->title = 'webman-cycle-orm';
            $article->addTag('php');
            $article->addTag('orm');

            $kernel->ormFactory()->entityManager()->persist($article)->run();
        });

        Context::destroy();

        $this->runInRuntime($runtime, static function () use ($kernel): void {
            $article = self::select($kernel->ormFactory()->orm(), Article::class)
                ->load('tags')
                ->where('title', 'webman-cycle-orm')
                ->fetchOne();

            self::assertInstanceOf(Article::class, $article);
            self::assertCount(2, $article->tags);

            $article->removeTag($article->tags[0]);

            $kernel->ormFactory()->entityManager()->persist($article)->run();
        });

        Context::destroy();

        $database = $kernel->databaseManager()->database();

        // The pivot row is gone; the tag entity itself must survive.
        self::assertSame('1', (string)$database->query('SELECT COUNT(*) FROM m2m_article_tags')->fetchColumn());
        self::assertSame('2', (string)$database->query('SELECT COUNT(*) FROM m2m_tags')->fetchColumn());
    }
}
