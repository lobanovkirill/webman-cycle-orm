<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Tests\Fixture;

/**
 * Writes a fixture migration class into a migrations directory, following the
 * `cycle/migrations` file conventions (`Ymd.His_chunk_name.php`).
 */
final class MigrationFile
{
    /**
     * Creates `{timestamp}_0_{$name}.php` declaring `{$namespace}\{$class}`.
     *
     * @param string|null $timestamp explicit `Ymd.His` prefix; pass distinct
     *        values when several migrations must be created within one second
     */
    public static function create(
        string $directory,
        string $namespace,
        string $class,
        string $name,
        string $body,
        ?string $timestamp = null,
    ): string {
        if (!is_dir($directory)) {
            mkdir($directory, 0o775, true);
        }

        $file = $directory . '/' . ($timestamp ?? date('Ymd.His')) . '_0_' . $name . '.php';

        file_put_contents($file, <<<PHP
            <?php

            declare(strict_types=1);

            namespace {$namespace};

            use Cycle\\Migrations\\CapsuleInterface;
            use Cycle\\Migrations\\Migration;

            class {$class} extends Migration
            {
            {$body}
            }

            PHP);

        return $file;
    }

    /**
     * Standard body: creates/drops a `widgets` table.
     */
    public static function widgetsBody(): string
    {
        return <<<'PHP'
                public function up(): void
                {
                    $this->table('widgets')
                        ->addColumn('id', 'primary')
                        ->addColumn('title', 'string')
                        ->create();
                }

                public function down(): void
                {
                    $this->table('widgets')->drop();
                }
            PHP;
    }

    /**
     * Standard body: creates/drops a `gadgets` table.
     */
    public static function gadgetsBody(): string
    {
        return <<<'PHP'
                public function up(): void
                {
                    $this->table('gadgets')
                        ->addColumn('id', 'primary')
                        ->addColumn('label', 'string')
                        ->create();
                }

                public function down(): void
                {
                    $this->table('gadgets')->drop();
                }
            PHP;
    }
}
