<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Integration\Relation;

use KLobanov\CycleOrm\Tests\Fixture\EntityRelation\Author;
use KLobanov\CycleOrm\Tests\Fixture\EntityRelation\Book;
use KLobanov\CycleOrm\Tests\Integration\CoroutineOrmTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use support\Context;

/**
 * BelongsTo: a child persisted against an already-existing parent must store
 * the parent's key, and the relation must load back through a fresh ORM heap
 * — inside any supported runtime.
 *
 * @internal
 */
final class BelongsToRelationTest extends CoroutineOrmTestCase
{
    private const string ENTITIES = 'EntityRelation';

    #[DataProvider('runtimes')]
    public function testPersistAgainstExistingParentAndLoad(string $runtime): void
    {
        $kernel = $this->buildKernel(self::ENTITIES, 'belongs-to-' . $runtime);
        $this->syncTables($kernel);
        $this->cleanTables($kernel, 'books', 'authors');

        $this->runInRuntime($runtime, static function () use ($kernel): void {
            $author = new Author();
            $author->name = 'kirill';

            $kernel->ormFactory()->entityManager()->persist($author)->run();
        });

        Context::destroy();

        $this->runInRuntime($runtime, static function () use ($kernel): void {
            $author = self::select($kernel->ormFactory()->orm(), Author::class)
                ->where('name', 'kirill')
                ->fetchOne();

            self::assertInstanceOf(Author::class, $author);

            $book = new Book();
            $book->title = 'webman-cycle-orm';
            $book->author = $author;

            $kernel->ormFactory()->entityManager()->persist($book)->run();
        });

        Context::destroy();

        $database = $kernel->databaseManager()->database();

        self::assertSame('1', (string)$database->query('SELECT COUNT(*) FROM books')->fetchColumn());
        self::assertSame(
            '1',
            (string)$database->query(
                'SELECT COUNT(*) FROM books b JOIN authors a ON b.author_id = a.id'
            )->fetchColumn(),
        );

        $book = self::select($kernel->ormFactory()->orm(), Book::class)
            ->load('author')
            ->where('title', 'webman-cycle-orm')
            ->fetchOne();

        self::assertInstanceOf(Book::class, $book);
        self::assertInstanceOf(Author::class, $book->author);
        self::assertSame('kirill', $book->author->name);
    }
}
