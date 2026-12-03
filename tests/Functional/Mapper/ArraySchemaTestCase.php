<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Functional\Mapper;

use KLobanov\CycleOrm\Kernel;
use KLobanov\CycleOrm\KernelBuilder;
use KLobanov\CycleOrm\Support\ArrayContextStore;
use KLobanov\CycleOrm\Tests\Fixture\Sqlite;
use PHPUnit\Framework\TestCase;

/**
 * Base class for the mapper tests that use the plain-array schema mode
 * (`orm.mode = array`): builds a real kernel over a manually defined Cycle
 * schema — the "Manual Schema Definition" path of the Cycle ORM dynamic
 * schema docs — and creates the given tables with raw SQL (there is no
 * annotated registry to sync in this mode).
 */
abstract class ArraySchemaTestCase extends TestCase
{
    /**
     * @param array<string, mixed> $schema native Cycle ORM schema definition
     * @param non-empty-string ...$statements DDL statements creating the tables
     */
    protected function kernel(array $schema, string ...$statements): Kernel
    {
        $kernel = new KernelBuilder(new ArrayContextStore())->build(Sqlite::settings(
            Sqlite::fileDriver('mapper-' . bin2hex(random_bytes(4))),
            [
                'orm' => [
                    'mode' => 'array',
                    'schema' => $schema,
                ],
            ]
        ));

        $database = $kernel->databaseManager()->database();

        foreach ($statements as $statement) {
            $database->execute($statement);
        }

        return $kernel;
    }
}
