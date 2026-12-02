<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Command;

use Cycle\Database\Schema\AbstractTable;
use Cycle\Schema\Generator\SyncTables;
use Cycle\Schema\Registry;
use KLobanov\CycleOrm\Schema\RegistryResolver;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\QuestionHelper;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\ConfirmationQuestion;

/**
 * Creates or alters database tables to match the compiled ORM schema
 * (the SyncTables pipeline, like Spiral's schema sync).
 *
 * Usage: php webman cycle:sync [--force] [--dry-run]
 *
 * Requires the annotated schema mode; for production environments prefer
 * versioned migrations (`cycle/migrations`).
 */
#[AsCommand(name: 'cycle:sync', description: 'Create or alter database tables to match the Cycle ORM schema')]
final class SyncCommand extends CycleCommand
{
    protected function configure(): void
    {
        $this
            ->addOption('force', 'f', InputOption::VALUE_NONE, 'Do not ask for confirmation')
            ->addOption('dry-run', null, InputOption::VALUE_NONE, 'Only print the detected changes');
    }

    protected function handle(InputInterface $input, OutputInterface $output): int
    {
        $registry = $this->annotatedRegistry();

        if ($registry === null) {
            $output->writeln('<error>cycle:sync requires the annotated schema mode (orm.mode = annotated).</error>');

            return Command::FAILURE;
        }

        $plan = $this->plan($registry);

        if ($plan === []) {
            $output->writeln('<info>Database is in sync with the ORM schema.</info>');

            return Command::SUCCESS;
        }

        foreach ($plan as $change) {
            $output->writeln(' - ' . $change);
        }

        if ((bool)$input->getOption('dry-run')) {
            $output->writeln('<info>Dry run: nothing has been changed.</info>');

            return Command::SUCCESS;
        }

        if (!(bool)$input->getOption('force')) {
            $helper = $this->getHelper('question');
            \assert($helper instanceof QuestionHelper);
            $answer = $helper->ask(
                $input,
                $output,
                new ConfirmationQuestion('<question>Apply these changes? (y/N)</question> ', false)
            );

            if (!$answer) {
                $output->writeln('<comment>Aborted.</comment>');

                return Command::FAILURE;
            }
        }

        new SyncTables()->run($registry);

        $output->writeln('<info>Done. Tables were created or altered to match the schema.</info>');

        return Command::SUCCESS;
    }

    private function annotatedRegistry(): ?Registry
    {
        // Compile from scratch: a reused registry keeps stale introspected
        // table states, which would hide changes made since the first compile.
        return new RegistryResolver()->fresh($this->kernel()->schemaFactory());
    }

    /**
     * Diff between declared tables and the live database, without executing anything.
     *
     * @return list<string>
     */
    private function plan(Registry $registry): array
    {
        $plan = [];

        foreach ($registry as $entity) {
            if (!$registry->hasTable($entity)) {
                continue;
            }

            $table = $registry->getTableSchema($entity);

            if ($table->getStatus() === AbstractTable::STATUS_DECLARED_DROPPED) {
                $plan[] = 'drop    ' . $table->getName();
            } elseif (!$table->exists()) {
                $plan[] = 'create  ' . $table->getName();
            } elseif ($table->getComparator()->hasChanges()) {
                $plan[] = 'alter   ' . $table->getName();
            }
        }

        return $plan;
    }
}
