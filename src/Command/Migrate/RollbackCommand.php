<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Command\Migrate;

use KLobanov\CycleOrm\Command\MigrationCommand;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Rolls back executed migrations — one by default, all with `--all`
 * (a port of spiral/cycle-bridge `migrate:rollback`).
 *
 * Usage: php webman cycle:migrate:rollback [--all] [--force]
 */
#[AsCommand(name: 'cycle:migrate:rollback', description: 'Rollback one (default) or multiple migrations')]
final class RollbackCommand extends MigrationCommand
{
    protected function configure(): void
    {
        parent::configure();

        $this->addOption('all', 'a', InputOption::VALUE_NONE, 'Rollback all executed migrations');
    }

    protected function handle(InputInterface $input, OutputInterface $output): int
    {
        if (!$this->verifyEnvironment($input, $output)) {
            return Command::FAILURE;
        }

        $this->configureMigrations();

        $found = false;
        $count = !$input->getOption('all') ? 1 : PHP_INT_MAX;

        while ($count > 0 && ($migration = $this->migrator()->rollback()) !== null) {
            $found = true;
            --$count;

            $output->writeln(\sprintf(
                '<info>Migration <comment>%s</comment> was successfully rolled back.</info>',
                $migration->getState()->getName()
            ));
        }

        if (!$found) {
            $output->writeln('<error>No executed migrations were found.</error>');
        }

        return Command::SUCCESS;
    }
}
