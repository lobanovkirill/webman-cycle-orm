<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Integration\Inheritance;

use KLobanov\CycleOrm\Tests\Fixture\EntitySti\Employee;
use KLobanov\CycleOrm\Tests\Fixture\EntitySti\Person;
use KLobanov\CycleOrm\Tests\Integration\CoroutineOrmTestCase;
use PDO;
use PHPUnit\Framework\Attributes\DataProvider;
use support\Context;

/**
 * Single Table Inheritance: parent and child rows share the `people` table,
 * discriminated by the `type` column. The discriminator must be written by
 * the ORM inside any supported runtime, and a polymorphic select must
 * hydrate each row into its concrete class.
 *
 * @internal
 */
final class SingleTableInheritanceTest extends CoroutineOrmTestCase
{
    private const string ENTITIES = 'EntitySti';

    #[DataProvider('runtimes')]
    public function testPolymorphicPersistAndSelect(string $runtime): void
    {
        $kernel = $this->buildKernel(self::ENTITIES, 'sti-' . $runtime);
        $this->syncTables($kernel);
        $this->cleanTables($kernel, 'people');

        $this->runInRuntime($runtime, static function () use ($kernel): void {
            $person = new Person();
            $person->name = 'plain';
            // The ORM auto-fills the discriminator only for child entities
            // (from the parent's CHILDREN map); a root-class row carries its
            // own role.
            $person->type = 'person';

            $employee = new Employee();
            $employee->name = 'kirill';
            $employee->position = 'developer';

            $em = $kernel->ormFactory()->entityManager();
            $em->persist($person)->persist($employee)->run();
        });

        Context::destroy();

        $database = $kernel->databaseManager()->database();

        self::assertSame('2', (string)$database->query('SELECT COUNT(*) FROM people')->fetchColumn());

        // Both rows live in the same table, discriminated by `type`.
        $types = $database->query('SELECT DISTINCT type FROM people')->fetchAll(PDO::FETCH_COLUMN);
        self::assertCount(2, $types);

        $orm = $kernel->ormFactory()->orm();

        // Polymorphic select through the parent repository hydrates concrete
        // classes based on the discriminator.
        $people = self::select($orm, Person::class)->orderBy('id')->fetchAll();

        self::assertCount(2, $people);
        self::assertInstanceOf(Person::class, $people[0]);
        self::assertNotInstanceOf(Employee::class, $people[0]);
        self::assertInstanceOf(Employee::class, $people[1]);
        self::assertSame('developer', $people[1]->position);

        // Filtering by the discriminator value selects only the child rows.
        $employees = self::select($orm, Person::class)
            ->where('type', 'employee')
            ->fetchAll();

        self::assertCount(1, $employees);
        self::assertInstanceOf(Employee::class, $employees[0]);
        self::assertSame('kirill', $employees[0]->name);
    }
}
