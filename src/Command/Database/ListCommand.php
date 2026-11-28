<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Command\Database;

use Cycle\Database\Driver\Driver;
use Cycle\Database\Table as DatabaseTable;
use KLobanov\CycleOrm\Command\CycleCommand;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Helper\TableSeparator;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

/**
 * Lists the configured databases with their tables and record counts
 * (a port of spiral/cycle-bridge `db:list`).
 *
 * Usage: php webman cycle:db:list [db]
 */
#[AsCommand(name: 'cycle:db:list', description: 'Get the list of available databases, their tables and record counts')]
final class ListCommand extends CycleCommand
{
    protected function configure(): void
    {
        $this->addArgument('db', InputArgument::OPTIONAL, 'Database name');
    }

    protected function handle(InputInterface $input, OutputInterface $output): int
    {
        $requested = $input->getArgument('db');

        if (\is_string($requested) && $requested !== '') {
            $names = [$requested];
        } else {
            $names = array_keys($this->kernel()->config()->getDatabases());
        }

        if ($names === []) {
            $output->writeln('<comment>No databases found.</comment>');

            return Command::SUCCESS;
        }

        $table = new Table($output);
        $table->setHeaders(['Name (ID):', 'Database:', 'Driver:', 'Prefix:', 'Status:', 'Tables:', 'Count Records:']);

        foreach ($names as $index => $name) {
            $this->describeDatabase($table, (string)$name);

            if ($index < \count($names) - 1) {
                $table->addRow(new TableSeparator());
            }
        }

        $table->render();

        return Command::SUCCESS;
    }

    private function describeDatabase(Table $table, string $name): void
    {
        $database = $this->kernel()->databaseProvider()->database($name);
        $driver = $database->getDriver();
        \assert($driver instanceof Driver);

        $header = [
            $database->getName(),
            $driver->getSource(),
            $driver->getType(),
            $database->getPrefix() !== '' ? $database->getPrefix() : '<comment>---</comment>',
        ];

        try {
            $driver->connect();
        } catch (Throwable $e) {
            $table->addRow([...$header, "<fg=red>{$e->getMessage()}</fg=red>", '<comment>---</comment>', '<comment>---</comment>']);

            return;
        }

        $header[] = '<info>connected</info>';

        $tables = $database->getTables();

        if ($tables === []) {
            $table->addRow([...$header, '<comment>no tables</comment>', '<comment>no records</comment>']);

            return;
        }

        foreach ($tables as $dbTable) {
            \assert($dbTable instanceof DatabaseTable);

            $table->addRow([...$header, $dbTable->getName(), number_format($dbTable->count())]);
            $header = ['', '', '', '', ''];
        }
    }
}
