<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Functional\Feature;

use Cycle\ORM\Select\Repository;
use KLobanov\CycleOrm\Kernel;
use KLobanov\CycleOrm\Tests\Fixture\EntityRelation\Author;
use KLobanov\CycleOrm\Tests\Fixture\EntityRelation\Book;
use PHPUnit\Framework\Attributes\CoversNothing;

/**
 * Cycle ORM feature: the ORM select — filtering, ordering, pagination,
 * counting, eager loading and deletes through the EntityManager.
 *
 * @internal
 */
#[CoversNothing]
final class SelectQueryTest extends FeatureTestCase
{
    public function testFilteringOrderingAndPagination(): void
    {
        $kernel = $this->seed();

        /** @var Repository<Author> $repository */
        $repository = $kernel->ormFactory()->orm()->getRepository(Author::class);

        /** @var list<Author> $page */
        $page = $repository->select()
            ->where('name', 'like', 'Author%')
            ->orderBy('name', 'DESC')
            ->limit(2)
            ->offset(1)
            ->fetchAll();

        self::assertCount(2, $page);
        // DESC order is Gamma, Beta, Alpha — offset 1 + limit 2 yields these two.
        self::assertSame(['Author Beta', 'Author Alpha'], array_map(
            static fn (Author $author): string => $author->name,
            $page
        ));

        self::assertSame(3, $repository->select()->where('name', 'like', 'Author%')->count());
    }

    public function testEagerLoadingAndDeleteThroughEntityManager(): void
    {
        $kernel = $this->seed();

        /** @var Repository<Author> $repository */
        $repository = $kernel->ormFactory()->orm()->getRepository(Author::class);

        /** @var Author $author */
        $author = $repository
            ->select()
            ->where('name', 'Author Alpha')
            ->load('books')
            ->fetchOne();

        self::assertCount(2, $author->books);

        $book = $author->books[0];
        $kernel->ormFactory()->entityManager()->delete($book)->run();

        /** @var Repository<Book> $books */
        $books = $kernel->ormFactory()->orm()->getRepository(Book::class);

        // Three books were seeded; one was deleted.
        self::assertSame(2, $books->select()->count());
    }

    private function seed(): Kernel
    {
        $kernel = $this->kernel('EntityRelation');
        $em = $kernel->ormFactory()->entityManager();

        foreach (['Author Alpha' => ['Book A1', 'Book A2'], 'Author Beta' => ['Book B1'], 'Author Gamma' => []] as $name => $titles) {
            $author = new Author();
            $author->name = $name;

            foreach ($titles as $title) {
                $author->addBook($title);
            }

            $em->persist($author);
        }

        $em->run();

        return $kernel;
    }
}
