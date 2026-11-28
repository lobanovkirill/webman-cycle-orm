<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Functional\Command;

use KLobanov\CycleOrm\Command\CycleCommand;
use KLobanov\CycleOrm\Kernel;
use KLobanov\CycleOrm\KernelBuilder;
use KLobanov\CycleOrm\Support\ArrayContextStore;
use KLobanov\CycleOrm\Tests\Fixture\Sqlite;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * Base class for console command tests: builds a real kernel over a SQLite
 * fixture and drives commands through the CommandTester.
 */
abstract class CommandTestCase extends TestCase
{
    protected function kernel(
        ?string $driverName = null,
        ?string $migrationsDirectory = null,
        ?string $schemaCache = null,
        string $ormMode = 'annotated',
    ): Kernel {
        $orm = [
            'mode' => $ormMode,
            'entities' => [\dirname(__DIR__, 2) . '/Fixture/Entity'],
            'schema' => [],
        ];

        if ($schemaCache !== null) {
            $orm['schema_cache'] = $schemaCache;
        }

        return new KernelBuilder(new ArrayContextStore())->build(Sqlite::settings(
            Sqlite::fileDriver($driverName ?? 'command-' . bin2hex(random_bytes(4))),
            [
                'orm' => $orm,
                'migrations' => [
                    'directory' => $migrationsDirectory ?? Sqlite::freshDirectory('cmd-migrations-' . bin2hex(random_bytes(4))),
                    'table' => 'cycle_orm_migrations',
                    'namespace' => 'CmdMigrations' . bin2hex(random_bytes(4)),
                    'safe' => true,
                ],
            ]
        ));
    }

    /**
     * @param array<string, mixed> $input
     */
    protected function runCommand(CycleCommand $command, Kernel $kernel, array $input = []): CommandTester
    {
        $command->setKernel($kernel);

        $tester = new CommandTester($command);
        $tester->execute($input);

        return $tester;
    }
}
