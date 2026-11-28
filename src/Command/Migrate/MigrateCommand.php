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
 * Executes outstanding migrations (a port of spiral/cycle-bridge `migrate`).
 *
 * Usage: php webman cycle:migrate [--one] [--force]
 */
#[AsCommand(name: 'cycle:migrate', description: 'Execute one or multiple outstanding migrations')]
final class MigrateCommand extends MigrationCommand
{
    protected function configure(): void
    {
        parent::configure();

        $this->addOption('one', 'o', InputOption::VALUE_NONE, 'Execute only one (first) migration');
    }

    protected function handle(InputInterface $input, OutputInterface $output): int
    {
        if (!$this->verifyEnvironment($input, $output)) {
            return Command::FAILURE;
        }

        $this->configureMigrations();

        $found = false;
        $count = $input->getOption('one') ? 1 : PHP_INT_MAX;

        while ($count > 0 && ($migration = $this->migrator()->run()) !== null) {
            $found = true;
            --$count;

            $output->writeln(\sprintf(
                '<info>Migration <comment>%s</comment> was successfully executed.</info>',
                $migration->getState()->getName()
            ));
        }

        if (!$found) {
            $output->writeln('<error>No outstanding migrations were found.</error>');
        }

        return Command::SUCCESS;
    }
}
