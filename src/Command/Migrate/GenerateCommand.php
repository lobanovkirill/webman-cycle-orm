<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Command\Migrate;

use Cycle\Migrations\FileRepository;
use Cycle\Migrations\State;
use Cycle\Schema\Compiler;
use Cycle\Schema\Generator\Migrations\GenerateMigrations;
use Cycle\Schema\Generator\Migrations\NameBasedOnChangesGenerator;
use Cycle\Schema\Generator\Migrations\Strategy\MultipleFilesStrategy;
use Cycle\Schema\Generator\PrintChanges;
use Cycle\Schema\Registry;
use KLobanov\CycleOrm\Command\MigrationCommand;
use KLobanov\CycleOrm\Schema\RegistryResolver;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\QuestionHelper;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\ConfirmationQuestion;

/**
 * Generates versioned migrations that bring the database in line with the
 * compiled ORM schema (a port of spiral/cycle-bridge `cycle:migrate`).
 *
 * Requires the annotated schema mode; refuses to run while outstanding
 * migrations exist (the schema diff must be generated against a fully
 * migrated database).
 *
 * Usage: php webman cycle:migrate:generate [--split] [--run] [--force]
 */
#[AsCommand(name: 'cycle:migrate:generate', description: 'Generate ORM schema migrations (schema diff against the live database)')]
final class GenerateCommand extends MigrationCommand
{
    protected function configure(): void
    {
        parent::configure();

        $this
            ->addOption('split', 'p', InputOption::VALUE_NONE, 'Split the generated migration into multiple files (one per table)')
            ->addOption('run', 'r', InputOption::VALUE_NONE, 'Automatically run the generated migration');
    }

    protected function handle(InputInterface $input, OutputInterface $output): int
    {
        $migrator = $this->migrator();
        $this->configureMigrations();

        foreach ($migrator->getMigrations() as $migration) {
            if ($migration->getState()->getStatus() !== State::STATUS_EXECUTED) {
                $output->writeln('<error>Outstanding migrations found.</error>');

                $helper = $this->getHelper('question');
                \assert($helper instanceof QuestionHelper);
                $answer = $input->isInteractive() && $helper->ask(
                    $input,
                    $output,
                    new ConfirmationQuestion(
                        '<question>Do you want to run `php webman cycle:migrate` now? (y/N)</question> ',
                        false
                    )
                );

                if (!$answer) {
                    $output->writeln('<error>Please run `php webman cycle:migrate` first.</error>');

                    return Command::FAILURE;
                }

                while (($migration = $migrator->run()) !== null) {
                    $output->writeln(\sprintf(
                        '<info>Migration <comment>%s</comment> was successfully executed.</info>',
                        $migration->getState()->getName()
                    ));
                }
            }
        }

        $registry = new RegistryResolver()->fresh($this->kernel()->schemaFactory());

        if (!$registry instanceof Registry) {
            $output->writeln('<error>cycle:migrate:generate requires the annotated schema mode (orm.mode = annotated).</error>');

            return Command::FAILURE;
        }

        $output->writeln('<comment>Detecting schema changes...</comment>');

        new Compiler()->compile($registry, [$print = new PrintChanges($output)]);

        if (!$print->hasChanges()) {
            return Command::SUCCESS;
        }

        $this->kernel()->migrations()->ensureDirectory();

        $config = $this->migrationConfig();

        $generator = new GenerateMigrations(
            new FileRepository($config),
            $config,
            $input->getOption('split')
                ? new MultipleFilesStrategy($config, new NameBasedOnChangesGenerator())
                : null
        );

        new Compiler()->compile($registry, [$generator]);

        $output->writeln('<info>Migrations were successfully generated.</info>');

        if ($input->getOption('run')) {
            $this->configureMigrations();

            while (($migration = $migrator->run()) !== null) {
                $output->writeln(\sprintf(
                    '<info>Migration <comment>%s</comment> was successfully executed.</info>',
                    $migration->getState()->getName()
                ));
            }
        }

        return Command::SUCCESS;
    }
}
