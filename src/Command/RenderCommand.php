<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Command;

use Cycle\Schema\Renderer\MermaidRenderer\MermaidRenderer;
use Cycle\Schema\Renderer\OutputSchemaRenderer;
use Cycle\Schema\Renderer\PhpSchemaRenderer;
use Cycle\Schema\Renderer\SchemaToArrayConverter;
use InvalidArgumentException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Renders the compiled Cycle ORM schema in various formats
 * (a port of spiral/cycle-bridge `cycle:render`).
 *
 * Usage:
 *   php webman cycle:render [user,post] [--format=php|mermaid|color|plain] [--output=path]
 */
#[AsCommand(name: 'cycle:render', description: 'Render the Cycle ORM schema (php, mermaid, color, plain)')]
final class RenderCommand extends CycleCommand
{
    protected function configure(): void
    {
        $this
            ->addArgument('roles', InputArgument::IS_ARRAY | InputArgument::OPTIONAL, 'Roles to export (e.g. "user post")')
            ->addOption('format', null, InputOption::VALUE_OPTIONAL, 'Output format: php|mermaid|color|plain')
            ->addOption('output', 'o', InputOption::VALUE_OPTIONAL, 'Write the output to a file instead of STDOUT');
    }

    protected function handle(InputInterface $input, OutputInterface $output): int
    {
        $format = $input->getOption('format');
        $path = $input->getOption('output');

        $renderer = match ($format) {
            'mermaid' => new MermaidRenderer(),
            'php' => new PhpSchemaRenderer(),
            'color' => new OutputSchemaRenderer(OutputSchemaRenderer::FORMAT_CONSOLE_COLOR),
            'plain' => new OutputSchemaRenderer(OutputSchemaRenderer::FORMAT_PLAIN_TEXT),
            null => new OutputSchemaRenderer(
                $output->isDecorated() && $path === null
                    ? OutputSchemaRenderer::FORMAT_CONSOLE_COLOR
                    : OutputSchemaRenderer::FORMAT_PLAIN_TEXT
            ),
            default => throw new InvalidArgumentException(\sprintf('Format `%s` isn\'t supported.', $format)),
        };

        $schema = new SchemaToArrayConverter()->convert($this->kernel()->schemaFactory()->build());
        $schema = $this->filterRoles($schema, $this->roles($input), $output);

        if ($schema === []) {
            $output->writeln('<error>Nothing to render.</error>');

            return Command::FAILURE;
        }

        $rendered = $renderer->render($schema);

        if ($path === null) {
            $output->writeln($rendered);

            return Command::SUCCESS;
        }

        $directory = \dirname((string)$path);

        if ($directory !== '' && $directory !== '.' && !is_dir($directory)
            && !mkdir($directory, 0o775, true) && !is_dir($directory)
        ) {
            $output->writeln(\sprintf('<error>Failed to create directory: %s.</error>', $directory));

            return Command::FAILURE;
        }

        if (file_put_contents((string)$path, $rendered) === false) {
            $output->writeln(\sprintf('<error>Failed to write schema to file: %s.</error>', (string)$path));

            return Command::FAILURE;
        }

        $output->writeln(\sprintf('<info>Schema successfully written to %s.</info>', (string)$path));

        return Command::SUCCESS;
    }

    /**
     * @return list<string>
     */
    private function roles(InputInterface $input): array
    {
        $roles = [];

        foreach ((array)$input->getArgument('roles') as $role) {
            $role = trim((string)$role);

            if ($role !== '') {
                $roles[] = $role;
            }
        }

        return array_values(array_unique($roles));
    }

    /**
     * @param array<string, array<int, mixed>> $schema
     * @param list<string> $roles
     * @return array<string, array<int, mixed>>
     */
    private function filterRoles(array $schema, array $roles, OutputInterface $output): array
    {
        if ($roles === []) {
            return $schema;
        }

        $lowerMap = [];
        foreach ($schema as $role => $definition) {
            $lowerMap[strtolower((string)$role)] = $definition;
        }

        $resolved = [];
        $unknown = [];

        foreach ($roles as $role) {
            $definition = $schema[$role] ?? $lowerMap[strtolower($role)] ?? null;

            if ($definition === null) {
                $unknown[] = $role;
            } else {
                $resolved[$role] = $definition;
            }
        }

        if ($unknown !== []) {
            $output->writeln(\sprintf(
                '<comment>No roles were found for `%s`.</comment>',
                implode('`, `', $unknown)
            ));
        }

        return $resolved;
    }
}
