<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Integration\Inheritance;

use KLobanov\CycleOrm\Tests\Fixture\EntityJti\Document;
use KLobanov\CycleOrm\Tests\Fixture\EntityJti\Invoice;
use KLobanov\CycleOrm\Tests\Integration\CoroutineOrmTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use support\Context;

/**
 * Joined Table Inheritance: a child row is stored in its own table and
 * shares the primary key with the parent row, so one persist must write
 * both tables atomically inside any supported runtime; selects join the
 * parent columns back in.
 *
 * @internal
 */
final class JoinedTableInheritanceTest extends CoroutineOrmTestCase
{
    private const string ENTITIES = 'EntityJti';

    #[DataProvider('runtimes')]
    public function testPolymorphicPersistAndSelect(string $runtime): void
    {
        $kernel = $this->buildKernel(self::ENTITIES, 'jti-' . $runtime);
        $this->syncTables($kernel);
        $this->cleanTables($kernel, 'invoices', 'documents');

        $this->runInRuntime($runtime, static function () use ($kernel): void {
            $document = new Document();
            $document->title = 'plain';
            // The ORM auto-fills the discriminator only for child entities
            // (from the parent's CHILDREN map); a root-class row carries its
            // own role.
            $document->type = 'document';

            $invoice = new Invoice();
            $invoice->title = 'invoice-1';
            $invoice->total = 100.5;
            $invoice->type = 'invoice';

            $em = $kernel->ormFactory()->entityManager();
            $em->persist($document)->persist($invoice)->run();
        });

        Context::destroy();

        $database = $kernel->databaseManager()->database();

        // One row in the parent table per entity, the child row shares its PK.
        self::assertSame('2', (string)$database->query('SELECT COUNT(*) FROM documents')->fetchColumn());
        self::assertSame('1', (string)$database->query('SELECT COUNT(*) FROM invoices')->fetchColumn());
        self::assertSame(
            '1',
            (string)$database->query(
                'SELECT COUNT(*) FROM invoices i JOIN documents d ON i.id = d.id'
            )->fetchColumn(),
        );

        $orm = $kernel->ormFactory()->orm();

        // Polymorphic select through the parent repository.
        $documents = self::select($orm, Document::class)->orderBy('id')->fetchAll();

        self::assertCount(2, $documents);
        self::assertInstanceOf(Document::class, $documents[0]);
        self::assertNotInstanceOf(Invoice::class, $documents[0]);
        self::assertInstanceOf(Invoice::class, $documents[1]);

        // The child select joins the parent columns back in.
        $invoice = self::select($orm, Invoice::class)->fetchOne();

        self::assertInstanceOf(Invoice::class, $invoice);
        self::assertSame('invoice-1', $invoice->title);
        self::assertSame(100.5, $invoice->total);
    }
}
