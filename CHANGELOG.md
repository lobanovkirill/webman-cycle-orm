# Changelog

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [1.0.0]

First stable release.

### Added

- Coroutine-safe `DatabaseManager` (Cycle `DatabaseProviderInterface`) with
  per-request/coroutine connection isolation and automatic lease release when the
  request context ends.
- Three pluggable connection strategies selected via the `connection_source` config
  key: `per-context`, `pooled` (Workerman coroutine pool with wait/idle timeouts,
  heartbeat checks and automatic reconnect) and `process-shared`.
- Release-time safety net: dangling transactions are rolled back before the
  connection changes owner, with a warning logged; lease release is idempotent and
  fault-tolerant (failed rollbacks and failed pool returns are caught and logged).
- Isolated ORM heaps: every request/coroutine gets an ORM clone with a fresh `Heap`,
  so entity identity maps never leak between requests.
- Schema compilation in annotated mode (PHP 8 attributes via `cycle/annotated`) or
  plain array mode, with an optional on-disk schema cache (`CachedSchemaFactory`)
  compiled at deploy time.
- Versioned migrations on the native `cycle/migrations` stack.
- Console commands: `cycle:sync`, `cycle:schema:dump`, `cycle:render`,
  `cycle:db:list`, `cycle:db:table`, `cycle:migrate:init`, `cycle:migrate`,
  `cycle:migrate:status`, `cycle:migrate:rollback`, `cycle:migrate:replay` and
  `cycle:migrate:generate`.
- `Cycle` static facade plus constructor-injectable contracts
  (`OrmFactoryInterface`, `DatabaseProviderInterface`, …); `Kernel::contextStore()`
  and `Cycle::destroyContext()` for deterministic lease release in non-HTTP contexts
  (timers, custom Workerman processes).
- Entity behaviors via `cycle/entity-behavior` (`#[CreatedAt]`, `#[UpdatedAt]`, …).
- Multiple named databases with per-database connection pools; SQL query logging
  through webman's `support\Log`.
- CI: phplint + php-cs-fixer, PHPStan level 8, full test suite on PHP 8.4–8.6 with
  SQLite and smoke tests against MySQL, MariaDB and PostgreSQL service containers.

[1.0.0]: https://github.com/lobanovkirill/webman-cycle-orm/releases/tag/1.0.0

## [1.0.1]

### Fixed

- Schema compilation pipeline now follows the official Cycle ORM documentation
  (annotated prerequisites), with `ResetTables` deliberately placed after the
  entities are registered and linked to tables (running it first — as the docs
  example suggests — is a no-op). Previously `ResetTables` ran before any
  entity existed, so the table diff was "additive only": columns removed from
  an entity were never detected, and `cycle:migrate:generate` / `cycle:sync`
  silently skipped dropping them.
- Relation foreign keys and indexes (`fkCreate` / `indexCreate`, both enabled
  by default on `BelongsTo` / `HasMany` / …) are now declared in the rendered
  tables via the `RenderRelations` generator; previously generated migrations
  created relation columns without their FK and index.
- Behavior schema modifiers are now rendered into tables via the
  `RenderModifiers` generator (pairs with `GenerateModifiers`, still gated by
  the `orm.behaviors` setting).
- Single/joined table inheritance (`#[Inheritance]`) is now supported via the
  `TableInheritance` generator, placed BEFORE `RenderTables` (unlike
  spiral/cycle-bridge, where it runs at the end of the render group and the
  children's columns never reach the table).
- Standalone `#[ForeignKey]` class attributes are now rendered via the
  `ForeignKeys` generator.
- Entity-level `#[Index]` / `#[Table]` annotations are now applied
  (`MergeIndexes` moved after `ResetTables`; running it before meant the
  declared indexes were wiped from the table state).
- `cycle:sync` compiles a fresh schema registry on every run, so repeated
  invocations in a long-running process no longer diff against a stale,
  previously introspected table state.
- Database transactions are no longer torn down in the middle of
  `EntityManager::run()` by a connection lease released from a temporary
  fiber. Cycle's ORM `Factory` resolves mappers/sources through a Spiral
  container, and every `Container::make()` inside a request fiber used to run
  in a temporary nested fiber (`ContainerScope::runScope`). The connection
  lease acquired while a mapper resolved its source was registered in that
  dying fiber's context, so the moment the fiber was reclaimed the lease
  release rolled back the running transaction and (with the pooled source)
  returned the connection to the pool while the ORM kept writing through it.
  The first request of every worker failed with foreign-key violations
  (`SQLSTATE[23503]`) on cascade persists, or silently lost writes. The new
  `FiberSafeContainerFactory` keeps every container resolution in the
  caller's fiber, so leases always live in the request context.

### Added

- Regression tests: dropped-column detection in the schema diff, drop-column
  migration generation end to end, relation FK/index declaration, entity
  `#[Index]` rendering, legacy-column removal via `cycle:sync`, STI/JTI table
  layout and standalone `#[ForeignKey]` rendering.
- Regression tests for the fiber-safety fix: unit tests for
  `FiberSafeContainerFactory` (no temporary fibers, scope restore,
  reentrancy), integration tests running cascade persists inside fibers with
  the pooled source (transaction atomicity, lease locality, GC survival), and
  a server-database variant in `DsnConnectionTest` that rides the existing
  MySQL/MariaDB/PostgreSQL CI jobs.
- Coroutine-runtime test coverage: `SwooleCoroutineTest` / `SwowCoroutineTest`
  exercise the plugin stack under the Swoole/Swow context drivers (skipped
  unless the extension is loaded). New opt-in docker services `php-swoole` /
  `php-swow` and `make test-swoole` / `make test-swow` targets run the whole
  suite with the extension enabled.
- Opt-in docker services `mysql` / `mariadb` / `postgres` (compose profile
  `dbs`) and `make test-mysql` / `make test-mariadb` / `make test-postgres`
  targets for running the server-database tests locally; the dev image now
  ships `pdo_mysql` and `pdo_pgsql`.



[1.0.1]: https://github.com/lobanovkirill/webman-cycle-orm/compare/1.0.1...HEAD
