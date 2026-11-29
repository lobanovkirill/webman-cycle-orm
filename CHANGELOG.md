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
