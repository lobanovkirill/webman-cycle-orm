<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Command;

use Cycle\Migrations\Config\MigrationConfig;
use Cycle\Migrations\Migrator;
use Symfony\Component\Console\Helper\QuestionHelper;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\ConfirmationQuestion;

/**
 * Shared plumbing for the `cycle:migrate:*` family (a port of spiral/cycle-bridge
 * `Migrate\AbstractCommand`): tracking-table verification and the safe/force
 * environment gate before running or rolling migrations back.
 */
abstract class MigrationCommand extends CycleCommand
{
    protected function configure(): void
    {
        $this->addOption('force', 'f', InputOption::VALUE_NONE, 'Skip the safe environment confirmation');
    }

    protected function migrator(): Migrator
    {
        return $this->kernel()->migrations()->migrator();
    }

    protected function migrationConfig(): MigrationConfig
    {
        return $this->kernel()->migrations()->config();
    }

    /**
     * Creates the migrations tracking table through the plugin's migration
     * factory — the native {@see Migrator::configure()} only supports the
     * stock Cycle DatabaseManager, not this package's coroutine-safe provider.
     */
    protected function configureMigrations(): void
    {
        $this->kernel()->migrations()->configure();
    }

    /**
     * True when every configured database has the migrations tracking table.
     */
    protected function verifyConfigured(InputInterface $input, OutputInterface $output): bool
    {
        if ($this->kernel()->migrations()->isConfigured()) {
            return true;
        }

        $output->writeln(
            "<error>Migrations are not configured yet, run 'php webman cycle:migrate:init' first.</error>"
        );

        return false;
    }

    /**
     * Gate for destructive operations: allowed with `--force`, when the
     * `migrations.safe` config flag is on, or after an interactive confirmation.
     */
    protected function verifyEnvironment(InputInterface $input, OutputInterface $output): bool
    {
        if ($this->isForce($input) || $this->migrationConfig()->isSafe()) {
            return true;
        }

        $output->writeln('<error>Confirmation is required to run migrations!</error>');

        $helper = $this->getHelper('question');
        \assert($helper instanceof QuestionHelper);
        $answer = $helper->ask(
            $input,
            $output,
            new ConfirmationQuestion('<question>Would you like to continue? (y/N)</question> ', false)
        );

        if (!$answer || !$input->isInteractive()) {
            $output->writeln('<comment>Cancelling operation...</comment>');

            return false;
        }

        return true;
    }

    protected function isForce(InputInterface $input): bool
    {
        return (bool)$input->getOption('force');
    }
}
