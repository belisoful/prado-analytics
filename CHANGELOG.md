# Changelog

All notable changes to `belisoful/prado-analytics` are recorded here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and the project adheres to
[Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

The first release, 0.1.0.

### Added

- `TAnalyticsModule` (the bootstrap module): records page views, postbacks and callbacks of the
  page service as hits of sessions of visitors, from application events, into the application's
  database (`ConnectionID`, or a sqlite file in the runtime path).
- Sessions with landing and exit page, referrer, source, medium, campaign, term, content and
  channel (`TTrafficClassifier`: `utm_*`, click ids, search engines, social networks, video
  sites, AI assistants, mail clients), and device, browser and operating system
  (`TUserAgentParser`, with client hints), language and country (`CountryHeader`,
  `dyResolveCountry`).
- Identity: `IdentityMode` `Cookie` (a first-party HttpOnly cookie) and `Cookieless` (a daily
  HMAC); `IpMode` `None`, `Masked`, `Full`; `UserMode` `None`, `Hash`, `Name`.
- Privacy controls: `HonorDoNotTrack` (`DNT`, `Sec-GPC`), the opt-out cookie
  (`setOptedOut()`), consent through any module with `isGranted()` (`ConsentModule`,
  `ConsentCategory`, `HeatMapConsentCategory`, `AnonymousWithoutConsent`), `ExcludePaths`,
  `ExcludeIps`, `ExcludeRoles`, `TrackBots`, `RetentionDays` with `purge()` and the cron task
  `analytics->purge`, and `eraseUser()`.
- The tracker script (`ClientTracking`): screen, viewport and time zone, engaged time, scroll
  depth, web vitals (TTFB, FCP, LCP, CLS, INP, load), `PradoAnalytics.event()` and
  `PradoAnalytics.page()`, `data-analytics-event` attributes, and automatic `outbound_click`,
  `file_download`, `form_submit`, `js_error` and `rage_click` events.
- `trackEvent()` for events from PHP, and `search` events from `SearchParameters`.
- Heat maps (`HeatMaps`, `HeatMapKinds`, `HeatMapSampleRate`): clicks relative to the element
  they hit, pointer movement, and scroll reach, stored as counted cells per page, day and
  viewport class.
- `TAnalyticsService`: the collector (`collect`), the JSON report service (`report`) and the
  opt-out endpoint (`optout`), registered by the module under `ServiceID`.
- `TAnalyticsReport` and `TAnalyticsFilter`: summary, comparison with the range before, daily
  and hourly series, breakdowns by 33 dimensions, page reports with the pages before and after,
  funnels, goals (`Goals`, `Funnels`), weekly retention cohorts, web-vital percentiles and
  ratings, realtime, and heat-map cells.
- `TAnalyticsDashboard`: a control that draws the reports, with a date range, click-to-filter
  rows, a chart with a table view, and light and dark modes.
- The manager (`ShowManager`): a movable pill with a popup menu and a tray that docks to the
  bottom, left or right, with the page's numbers and click, movement and scroll overlays.
- Access: `ViewRoles`, `ViewUsers`, `canView()`, the permission `analytics_view` and
  `dyViewAnalytics`.
- `prado-cli analytics/summary`, `top`, `realtime`, `purge`, `erase` and `schema`
  (`TAnalyticsShellAction`).
- `TAnalyticsSchema` and `TAnalyticsStore` for sqlite, MySQL and PostgreSQL, with
  `config/schema/*.sql`. Text compares and orders by its bytes on each: the MySQL tables are
  `utf8mb4_bin`, so `/Pricing` and `/pricing` are two pages.
- The unit suite runs on MySQL and PostgreSQL servers in CI (`ANALYTICS_TEST_DSN`).
- A Playwright harness with an end-to-end application and `tests/playwright/seed.php`.
