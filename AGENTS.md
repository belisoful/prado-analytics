# AGENTS.md

## What This Is

`belisoful/prado-analytics`: first-party web analytics for PRADO 4.4. A module records sessions,
hits, events and heat-map cells in the application's database; a service takes the browser's
reports and serves the reports as JSON; a dashboard control, an on-page manager (pill, menu,
tray, heat-map overlays) and a shell action read them.

## Commands

| Command | What it does |
| --- | --- |
| `composer lint` | Compile-check `src/` and `tests/` with `php -l` |
| `composer cs` | Check code style without writing (what CI runs) |
| `composer fix` | Apply php-cs-fixer |
| `composer stan` | PHPStan at the level in `phpstan.neon.dist` |
| `composer unittest` | The unit suite |
| `composer coverage` | Unit suite with a text coverage report (Xdebug) |
| `composer coverage-html` | HTML coverage report in `build/coverage` |
| `composer coverage-branches` | Every unexecuted branch under `src/`; narrow with `-- --filter <Test> --coverage-filter src/<Path>/<Class>.php` |
| `npx playwright test --project=chromium` | The tracker, manager and dashboard end to end (`PW_CHROMIUM=<binary>` for another Chromium) |
| `composer fulltest` | The full check, in order |

Run one test or file with
`vendor/bin/phpunit --testsuite unit --filter <test, class, or directory>`. Never add or change
phpunit options beyond `--filter`; the options in `phpunit.xml` are the project's.

**The full check is `composer fulltest`: `php -l`, php-cs-fixer, PHPStan, PHPUnit, in that
order. All four must pass before code is ready to commit.**

## Architecture

```
src/TAnalyticsModule.php        the bootstrap module: properties, the hit lifecycle, identity, consent, scripts, access
src/TAnalyticsService.php       the service: collect (browser reports), report (JSON), optout
src/TAnalyticsShellAction.php   prado-cli analytics/*
src/TAnalytics*Kind|Mode.php    enumerations: hit kinds, heat kinds, identity, IP and user modes
src/Collect/                    TUserAgentParser, TTrafficClassifier, their value objects, TAnalyticsText (input cleaning)
src/Data/                       TAnalyticsSchema (tables, DDL for three drivers), TAnalyticsStore (every write)
src/Report/                     TAnalyticsFilter (range and dimension values), TAnalyticsReport (every read)
src/Controls/                   TAnalyticsDashboard
src/Controls/assets/            analytics.js (tracker), analytics-manager.js (pill, menu, tray, overlays), analytics-dashboard.js
config/classes.json             Prado3 short name => FQN, registered by extra.prado.class-map
config/errorMessages.txt        message code => text (analytics_*), registered by extra.prado.error-messages
config/schema/                  SQL for sqlite, MySQL and PostgreSQL, generated from TAnalyticsSchema::getScript()
tests/unit/                     phpunit tests and fixtures, namespace belisoful\Analytics\Test\Unit, mirroring src/
tests/unit/app/                 the minimal application the phpunit bootstrap constructs
tests/unit/Package/             the package standard checks, inherited by every extension
tests/playwright/               the Playwright spec, seed.php, and the app/ PRADO application they drive
tests/test_tools/               phpunit and phpstan bootstraps, coverage-branches.php, database-used.php
agents/working/                 the design record and working files for coding agents (see INDEX.md)
```

The design and its reasons are in `agents/working/DESIGN_2026-12-23.md`. Read it before changing
the tables, the collector's JSON or a public API.

### How a request is recorded

| Application event | Module method | Does |
|---|---|---|
| `init` | `registerService()` | registers `TAnalyticsService` under `ServiceID` unless one is configured |
| `onInitComplete` | `attachPageServiceHandler()` | attaches `preRunPage()` to `TPageService::onPreRunPage` |
| `onAuthenticationComplete` | `beginHit()` | decides whether the request is recorded, resolves the visitor (setting the cookie before any output) and holds the hit in memory |
| page `onPreRenderComplete` | `registerPageScripts()` | registers the tracker with the hit's key, and the manager for a user who views the reports |
| `onPreFlushOutput` | `recordHit()` | writes the session and the hit, so the hit exists when the browser reports to it |
| `onEndRequest` | `recordHit()` | writes it for a request that ended in an error; a second call writes nothing |

The browser reports to `?analytics=collect` with the hit's key. `TAnalyticsService::collect()`
finds the hit by that key and adds to it.

## Invariants

These are what the package standard checks enforce. Breaking one fails the unit suite.

- Every type in `src/` has a namespace matching its path under the single PSR-4 root, and a file
  name matching the type it declares.
- Classes, traits, and enums are prefixed `T`; interfaces are prefixed `I`; both continue in
  PascalCase.
- Every class, interface, and enum in `src/` is listed in `config/classes.json`, mapped to its
  fully qualified name. Traits are exempt: they have no short name to resolve.
- Every error code raised in `src/` has text in `config/errorMessages.txt`, and every message in
  that file is raised somewhere in `src/`. No duplicate keys. Messages are ICU MessageFormat
  patterns: an argument shown in quotes is written `''{0}''`.
- Extension settings live under `extra.prado`. The un-nested `extra.bootstrap` is deprecated; do
  not reintroduce it.
- The bootstrap class autoloads, is a `TModule`, and lives under the PSR-4 root.

More that the checks cannot see:

- **Every write goes through `TAnalyticsStore` and every read through `TAnalyticsReport`.** Both
  build SQL that runs unchanged on sqlite, MySQL and PostgreSQL: no date functions (the `day` and
  `hour` columns are computed in PHP in the site's time zone), no driver upsert (the heat cell is
  `UPDATE` then `INSERT`), named parameters unique within a statement, `LIKE` with `ESCAPE '!'`.
  A column name that reaches SQL is one the schema lists (`analytics_db_column_unknown`).
- **The collector trusts nothing.** Every value from the browser passes `TAnalyticsText::clean()`
  or `TAnalyticsText::integer()` with a range. A report is tied to a hit by its 128-bit key,
  accepted for `MAX_AGE`, bounded by `MAX_BODY`, `MAX_EVENTS`, `MAX_HEAT` and `MAX_BATCH`, and
  refused from another origin. An unknown key stores nothing and is answered like a known one.
- **A handler on a framework event never throws.** `beginHit()`, `recordHit()` and
  `registerPageScripts()` catch and log; analytics must not take a page down.
- **Counters only grow.** Engaged time is added, scroll depth is raised to the maximum, a scroll
  heat cell moves to the deeper band and leaves the shallower one.
- **A session's source is that of its first hit** and does not change within the session.
- **A session has one user.** A hit of another signed-in user on the same browser starts a new
  session, so `eraseUser()` removes one user's sessions whole.
- **Text compares and orders by its bytes on every driver.** The MySQL tables are
  `utf8mb4_bin`, since the default collation takes `/Pricing` and `/pricing` for one page, and a
  report breaks a tie of counts with `byLabel()`, which names the `C` collation on PostgreSQL.
- **A pattern that validates ends in `$` with the `D` modifier**, so a trailing line break does
  not pass.
- **A table changed after 0.1.0 needs a migration.** `ensureTables()` creates missing tables and
  adds no column.
- **The manager and the dashboard live in shadow roots**, read only the report service, and the
  tracker ignores events inside `[data-prado-analytics-ui]`.
- New public classes and methods carry PHPDoc with `@param`, `@return`, `@throws`, `@author`,
  and `@since` set to the next release version. Dynamic events (`dy*`) are documented with
  `@method` on the class.
- The package is unreleased: backward compatibility is not yet a constraint.

## Conventions

- Tabs for indentation. PascalCase classes, camelCase methods and variables,
  SCREAMING_SNAKE_CASE constants. `php-cs-fixer` settles the rest; run `composer fix` rather
  than hand-formatting. Native functions are written fully qualified (`\trim()`). An `if` always
  has a block.
- Properties are a getter and setter pair (`getPropertyA`/`setPropertyA`), with the setter
  coercing through `TPropertyValue`.
- Throw PRADO exceptions (`TConfigurationException`, `TInvalidDataValueException`) with a message
  code, never a literal string.
- Never call `mb_*` or `iconv*` directly; use `Prado\Util\TMultibyteString`, since both
  extensions are optional. Text is cut with `TMultibyteString::cut()`, never `substr()`.
- Time is read through `TApplicationClockAwareTrait::getClock()`, never `time()`.
- The scripts are plain ES5-style JavaScript with no build step and no dependency. A script file
  is one IIFE; its configuration is an inline `window.<Name>Config = {...}` or `data-*`
  attributes.
- Charts and overlays follow one palette: a single-hue blue ramp for magnitude (light to dark,
  reversed in dark mode), two series colors, status colors only with a shape and a word, text in
  ink colors, never in a series color.

## PRADO framework notes

The framework is at `vendor/pradosoft/prado/`, with its own `AGENTS.md`. What matters most here:

- Everything descends from `TComponent`, which supplies dynamic properties, behaviors, and
  dynamic events. `dy*` methods are dynamic events implemented by attached behaviors; the first
  parameter is filtered and returned. `fx*` methods are global events.
- Application lifecycle: `onInitComplete` → `onBeginRequest` → `onLoadState` →
  `onLoadStateComplete` → `onAuthentication` → `onAuthenticationComplete` → `onAuthorization` →
  `onAuthorizationComplete` → `onPreRunService` → `runService` → `onSaveState` →
  `onSaveStateComplete` → `onPreFlushOutput` → `flushOutput` → `onEndRequest` (or `onError`).
  `onEndRequest` always fires.
- `TApplication::registerService()` lets a module add a service without configuration.
- `TDbModule` gives the module `ConnectionID` and, through `getSqliteDatabaseName()`, a sqlite
  file in the runtime path when none is set.
- `THttpRequest::getHeader()` is case-insensitive; `getUserHostAddress()` is the raw
  `REMOTE_ADDR`, so the module reads `ClientIpHeader` itself.
- `THttpCookie` on master defaults to HttpOnly and `SameSite=Lax`.
- With `TPermissionsBehavior`, `dyViewAnalytics(false) === true` means the permission is denied.
- The runtime path of an application is `protected/runtime/<config file>-<version>/`.

## Documentation style (enforced)

Docblocks are technical documentation written as direct technical statements, in American
English, present tense: clear, thorough, brief, timeless.

- No antithesis ("does not just X, it Ys"), no em-dash dramatic asides, no editorializing, no
  rhetorical lists of three. One fact per sentence.
- Prefer subject–verb–object declaratives and `condition → result` lists or tables.
- Every public method has a docblock of at least one sentence with `@param`, `@return` and
  `@throws`. Classes have a docblock with examples where they help and `@author`.
- Privacy statements never promise compliance: the package supplies the mechanism, the site
  owner the policy.

## Testing

- New code ships with unit tests covering typical cases, edge cases, and error paths. The target
  is every line and every branch of `src/`.
- Branches are measured a class at a time: `composer coverage-branches -- --filter <TestClass>
  --coverage-filter src/<Path>/<Class>.php` takes seconds to minutes. Over the whole suite in one
  process Xdebug's path coverage took 4 hours 40 minutes for 2,037 tests, and Composer stops a
  script after 300 seconds unless `COMPOSER_PROCESS_TIMEOUT=0` is set. CI measures lines only.
- Unit test classes use `belisoful\Analytics\Test\Unit\…`, mirroring `tests/unit/`. A fixture
  used by several files lives in its own file whose name does not end in `Test`.
- Tests are isolated. Nothing reaches the network, a PHP session, randomness or the real clock.
  Databases are sqlite `:memory:`, one fresh connection per test.
- A test opens its database with `TestDatabase::open()` and never names sqlite itself. With
  `ANALYTICS_TEST_DSN` (and `ANALYTICS_TEST_USER`, `ANALYTICS_TEST_PASSWORD`) set, the suite
  records on that MySQL or PostgreSQL database: `TestDatabase::reset()`, called by the base
  classes in `setUp()`, drops every table of it, so its name must contain `analytics_test`. CI's
  database jobs run the suite that way, and `tests/test_tools/database-used.php` then fails the
  job when the server took no rows.
- A test compares rows by value, through `rows()` or `TestDatabase::typed()`. The framework has
  pdo_mysql return every column as text, and pdo_pgsql returns a floating-point column as text.
  SQL a test writes itself runs on all three drivers: no `||`, no recursive query, no catalog of
  one driver (`TestDatabase::tables()` lists tables).
- Shared unit fixtures: `AnalyticsTestCase` (installs `FakeRequest`, `RecordingResponse`, a guest
  `FakeUser`, a `FakePageService`, a `TSecurityManager` with a fixed key and a `TMockClock` at
  `NOW`; `createModule()`, `hit()`, `rows()`, `login()`; restores the application and removes the
  test's modules, services and event handlers), `ProbeAnalyticsModule` (predictable keys, a
  forced sampling answer, the test's connection), `FakePage` and `LifecyclePage` (a page whose
  kind a test sets and whose lifecycle it drives), `ModuleTestCase` (the base of the module
  tests: a fake asset manager, the log, and row, page and script helpers; its fakes are the
  `Module*.php` files), `ServiceTestCase` (the base of the service and shell tests: `send()`,
  `report()`, `optOut()`, the heat cells as a map), `Data/DriverConnection` (a connection that
  reports another driver and records its statements) and `Report/ReportData` (the hand-computed
  data set of the report tests, tabulated in its docblock).
- The tests of `Data/` that assert statements as text use `DriverConnection` on sqlite whatever
  the environment names.
- The Playwright spec (`tests/playwright/analytics.spec.js`) drives `tests/playwright/app`, whose
  module admits everyone to the reports (`ViewUsers="*"`). The application's database persists
  between runs, so a spec asserts a change (a count that grows by one), never an absolute number.
  `PradoAnalytics.flush()` sends what the tracker holds; a spec waits for the collector's answer.
  `tests/playwright/seed.php` adds invented traffic for looking at the dashboard by hand.

## Safeguards -- ANTI-PATTERNS

Required without exception:

- NEVER run these `git` commands without asking first: clone, checkout, mv, restore, rm, branch,
  add, commit, merge, rebase, reset, pull, push, fetch.
- NEVER run `rm` on any path without asking first.
- NEVER remove composer `--dev` dependencies; they are required to develop the package.
- NEVER erase or overwrite files while unit testing and fixing. The file changes are the thing
  under test.
- NEVER delete a folder or file until the task it belongs to is completely finished.
