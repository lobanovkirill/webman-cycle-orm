<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Fixture\EntityRelation;

use Cycle\Annotated\Annotation\Column;
use Cycle\Annotated\Annotation\Entity;
use Cycle\Annotated\Annotation\Relation\HasMany;
use Cycle\Annotated\Annotation\Relation\Inverse;

/**
 * Parent side of a cascade-persisted has-many pair: the child mapper is
 * created in the middle of `EntityManager::run()` (during the UnitOfWork
 * walk), which is exactly the moment the fiber-safety regression test needs.
 */
#[Entity(table: 'authors')]
class Author
{
    #[Column(type: 'primary')]
    public int $id;

    #[Column(type: 'string')]
    public string $name;

    /** @var array<Book> */
    #[HasMany(target: Book::class, inverse: new Inverse(as: 'author', type: 'belongsTo'))]
    public array $books = [];

    public function addBook(string $title): Book
    {
        $book = new Book();
        $book->title = $title;
        $book->author = $this;
        $this->books[] = $book;

        return $book;
    }
}
