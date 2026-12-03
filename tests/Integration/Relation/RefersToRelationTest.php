<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Integration\Relation;

use KLobanov\CycleOrm\Tests\Fixture\EntityRelationRefersTo\RefAuthor;
use KLobanov\CycleOrm\Tests\Fixture\EntityRelationRefersTo\RefBook;
use KLobanov\CycleOrm\Tests\Integration\CoroutineOrmTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use support\Context;

/**
 * RefersTo: the deferred counterpart of BelongsTo. The reference is written
 * by a follow-up update after both rows exist, so the pair must survive the
 * runtime's lease lifecycle exactly like a cascade persist.
 *
 * @internal
 */
final class RefersToRelationTest extends CoroutineOrmTestCase
{
    private const string ENTITIES = 'EntityRelationRefersTo';

    #[DataProvider('runtimes')]
    public function testCascadePersistAndLoad(string $runtime): void
    {
        $kernel = $this->buildKernel(self::ENTITIES, 'refers-to-' . $runtime);
        $this->syncTables($kernel);
        $this->cleanTables($kernel, 'ref_books', 'ref_authors');

        $this->runInRuntime($runtime, static function () use ($kernel): void {
            $author = new RefAuthor();
            $author->name = 'kirill';

            $book = new RefBook();
            $book->title = 'webman-cycle-orm';
            $book->author = $author;

            $kernel->ormFactory()->entityManager()->persist($book)->run();
        });

        Context::destroy();

        $database = $kernel->databaseManager()->database();

        self::assertSame('1', (string)$database->query('SELECT COUNT(*) FROM ref_authors')->fetchColumn());
        self::assertSame('1', (string)$database->query('SELECT COUNT(*) FROM ref_books')->fetchColumn());
        self::assertSame(
            '1',
            (string)$database->query(
                'SELECT COUNT(*) FROM ref_books b JOIN ref_authors a ON b.author_id = a.id'
            )->fetchColumn(),
        );

        $book = self::select($kernel->ormFactory()->orm(), RefBook::class)
            ->load('author')
            ->where('title', 'webman-cycle-orm')
            ->fetchOne();

        self::assertInstanceOf(RefBook::class, $book);
        self::assertInstanceOf(RefAuthor::class, $book->author);
        self::assertSame('kirill', $book->author->name);
    }
}
