<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Integration\Relation;

use KLobanov\CycleOrm\Tests\Fixture\EntityRelationOneToOne\Passport;
use KLobanov\CycleOrm\Tests\Fixture\EntityRelationOneToOne\Person;
use KLobanov\CycleOrm\Tests\Integration\CoroutineOrmTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use support\Context;

/**
 * HasOne (+ inverse BelongsTo): a cascade-persisted one-to-one pair must
 * commit atomically inside any supported runtime, and the relation must
 * load in both directions through a fresh ORM heap.
 *
 * @internal
 */
final class HasOneRelationTest extends CoroutineOrmTestCase
{
    private const string ENTITIES = 'EntityRelationOneToOne';

    #[DataProvider('runtimes')]
    public function testCascadePersistAndLoad(string $runtime): void
    {
        $kernel = $this->buildKernel(self::ENTITIES, 'has-one-' . $runtime);
        $this->syncTables($kernel);
        $this->cleanTables($kernel, 'oo_passports', 'oo_persons');

        $this->runInRuntime($runtime, static function () use ($kernel): void {
            $person = new Person();
            $person->name = 'kirill';
            $person->setPassport('AB-123456');

            $kernel->ormFactory()->entityManager()->persist($person)->run();
        });

        // End the coroutine's context: the lease must have been released by
        // commit, so a fresh connection sees the whole graph.
        Context::destroy();

        $database = $kernel->databaseManager()->database();

        self::assertSame('1', (string)$database->query('SELECT COUNT(*) FROM oo_persons')->fetchColumn());
        self::assertSame('1', (string)$database->query('SELECT COUNT(*) FROM oo_passports')->fetchColumn());
        self::assertSame(
            '1',
            (string)$database->query(
                'SELECT COUNT(*) FROM oo_passports p JOIN oo_persons pe ON p.person_id = pe.id'
            )->fetchColumn(),
        );

        // Load through a fresh ORM heap (the persist above populated the
        // coroutine's heap, which must not leak into this context).
        $person = self::select($kernel->ormFactory()->orm(), Person::class)
            ->load('passport')
            ->where('name', 'kirill')
            ->fetchOne();

        self::assertInstanceOf(Person::class, $person);
        self::assertInstanceOf(Passport::class, $person->passport);
        self::assertSame('AB-123456', $person->passport->number);

        // Inverse navigation: passport -> person.
        self::assertSame($person->id, $person->passport->person->id);
    }
}
