# Changelog

## 2.1.1 — 2026-12-31

- Fix: `CachedFlagProvider` treats every cache failure as a miss. It used to catch only the PSR-16 exception for an illegal key, so with the cache backend down `getFlags()` threw, and `save()`/`remove()` threw after the change had been stored (#41).
- Mutation testing now counts uncovered code (`composer mutation` runs
  `infection --with-uncovered`); template `PublicVisibility` / signature-default
  ignore settings applied. `SqliteIntegrationTest` now declares `#[Covers(DbFlagProvider::class)]` instead of `#[CoversNothing]`, so the table reader is credited. No `src/` changes.

### Changed

- `release.yml` now refuses to publish a GitHub Release for a tag that is not an ancestor of `master` or whose matrix build never went green, and matches the changelog heading as text rather than as a regular expression.

## 2.1.0 — 2026-08-23

### Fixed

- The bundled migration could not be applied on MySQL or MariaDB: `environments` was declared `text NOT NULL DEFAULT '[]'`, and those engines reject a literal `DEFAULT` on a TEXT column outright (error 1101), so `migrate:up` aborted having created nothing ([#28](https://github.com/rasuvaeff/yii3-feature-flags-db/issues/28)). The column is now `text NOT NULL` with no database default — `DbFlagProvider::save()` writes it on every upsert, so nothing relied on the default. Tables created by an earlier version keep working unchanged; a hand-written `INSERT` must now supply the column.

### Added

- A cross-driver integration test applies the migration against real MySQL and PostgreSQL servers (`FEATURE_FLAGS_TEST_DB=mysql|pgsql`, run by CI service containers), so DDL only SQLite tolerates cannot pass unnoticed again. CI now runs the whole `Integration` suite, which no job had been running.

## 2.0.2 — 2026-08-04

### Fixed

- Drop the leftover `./yii migrate:up`/`migrate:down` step that followed the manual Injector recipe — it contradicted the paragraph above it and pointed readers back at the path that does not work.
- Require `yiisoft/db-migration` ^2.1, which fixes `setSourceNamespaces()` matching a sibling namespace as a parent (upstream [#350](https://github.com/yiisoft/db-migration/pull/350)). Drop the manual `Injector::make()` migration workaround from both READMEs — `setSourceNamespaces()` registration now works as documented.

## 2.0.1 — 2026-08-01

- Docs: the documented `setSourceNamespaces()` migration registration does not
  find the bundled migration and never has — `yiisoft/db-migration` matches the
  PSR-4 map by string prefix and resolves into the core package, so
  `./yii migrate:up` exits 0 having created nothing. Both READMEs now say so and
  give a working `Injector`-based recipe until the upstream fix ships.

## 2.0.0 — 2026-07-25

**Breaking.** See [UPGRADE.md](UPGRADE.md) — an installation that already
applied the migration must rewrite one row in the `migration` table.

- The bundled migration moved to `Rasuvaeff\Yii3FeatureFlagsDb\Migration\M260605000000CreateFeatureFlagsTable`
  (`src/Migration/`, PSR-4 autoloaded) from a global class in `migrations/`.
  Register it with `setSourceNamespaces()` instead of a `vendor/` path. Being
  autoloadable is what makes it safe to reference in DI at all: with the old
  global class, adding any container definition for it made
  `Yiisoft\Di\Container` fatal at build time in every request, because
  `new ReflectionClass()` ran before the migration runner had required the file.
- **The documented way to rename the table never worked.**
  `M...::class => ['__construct()' => ['table' => ...]]` is ignored:
  `yiisoft/db-migration` builds migrations through `Injector::make()`, which
  resolves arguments by name or type from the container and does not read
  definitions keyed by the migration's class — and a scalar `string $table` has
  no type to resolve. Users following the README silently got the default name.
- The table name is now a typed value object that `Injector` *can* resolve,
  built by `config/di.php` from params. One source of truth: the migration and
  `DbFlagProvider` cannot disagree any more (in 1.x the runtime read params while the
  migration used its own default, so configuring params pointed the runtime at a
  table the migration had never created).
- New `table_prefix` param, prepended to `table` — a single place to keep
  package tables out of the way of an application's own.
- `DbFlagProvider` validates the table name (through the same value object) —
  in 1.x it interpolated whatever string it was given straight into the query
  builder, with no identifier check at all.
- The row mapper's integer check is anchored with `\z` instead of `$`: PCRE's
  `$` also matches before a trailing newline.
- Bump `rasuvaeff/property-testing` to `^2.6`.


## 1.0.1 — 2026-06-30

- Add `/benchmarks` and `/Makefile` to `.gitattributes` export-ignore.

All notable changes to this project will be documented in this file.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## 1.0.1 — 2026-06-27

- Migrate test suite from PHPUnit to Testo. Internal change, no public API impact.

## 1.0.0 — 2026-06-14

- Initial stable release.
- `DbFlagProvider` and `CachedFlagProvider` now implement
  `Rasuvaeff\Yii3FeatureFlags\WritableFlagProvider` (new in core 1.0.0):
  - `save(Flag)` — upsert keyed by flag `name`.
  - `remove(string)` — idempotent delete.
  - `CachedFlagProvider` is write-through: after delegating to a writable inner
    provider it clears its cache; on a read-only inner it is a silent no-op.
- `FlagRowMapper::encodeEnvironments()` (new public static method) is the
  inverse of `extractEnvironments()` and is used by `DbFlagProvider::save()`.
  The two are round-trip compatible.
- `DbFlagProvider::toRow()` normalises `salt` to `''` when it equals the flag
  `name` to preserve the `emptySaltFallsBackToName` invariant on read-back.
- `config/di.php` now binds `WritableFlagProvider::class` to the same instance
  as `FlagProvider::class` via `Yiisoft\Definitions\Reference`. One key, one
  vendor — no `Duplicate key` conflict with the core.
- Requires `rasuvaeff/yii3-feature-flags` ^1.0 and adds `yiisoft/definitions` ^3.0.
- `FlagRowMapper` now wraps `\InvalidArgumentException` from core (both
  `InvalidFlagNameException` for name and plain `InvalidArgumentException`
  for rollout range) into `InvalidFlagRowException`.

