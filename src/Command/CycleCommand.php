<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Command;

use KLobanov\CycleOrm\Kernel;
use support\Container;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

/**
 * Shared plumbing for cycle:* console commands.
 *
 * webman instantiates commands through the container with no constructor
 * arguments, so dependencies are resolved lazily inside `execute()` — the
 * command boundary is the only service-locator point of the package.
 */
abstract class CycleCommand extends Command
{
    /**
     * Test seam: when set, the kernel is used directly instead of being
     * resolved from the webman container (webman instantiates commands with
     * no constructor arguments, so injection is not possible at runtime).
     */
    private ?Kernel $kernel = null;

    final public function setKernel(Kernel $kernel): void
    {
        $this->kernel = $kernel;
    }

    protected function kernel(): Kernel
    {
        if ($this->kernel !== null) {
            return $this->kernel;
        }

        $kernel = Container::get(Kernel::class);
        \assert($kernel instanceof Kernel);

        return $kernel;
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        if (!class_exists(Container::class)) {
            $output->writeln('<error>webman framework is not installed.</error>');

            return Command::FAILURE;
        }

        try {
            return $this->handle($input, $output);
        } catch (Throwable $e) {
            $output->writeln('<error>' . $e->getMessage() . '</error>');

            return Command::FAILURE;
        }
    }

    abstract protected function handle(InputInterface $input, OutputInterface $output): int;
}
