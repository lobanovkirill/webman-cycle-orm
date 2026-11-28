<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Command\Migrate;

use KLobanov\CycleOrm\Command\MigrationCommand;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Creates the migrations tracking table in every configured database.
 *
 * Usage: php webman cycle:migrate:init
 */
#[AsCommand(name: 'cycle:migrate:init', description: 'Create the migrations tracking table if it does not exist')]
final class InitCommand extends MigrationCommand
{
    protected function handle(InputInterface $input, OutputInterface $output): int
    {
        $this->kernel()->migrations()->configure();

        $output->writeln('<info>Migration table was successfully created.</info>');

        return Command::SUCCESS;
    }
}
