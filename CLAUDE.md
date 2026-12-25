# prado-analytics

A PRADO 4.4 extension for first-party web analytics: `TAnalyticsModule` records sessions, hits,
events and heat-map cells in the application's own database from application events;
`TAnalyticsService` takes the browser's reports (`collect`), serves the reports as JSON
(`report`) and sets the opt-out cookie (`optout`); `TAnalyticsReport` reads summaries, series,
breakdowns, page reports, funnels, goals, retention, web vitals, realtime and heat maps;
`TAnalyticsDashboard`, the on-page manager (a movable pill with a menu, a tray and heat-map
overlays) and `prado-cli analytics/*` show them. The design and its reasons are in
`agents/working/DESIGN_2026-12-23.md`.

## Version

- Unreleased; the first release is **0.1.0**. Targets PRADO 4.4 (`pradosoft/prado` `master`).
  Every type carries `@since 0.1.0` in its class docblock; a type or public method added later
  carries `@since` with the version it ships in.
- Record every user-visible change under `## [Unreleased]` in `CHANGELOG.md` as it lands.
- Supported and CI-tested PHP: **8.2, 8.3, 8.4, 8.5**.

## Key facts

- PSR-4 `belisoful\Analytics\` → `src/`, in sub-namespaces `Collect`, `Data`, `Report`,
  `Controls`. One type per file; classes and enums are prefixed `T`, interfaces `I`.
- `composer.json` `extra.prado` registers the bootstrap (`belisoful\Analytics\TAnalyticsModule`),
  `config/errorMessages.txt` (`analytics_*` codes, ICU MessageFormat) and `config/classes.json`
  (every class; regenerate it when a class is added). The package standard checks in
  `tests/unit/Package/` enforce all of it.
- Inside this repository the package is the root project, so applications here (unit, Playwright)
  configure the module by `class`, not by package id.
- Four tables under `TablePrefix`: `session`, `hit`, `event`, `heat`. Times are Unix seconds;
  `day` (days since the epoch in the site's time zone) and `hour` are stored columns, so reports
  group without date functions and run unchanged on sqlite, MySQL and PostgreSQL. Every write is
  in `TAnalyticsStore`, every read in `TAnalyticsReport`.
- A hit is written on the server before the output is flushed, with a random 128-bit key the page
  carries. The browser's reports name that key; that is the collector's whole authentication.
- Nothing in Rexode's `RAnalyticsModule` was ported. It recorded one row per request and its
  cookie option was an empty stub; this design is new.
- The three scripts in `src/Controls/assets/` have no build step and no dependency. The manager
  and the dashboard render in shadow roots and read only the report service.
- Unit tests are namespaced `belisoful\Analytics\Test\Unit` mirroring `tests/unit/`; the phpunit
  bootstrap constructs a `TApplication` on `tests/unit/app`. No unit test reaches the network, a
  PHP session or randomness; time comes from `TMockClock`, databases are sqlite `:memory:`.
  With `ANALYTICS_TEST_DSN` set, the same suite records on that MySQL or PostgreSQL database,
  which CI's database jobs do.

## Checks (all must pass before commit)

```sh
php -l <file>                                        # syntax (composer lint for all)
composer fix        # php-cs-fixer on src and tests (tabs)
composer stan       # PHPStan level 3
composer unittest   # vendor/bin/phpunit --testsuite unit
npx playwright test --project=chromium   # tracker, manager and dashboard, end to end
```

A change to SQL, to the schema or to how a row is read also runs on a server before commit. Every
table of the named database is dropped, so its name must contain `analytics_test`:

```sh
ANALYTICS_TEST_DSN='mysql:host=127.0.0.1;dbname=analytics_test' ANALYTICS_TEST_USER=root composer unittest
ANALYTICS_TEST_DSN='pgsql:host=127.0.0.1;dbname=analytics_test' ANALYTICS_TEST_USER=postgres composer unittest
```

`composer fulltest` runs lint, cs, stan and unittest in order. The coverage target is 100% of
lines and branches: `composer coverage-branches -- --filter <TestClass> --coverage-filter
src/<Path>/<Class>.php` lists one class's unexecuted branches. Native functions are written
fully qualified (`\trim()`).

See [AGENTS.md](AGENTS.md) for the full coding standards, framework conventions, and safeguards.
