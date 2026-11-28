<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Command\Migrate;

use Cycle\Migrations\State;
use KLobanov\CycleOrm\Command\MigrationCommand;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Lists all available migrations and their statuses (a port of spiral/cycle-bridge
 * `migrate:status`).
 *
 * Usage: php webman cycle:migrate:status
 */
#[AsCommand(name: 'cycle:migrate:status', description: 'Get the list of all available migrations and their statuses')]
final class StatusCommand extends MigrationCommand
{
    private const string PENDING = '<fg=red>not executed yet</fg=red>';

    protected function handle(InputInterface $input, OutputInterface $output): int
    {
        $this->configureMigrations();

        if ($this->migrator()->getMigrations() === []) {
            $output->writeln('<comment>No migrations were found.</comment>');

            return Command::SUCCESS;
        }

        $table = new Table($output);
        $table->setHeaders(['Migration', 'Created at', 'Executed at']);

        foreach ($this->migrator()->getMigrations() as $migration) {
            $state = $migration->getState();
            $executedAt = $state->getTimeExecuted();

            $table->addRow([
                $state->getName(),
                $state->getTimeCreated()->format('Y-m-d H:i:s'),
                $state->getStatus() === State::STATUS_PENDING || $executedAt === null
                    ? self::PENDING
                    : '<info>' . $executedAt->format('Y-m-d H:i:s') . '</info>',
            ]);
        }

        $table->render();

        return Command::SUCCESS;
    }
}
