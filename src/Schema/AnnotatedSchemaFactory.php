<?php

declare(strict_types=1);

namespace KLobanov\CycleOrm\Schema;

use Cycle\Annotated\Embeddings;
use Cycle\Annotated\Entities;
use Cycle\Annotated\Locator\TokenizerEmbeddingLocator;
use Cycle\Annotated\Locator\TokenizerEntityLocator;
use Cycle\Annotated\MergeColumns;
use Cycle\Annotated\MergeIndexes;
use Cycle\Annotated\TableInheritance;
use Cycle\Database\DatabaseProviderInterface;
use Cycle\ORM\Schema;
use Cycle\ORM\SchemaInterface;
use Cycle\Schema\Compiler;
use Cycle\Schema\Generator\ForeignKeys;
use Cycle\Schema\Generator\GenerateModifiers;
use Cycle\Schema\Generator\GenerateRelations;
use Cycle\Schema\Generator\GenerateTypecast;
use Cycle\Schema\Generator\RenderModifiers;
use Cycle\Schema\Generator\RenderRelations;
use Cycle\Schema\Generator\RenderTables;
use Cycle\Schema\Generator\ResetTables;
use Cycle\Schema\Generator\ValidateEntities;
use Cycle\Schema\Registry;
use KLobanov\CycleOrm\Contract\RegistryProviderInterface;
use KLobanov\CycleOrm\Contract\SchemaFactoryInterface;
use RuntimeException;
use Spiral\Attributes\ReaderInterface;
use Spiral\Tokenizer\Config\TokenizerConfig;
use Spiral\Tokenizer\Tokenizer;

/**
 * Compiles the ORM schema by scanning entity directories for PHP 8 attributes
 * (and docblock annotations) using the official `cycle/annotated` pipeline.
 *
 * webman has no attribute discovery of its own, so this factory provides the
 * "declare entities, get the schema" experience Spiral users are used to.
 */
final class AnnotatedSchemaFactory implements SchemaFactoryInterface, RegistryProviderInterface
{
    private ?Registry $registry = null;

    private ?SchemaInterface $schema = null;

    /**
     * @param list<string> $directories entity class directories
     * @param list<string> $excludeDirectories directories excluded from scanning
     * @param bool $withBehaviors apply behavior attributes (#[CreatedAt], #[UpdatedAt], …)
     */
    public function __construct(
        private readonly DatabaseProviderInterface $dbal,
        private readonly array $directories,
        private readonly array $excludeDirectories = [],
        private readonly ?ReaderInterface $reader = null,
        private readonly bool $withBehaviors = true,
        private readonly bool $isDebug = false,
    ) {}

    public function build(): SchemaInterface
    {
        return $this->schema ??= new Schema($this->compile()[1]);
    }

    /**
     * Returns the schema registry produced by the compiler pipeline, with table
     * declarations rendered (nothing is executed against the database).
     *
     * Used by `cycle:sync` to diff declared tables against the live database.
     *
     * @throws RuntimeException when no entity directories are configured
     */
    public function registry(): Registry
    {
        return $this->registry ?? $this->compile()[0];
    }

    public function freshRegistry(): Registry
    {
        $this->registry = null;

        return $this->compile()[0];
    }

    /**
     * @return array{0: Registry, 1: array<string, mixed>} the raw registry and the compiled schema
     */
    private function compile(): array
    {
        if ($this->directories === []) {
            throw new RuntimeException(
                'Annotated schema mode requires entity directories (orm.entities) in the cycle config.'
            );
        }

        $locator = new Tokenizer(new TokenizerConfig(['debug' => $this->isDebug]))
            ->classLocator($this->directories, $this->excludeDirectories);

        $registry = new Registry($this->dbal);

        // The generator order follows the official Cycle ORM documentation
        // (annotated prerequisites) with one deliberate deviation: ResetTables
        // runs AFTER the entities/embeddings are registered and linked to
        // tables, not first as the docs suggest. Cycle loads existing tables
        // with their `current` state copied from the live database, and
        // ResetTables clears exactly that state so the comparator can detect
        // dropped columns/indexes; executed before entity registration it
        // iterates an empty registry and is a no-op, which makes the schema
        // diff "additive only" (spiral/cycle-bridge has the same ordering
        // constraint in its SchemaBootloader render group).
        //
        // TableInheritance MUST run before RenderTables (as in the docs, and
        // unlike cycle-bridge): it merges STI children fields into the parent
        // entity and declares JTI child tables — running it after rendering
        // silently loses the children's columns.
        $generators = [
            new Embeddings(new TokenizerEmbeddingLocator($locator, $this->reader), $this->reader),
            new Entities(new TokenizerEntityLocator($locator, $this->reader), $this->reader),
            // STI/JTI support (#[Inheritance]).
            new TableInheritance($this->reader),
            new MergeColumns($this->reader),
            new ResetTables(),
            new GenerateRelations(),

            // Applies #[CreatedAt], #[UpdatedAt] and other behavior attributes
            // (declares their columns).
            ...($this->withBehaviors ? [new GenerateModifiers()] : []),
            new ValidateEntities(),

            // Declares database tables from the entity fields; required so the
            // registry can be diffed/synced against the live schema (`cycle:sync`).
            new RenderTables(),

            // Declares relation foreign keys and indexes (fkCreate/indexCreate)
            // in the tables rendered above.
            new RenderRelations(),

            // Lets behavior schema modifiers alter the rendered tables
            // (indexes, FKs); pairs with GenerateModifiers above.
            ...($this->withBehaviors ? [new RenderModifiers()] : []),

            // Renders class-level #[ForeignKey] attributes (standalone FK
            // constraints without a relation).
            new ForeignKeys(),

            // Entity-level #[Index] / #[Table] annotations; must run after
            // ResetTables/RenderTables because it writes directly into the table
            // schemas.
            new MergeIndexes($this->reader),
            new GenerateTypecast(),
        ];

        $schema = new Compiler()->compile($registry, $generators);

        $this->registry = $registry;

        return [$registry, $schema];
    }
}
