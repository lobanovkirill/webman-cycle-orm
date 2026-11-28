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
 * Replays executed migrations: rolls back, then executes again
 * (a port of spiral/cycle-bridge `migrate:replay`; unlike the original it
 * drives the migrator directly instead of delegating to other console commands).
 *
 * Usage: php webman cycle:migrate:replay [--all] [--force]
 */
#[AsCommand(name: 'cycle:migrate:replay', description: 'Replay (down, up) one or multiple migrations')]
final class ReplayCommand extends MigrationCommand
{
    protected function configure(): void
    {
        parent::configure();

        $this->addOption('all', 'a', InputOption::VALUE_NONE, 'Replay all executed migrations');
    }

    protected function handle(InputInterface $input, OutputInterface $output): int
    {
        if (!$this->verifyEnvironment($input, $output)) {
            return Command::FAILURE;
        }

        $this->configureMigrations();

        $all = (bool)$input->getOption('all');
        $count = $all ? PHP_INT_MAX : 1;

        $output->writeln('<comment>Rolling back executed migration(s)...</comment>');

        $rolled = 0;
        while ($count > 0 && ($migration = $this->migrator()->rollback()) !== null) {
            ++$rolled;
            --$count;

            $output->writeln(\sprintf(
                '<info>Migration <comment>%s</comment> was successfully rolled back.</info>',
                $migration->getState()->getName()
            ));
        }

        if ($rolled === 0) {
            $output->writeln('<comment>No executed migrations were found.</comment>');
        }

        $output->writeln('');

        $output->writeln('<comment>Executing outstanding migration(s)...</comment>');

        $count = $all ? PHP_INT_MAX : 1;
        while ($count > 0 && ($migration = $this->migrator()->run()) !== null) {
            --$count;

            $output->writeln(\sprintf(
                '<info>Migration <comment>%s</comment> was successfully executed.</info>',
                $migration->getState()->getName()
            ));
        }

        return Command::SUCCESS;
    }
}
