<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Integration\Relation;

use KLobanov\CycleOrm\Tests\Fixture\EntityRelation\Author;
use KLobanov\CycleOrm\Tests\Integration\CoroutineOrmTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use support\Context;

/**
 * HasMany: cascade-persisted children must commit atomically inside any
 * supported runtime; the collection loads through a fresh ORM heap, and an
 * update-path persist (adding a child to an existing parent) keeps the
 * foreign keys consistent.
 *
 * @internal
 */
final class HasManyRelationTest extends CoroutineOrmTestCase
{
    private const string ENTITIES = 'EntityRelation';

    #[DataProvider('runtimes')]
    public function testCascadePersistAndLoad(string $runtime): void
    {
        $kernel = $this->buildKernel(self::ENTITIES, 'has-many-' . $runtime);
        $this->syncTables($kernel);
        $this->cleanTables($kernel, 'books', 'authors');

        $this->runInRuntime($runtime, static function () use ($kernel): void {
            $author = new Author();
            $author->name = 'kirill';
            $author->addBook('webman-cycle-orm');
            $author->addBook('cycle-orm');

            $kernel->ormFactory()->entityManager()->persist($author)->run();
        });

        Context::destroy();

        $database = $kernel->databaseManager()->database();

        self::assertSame('1', (string)$database->query('SELECT COUNT(*) FROM authors')->fetchColumn());
        self::assertSame('2', (string)$database->query('SELECT COUNT(*) FROM books')->fetchColumn());
        self::assertSame(
            '2',
            (string)$database->query(
                'SELECT COUNT(*) FROM books b JOIN authors a ON b.author_id = a.id'
            )->fetchColumn(),
        );

        $author = self::select($kernel->ormFactory()->orm(), Author::class)
            ->load('books')
            ->where('name', 'kirill')
            ->fetchOne();

        self::assertInstanceOf(Author::class, $author);
        self::assertCount(2, $author->books);
    }

    #[DataProvider('runtimes')]
    public function testAddingAChildToAnExistingParent(string $runtime): void
    {
        $kernel = $this->buildKernel(self::ENTITIES, 'has-many-update-' . $runtime);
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
                ->load('books')
                ->where('name', 'kirill')
                ->fetchOne();

            self::assertInstanceOf(Author::class, $author);

            $author->addBook('webman-cycle-orm');

            $kernel->ormFactory()->entityManager()->persist($author)->run();
        });

        Context::destroy();

        $database = $kernel->databaseManager()->database();

        self::assertSame('1', (string)$database->query('SELECT COUNT(*) FROM authors')->fetchColumn());
        self::assertSame('1', (string)$database->query('SELECT COUNT(*) FROM books')->fetchColumn());
        self::assertSame(
            '1',
            (string)$database->query(
                'SELECT COUNT(*) FROM books b JOIN authors a ON b.author_id = a.id'
            )->fetchColumn(),
        );
    }
}
