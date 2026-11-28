<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Command;

use KLobanov\CycleOrm\Schema\CachedSchemaFactory;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Compiles the ORM schema and persists it to the on-disk cache
 * (`orm.schema_cache`) — the deploy-time step that lets workers boot without
 * re-scanning entity directories.
 *
 * Usage: php webman cycle:schema:dump
 */
#[AsCommand(name: 'cycle:schema:dump', description: 'Compile the ORM schema and write it to the schema cache file')]
final class SchemaDumpCommand extends CycleCommand
{
    protected function handle(InputInterface $input, OutputInterface $output): int
    {
        $factory = $this->kernel()->schemaFactory();

        if (!$factory instanceof CachedSchemaFactory) {
            $output->writeln(
                '<error>orm.schema_cache is not configured; set it in the cycle config to enable schema caching.</error>'
            );

            return Command::FAILURE;
        }

        // Compile from the underlying factory (never from a previously dumped cache).
        $factory->dump($factory->inner()->build());

        $output->writeln(\sprintf('<info>Schema cache written to %s.</info>', $factory->cacheFile()));

        return Command::SUCCESS;
    }
}
