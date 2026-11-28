<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Command\Database;

use Cycle\Database\Database;
use Cycle\Database\DatabaseInterface;
use Cycle\Database\Driver\DriverInterface;
use Cycle\Database\Exception\DBALException;
use Cycle\Database\Injection\FragmentInterface;
use Cycle\Database\Query\QueryParameters;
use Cycle\Database\Schema\AbstractColumn;
use Cycle\Database\Schema\AbstractForeignKey;
use Cycle\Database\Schema\AbstractIndex;
use Cycle\Database\Schema\AbstractTable;
use Cycle\Database\Table;
use DateTimeInterface;
use KLobanov\CycleOrm\Command\CycleCommand;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\Table as ConsoleTable;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Describes a table schema — columns, indexes and foreign keys
 * (a port of spiral/cycle-bridge `db:table`).
 *
 * Usage: php webman cycle:db:table <table> [--database=default]
 */
#[AsCommand(name: 'cycle:db:table', description: 'Describe the table schema of a specific database')]
final class TableCommand extends CycleCommand
{
    private const string SKIP = '<comment>---</comment>';

    protected function configure(): void
    {
        $this
            ->addArgument('table', InputArgument::REQUIRED, 'Table name')
            ->addOption('database', null, InputOption::VALUE_OPTIONAL, 'Source database', 'default');
    }

    protected function handle(InputInterface $input, OutputInterface $output): int
    {
        $databaseOption = (string)$input->getOption('database');
        \assert($databaseOption !== '');

        $tableName = (string)$input->getArgument('table');
        \assert($tableName !== '');

        $database = $this->kernel()->databaseProvider()->database($databaseOption);
        $table = $database->table($tableName);
        \assert($table instanceof Table);
        $schema = $table->getSchema();

        if (!$schema->exists()) {
            throw new DBALException("Table {$database->getName()}.{$tableName} does not exist.");
        }

        $output->writeln(\sprintf("\n<fg=cyan>Columns of </fg=cyan><comment>%s.%s</comment>:\n", $database->getName(), $tableName));

        $this->describeColumns($output, $schema);

        if ($schema->getIndexes() !== []) {
            $this->describeIndexes($output, $database, $tableName, $schema->getIndexes());
        }

        if ($schema->getForeignKeys() !== []) {
            $this->describeForeignKeys($output, $database, $tableName, $schema->getForeignKeys());
        }

        $output->writeln('');

        return Command::SUCCESS;
    }

    /**
     * @param array<AbstractIndex> $indexes
     */
    private function describeIndexes(OutputInterface $output, DatabaseInterface $database, string $tableName, array $indexes): void
    {
        $output->writeln(\sprintf("\n<fg=cyan>Indexes of </fg=cyan><comment>%s.%s</comment>:\n", $database->getName(), $tableName));

        $table = new ConsoleTable($output);
        $table->setHeaders(['Name:', 'Type:', 'Columns:']);

        foreach ($indexes as $index) {
            $table->addRow([
                $index->getName(),
                $index->isUnique() ? 'UNIQUE INDEX' : 'INDEX',
                implode(', ', $index->getColumns()),
            ]);
        }

        $table->render();
    }

    /**
     * @param array<AbstractForeignKey> $foreignKeys
     */
    private function describeForeignKeys(OutputInterface $output, DatabaseInterface $database, string $tableName, array $foreignKeys): void
    {
        $output->writeln(\sprintf("\n<fg=cyan>Foreign Keys of </fg=cyan><comment>%s.%s</comment>:\n", $database->getName(), $tableName));

        $table = new ConsoleTable($output);
        $table->setHeaders(['Name:', 'Column:', 'Foreign Table:', 'Foreign Column:', 'On Delete:', 'On Update:']);

        foreach ($foreignKeys as $reference) {
            $table->addRow([
                $reference->getName(),
                implode(', ', $reference->getColumns()),
                $reference->getForeignTable(),
                implode(', ', $reference->getForeignKeys()),
                $reference->getDeleteRule(),
                $reference->getUpdateRule(),
            ]);
        }

        $table->render();
    }

    private function describeColumns(OutputInterface $output, AbstractTable $schema): void
    {
        $table = new ConsoleTable($output);
        $table->setHeaders(['Column:', 'Database Type:', 'Abstract Type:', 'PHP Type:', 'Default Value:']);

        foreach ($schema->getColumns() as $column) {
            $name = $column->getName();

            if (\in_array($column->getName(), $schema->getPrimaryKeys(), true)) {
                $name = "<fg=magenta>{$name}</fg=magenta>";
            }

            $table->addRow([
                $name,
                $this->describeType($column),
                $this->describeAbstractType($column),
                $column->getType(),
                $this->describeDefaultValue($column, $schema->getDriver()) ?? self::SKIP,
            ]);
        }

        $table->render();
    }

    private function describeType(AbstractColumn $column): string
    {
        $type = $column->getType();

        if ($column->getSize() > 0) {
            $type .= " ({$column->getSize()})";
        }

        if ($column->getAbstractType() === 'decimal') {
            $type .= " ({$column->getPrecision()}, {$column->getScale()})";
        }

        return $type;
    }

    private function describeAbstractType(AbstractColumn $column): string
    {
        $abstractType = $column->getAbstractType();

        if (\in_array($abstractType, ['primary', 'bigPrimary'], true)) {
            $abstractType = "<fg=magenta>{$abstractType}</fg=magenta>";
        }

        return $abstractType;
    }

    private function describeDefaultValue(AbstractColumn $column, DriverInterface $driver): mixed
    {
        $defaultValue = $column->getDefaultValue();

        if ($defaultValue instanceof FragmentInterface) {
            $value = $driver->getQueryCompiler()->compile(new QueryParameters(), '', $defaultValue);

            return "<info>{$value}</info>";
        }

        if ($defaultValue instanceof DateTimeInterface) {
            return $defaultValue->format('c');
        }

        return $defaultValue;
    }
}
