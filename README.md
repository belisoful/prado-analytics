# PRADO Analytics Extension

`belisoful/prado-analytics` records the traffic of a PRADO 4.4 application in the application's
own database and reports on it: visitors, sessions, page views, traffic sources, technology,
engagement, events, goals, funnels, retention, web vitals and heat maps. Nothing is sent to a
third party.

- **Server side.** `TAnalyticsModule` records each page request, postback and callback from
  application events. It works with scripts blocked.
- **Browser side.** A 16 KB script adds what only the browser knows: screen and viewport,
  engaged time, scroll depth, web vitals, outbound links, downloads, form submissions, script
  errors, custom events and, when turned on, heat-map points.
- **Reports.** `TAnalyticsReport` in PHP, a JSON report service, `prado-cli analytics/*`, and
  the `TAnalyticsDashboard` control.
- **On the page.** For a user who may view the reports, a movable pill opens a menu and a tray
  with the numbers of the page being viewed, and draws click, movement and scroll heat maps
  over it.

The package is unreleased; the first release is 0.1.0.

## Requirements

- PHP 8.2 or later with `pdo` and one of `pdo_sqlite`, `pdo_mysql`, `pdo_pgsql`
- `pradosoft/prado` 4.4 (`master`)

## Installation

```sh
composer require belisoful/prado-analytics
```

Composer registers the package's error messages and class map through `extra.prado`. Add the
module to the application configuration:

```xml
<modules>
  <module id="analytics" class="belisoful\Analytics\TAnalyticsModule" />
</modules>
```

With no `ConnectionID` the tables are created in `analytics.db`, a sqlite file in the runtime
path. For another database, name a `TDataSourceConfig` module:

```xml
<modules>
  <module id="db" class="Prado\Data\TDataSourceConfig">
    <database ConnectionString="mysql:host=localhost;dbname=site" Username="site" Password="secret" />
  </module>
  <module id="analytics" class="belisoful\Analytics\TAnalyticsModule" ConnectionID="db"
      HeatMaps="true" RetentionDays="400" ViewRoles="Administrator" />
</modules>
```

The module creates its four tables on first use (`AutoCreateTables`). The DDL is also in
`config/schema/` for sqlite, MySQL and PostgreSQL, and `prado-cli analytics/schema <driver>`
prints it. The MySQL tables are `utf8mb4_bin`, so text compares by its bytes as it does on
sqlite and PostgreSQL: `/Pricing` and `/pricing` are two pages. The test suite runs on all
three.

The module registers the service `analytics` (`ServiceID`) by itself. The browser reports to
`index.php?analytics=collect`, and the reports are read from `index.php?analytics=report`.

## What is recorded

| Table | A row is | Holds |
|---|---|---|
| `analytics_session` | a visit of a visitor | visitor id, start and last time, landing and exit page, referrer, source, medium, campaign, term, content, channel, device, browser, operating system, language, country, screen, viewport, time zone, counts of page views, hits and events, engaged time |
| `analytics_hit` | a page view, postback, callback or virtual page view | path, page, title, the page before, method, status, server time, the control and parameter of a postback, engaged time, scroll depth, web vitals |
| `analytics_event` | an event | name, category, label, value, parameters, path |
| `analytics_heat` | a heat-map cell of a page, day, kind and viewport class | element selector, cell, count |

A request of the page service becomes a hit:

| Request | Hit kind | Property | Default |
|---|---|---|---|
| a page | page view | `TrackPageViews` | on |
| a postback | postback, with the control and parameter that raised it | `TrackPostBacks` | on |
| a callback of an active control | callback | `TrackCallbacks` | off |
| `PradoAnalytics.page(path, title)` in the browser | virtual page view | `ClientTracking` | on |

A session ends after `SessionTimeout` seconds without a hit (1800), and when another user signs
in on the same browser. A session with one page
view, no event and less than ten seconds of engaged time is a bounce.

**Traffic sources.** `TTrafficClassifier` reads `utm_*` parameters, click ids (`gclid`,
`fbclid`, `msclkid` and others) and the referrer, and assigns a channel: Direct, Organic Search,
Paid Search, Organic Social, Paid Social, Organic Video, AI Assistant, Email, Display,
Affiliates, SMS, Push, Audio, Paid Other, Referral or Other. Hosts in `InternalHosts` and the
site's own host are not referrers.

**Technology.** `TUserAgentParser` reads the browser, its version, the operating system and the
device class (desktop, mobile, tablet, tv, console, bot) from the `User-Agent` header and the
`Sec-CH-UA-*` client hints.

**Country.** The module does no IP lookup. It reads the country from `CountryHeader` (for
example `CF-IPCountry` behind Cloudflare), or from a behavior that implements
`dyResolveCountry`.

### What is not recorded

The first row that applies decides:

| Request | Result |
|---|---|
| `Enabled="false"` | not recorded |
| a `HEAD` or `OPTIONS` request, or a prefetch | not recorded |
| an automated client or an empty user agent, unless `TrackBots` | not recorded |
| `DNT: 1` or `Sec-GPC: 1`, with `HonorDoNotTrack` (on) | not recorded |
| the opt-out cookie | not recorded |
| a path of `ExcludePaths`, an address of `ExcludeIps`, a user in a role of `ExcludeRoles` | not recorded |
| the consent module denies `ConsentCategory`, with `AnonymousWithoutConsent` | recorded with no cookie |
| the consent module denies `ConsentCategory` | not recorded |
| a behavior's `dyShouldTrack` returns false | not recorded |

`ExcludePaths` patterns use `*` for any text. A pattern is matched against the URL path and
against the path as recorded, which carries the page of the page service:
`ExcludePaths="/admin/*,/index.php?page=Admin.*"`.

## Privacy

The package supplies the mechanism; the site owner decides the policy and its legal basis.

| Concern | Property | Default | Meaning |
|---|---|---|---|
| Visitor identity | `IdentityMode` | `Cookie` | `Cookie` keeps a random id in the first-party, HttpOnly, `SameSite=Lax` cookie `_pa` for `CookieLifetime` seconds. `Cookieless` derives the id from the day, the host, the address and the user agent under the application's validation key, changes it every day and stores nothing in the browser. |
| Consent | `ConsentModule`, `ConsentCategory` | none, `analytics` | The id of a module with `isGranted($category)`, such as `TConsentModule` of `belisoful/prado-privacy`. Without consent the request is not recorded, or with `AnonymousWithoutConsent` it is recorded cookieless. |
| Heat-map consent | `HeatMapConsentCategory` | `ConsentCategory` | A separate category for heat-map points. |
| Browser signals | `HonorDoNotTrack` | on | `DNT: 1` and `Sec-GPC: 1` stop recording. |
| Opt-out | cookie `_pa_optout` | | `TAnalyticsModule::setOptedOut(true)` or the service `analytics=optout` sets it. |
| IP address | `IpMode` | `None` | `None` stores no address. `Masked` zeroes the last octet of IPv4 and the last 80 bits of IPv6. `Full` stores it. |
| User | `UserMode` | `Hash` | `None` records no user. `Hash` stores an HMAC of the user name. `Name` stores the name. |
| Retention | `RetentionDays` | 0 (keep) | `purge()` deletes older rows; the cron task `analytics->purge` runs it. |
| Erasure | | | `eraseUser($name)` deletes every session of a user with its hits and events. |

Heat-map points record where a pointer clicked or moved and how far a page was scrolled. They
record no keystrokes, no form values and no page content. The selector of a clicked element is
built from tag names, ids and classes.

## Module properties

| Property | Default | Description |
|---|---|---|
| `Enabled` | `true` | Whether requests are recorded |
| `ConnectionID` | | The id of a `TDataSourceConfig`; empty for a sqlite file in the runtime path |
| `TablePrefix` | `analytics_` | The prefix of the four tables |
| `AutoCreateTables` | `true` | Whether missing tables are created |
| `ServiceID` | `analytics` | The id of the collector and report service |
| `TrackPageViews`, `TrackPostBacks`, `TrackCallbacks` | `true`, `true`, `false` | The request kinds recorded |
| `ClientTracking` | `true` | Whether the tracker script is added to pages |
| `HeatMaps` | `false` | Whether heat-map points are collected |
| `HeatMapKinds` | `click,scroll` | The kinds collected: `click`, `scroll`, `move` |
| `HeatMapSampleRate` | `1` | The share of page views that collect heat-map points |
| `IdentityMode` | `Cookie` | `Cookie` or `Cookieless` |
| `CookieName`, `CookieLifetime` | `_pa`, 395 days | The visitor cookie |
| `SessionTimeout` | `1800` | Seconds without a hit after which a new session starts |
| `HonorDoNotTrack` | `true` | Whether `DNT` and `Sec-GPC` stop recording |
| `ConsentModule`, `ConsentCategory`, `HeatMapConsentCategory`, `AnonymousWithoutConsent` | | See Privacy |
| `IpMode`, `UserMode` | `None`, `Hash` | See Privacy |
| `TrackBots` | `false` | Whether automated clients are recorded |
| `ExcludePaths`, `ExcludeIps`, `ExcludeRoles` | | What is never recorded; `*` stands for any text |
| `QueryParameters` | | Query parameters kept in the recorded path; all others are dropped |
| `SearchParameters` | `q,s,search,query` | Query parameters whose value becomes a `search` event |
| `InternalHosts` | | Further hosts of the site, which are not referrers |
| `CountryHeader`, `ClientIpHeader` | | Request headers a proxy sets with the country and the client address |
| `TimeZone` | the PHP default | The time zone days and hours are counted in |
| `RetentionDays` | `0` | The days rows are kept; 0 keeps them |
| `ViewRoles`, `ViewUsers` | `Administrator`, | Who views the reports; `ViewUsers="*"` admits everyone |
| `ShowManager` | `true` | Whether the manager pill is added for users who view the reports |
| `DashboardUrl` | | The URL the manager links to |
| `Goals` | | Goal name ⇒ a path pattern or `event:<name>`, as JSON or an array |
| `Funnels` | | Funnel name ⇒ its ordered steps, as JSON or an array |

Behaviors can filter four decisions: `dyShouldTrack`, `dyResolveCountry`, `dyResolvePath` and
`dyViewAnalytics`.

## Events

From PHP, in a page or anywhere during a recorded request:

```php
$analytics = $this->getApplication()->getModule('analytics');
$analytics->trackEvent('sign_up', 'newsletter');
$analytics->trackEvent('purchase', 'regular-box', 22.00, ['currency' => 'USD'], 'ecommerce');
```

In the browser:

```js
PradoAnalytics.event('video_play', { label: 'intro', value: 12, category: 'media', params: { quality: 'hd' } });
PradoAnalytics.page('/checkout/step-2', 'Checkout: shipping');   // a virtual page view
```

In markup, a click on the element records the event:

```html
<a href="/brochure.pdf" data-analytics-event="brochure" data-analytics-label="spring">Brochure</a>
```

The script records these by itself:

| Event | When |
|---|---|
| `outbound_click` | a click on a link to another host |
| `file_download` | a click on a link to a document, archive or media file |
| `form_submit` | a form is submitted |
| `js_error` | an uncaught script error |
| `rage_click` | three or more clicks on one spot within a second |
| `search` | a page view with a parameter of `SearchParameters` (recorded on the server) |

## Goals and funnels

A goal is a path pattern (`*` for any text) or an event. A funnel is an ordered list of the
same. A session completes a funnel step only at or after the time it completed the step before.

```xml
<module id="analytics" class="belisoful\Analytics\TAnalyticsModule"
    Goals='{"Signup":"event:sign_up","Checkout":"/index.php?page=Thanks"}'
    Funnels='{"Purchase":["/index.php?page=Home","/index.php?page=Pricing","/index.php?page=Thanks"]}' />
```

## Reports

```php
$analytics = $this->getApplication()->getModule('analytics');
$report = $analytics->getReport();
$filter = $analytics->createFilter('28d', ['device' => 'mobile']);

$report->summary($filter);                // visitors, sessions, page views, bounce rate, ...
$report->compare($filter);                // the same beside the 28 days before, with the change
$report->series($filter);                 // one row per day (or per hour)
$report->breakdown('source', $filter);    // rows of one dimension
$report->page('/index.php?page=Home', $filter);
$report->funnel(['/index.php?page=Home', 'event:sign_up'], $filter);
$report->goals($analytics->getGoals(), $filter);
$report->retention($filter);              // weekly cohorts of new visitors who return
$report->vitals($filter);                 // percentiles and ratings of LCP, INP, CLS, FCP, TTFB
$report->realtime($analytics->getClock()->time());
$report->heat('/index.php?page=Home', $filter);
```

A range is `today`, `yesterday`, `7d`, `28d`, `90d`, `12m`, `mtd`, `ytd`, a date, or
`2026-11-01..2026-11-30`.

Dimensions of a session: `source`, `medium`, `campaign`, `term`, `content`, `channel`,
`referrer`, `device`, `browser`, `browser_version`, `os`, `os_version`, `language`, `country`,
`screen`, `viewport`, `timezone`, `entry`, `exit`, `host`, `visitor_type`, `hour`, `user`. Of a
hit: `path`, `page`, `title`, `status`, `view_hour`, `target`. Of an event: `event`,
`event_category`, `event_label`, `event_path`. `TAnalyticsReport::getDimensions()` returns the
list. A filter holds sessions to a value of any session dimension, to a `path` or to
an `event`.

### Report service

`GET index.php?analytics=report&r=<report>&range=<range>&f[<dimension>]=<value>` returns JSON
`{report, from, to, filters, data}` to a user `canView()` admits, and `403` to any other.

| `r` | Parameters | Data |
|---|---|---|
| `overview` | | totals with comparison, series, the main breakdowns, goals, vitals, realtime |
| `summary` | | totals with comparison |
| `series` | `hourly` | one row per day or hour |
| `breakdown` | `d`, `limit`, `offset` | rows of the dimension `d` |
| `realtime` | `minutes` | visitors on the site now and page views per minute |
| `page` | `path` (required) | one page: totals, series, sources, pages before and after, scroll reach, events |
| `funnel` | `name` or `steps[]` | sessions per step |
| `goals` | | conversions per goal |
| `retention` | | weekly cohorts |
| `vitals` | | web vitals |
| `heat` | `path`, `kind`, `device` | heat-map cells |
| `meta` | | dimensions, goals, funnels, heat-map settings |

### Who views the reports

`canView()` admits a user named in `ViewUsers` or in a role of `ViewRoles` (default
`Administrator`). `ViewUsers="*"` admits everyone and is for development. With the permissions
manager, the permission `analytics_view` can deny a user. Guests never view.

### Dashboard

```xml
<com:belisoful\Analytics\Controls\TAnalyticsDashboard Range="28d" />
```

The control renders one element for a user who views the reports and nothing for any other. Its
script draws, inside a shadow root: the totals with their change against the days before, the
visitors on the site now, visitors and page views over time (with a table view), breakdowns by
page, landing page, channel, source, referrer, campaign, device, browser, operating system,
country, language, screen and event, the goals, each funnel, the web vitals and weekly
retention. A click on a row holds every report to that value. Light and dark follow
`prefers-color-scheme`.

### Command line

| Command | Does |
|---|---|
| `prado-cli analytics/summary [range]` | prints the totals of a range beside those of the range before |
| `prado-cli analytics/top <dimension> [range]` | prints the rows of one dimension |
| `prado-cli analytics/realtime` | prints the visitors of the last five minutes and their pages |
| `prado-cli analytics/purge [days]` | deletes the rows older than the days, or than `RetentionDays` |
| `prado-cli analytics/erase <user>` | deletes every session of a user |
| `prado-cli analytics/schema [driver]` | prints the DDL for `sqlite`, `mysql` or `pgsql` |

## The manager and heat maps

With `ShowManager` (on), a user who views the reports gets the manager on every page: a pill
that shows the page's views in the selected range.

- **Pill.** Drag it anywhere, or focus it and press Alt with an arrow key. Its place is kept in
  `localStorage`.
- **Menu.** A click opens it: switches for the click heat map, the movement heat map and scroll
  reach, the tray, the side the tray docks to, a link to `DashboardUrl`, "Do not record my
  visits", and "Hide until the next page".
- **Tray.** Slides in from the bottom, left or right: the page's views, visitors, engaged time,
  scroll depth, entrances, exits, bounce rate and visitors now, a sparkline of its views, where
  its visitors came from and went next, the most clicked elements (hover one to outline it on
  the page), its events, and the overlay switches with a strength slider and a scale.
- **Overlays.** Drawn on a canvas over the page. The manager's own clicks are not recorded.

```js
PradoAnalyticsManager.openTray();
PradoAnalyticsManager.setLayer('click', true);   // 'click', 'move' or 'scroll'
PradoAnalyticsManager.setDock('right');          // 'bottom', 'left' or 'right'
```

Turn collection on with `HeatMaps="true"`; add pointer movement with
`HeatMapKinds="click,scroll,move"`. `HeatMapSampleRate="0.25"` collects from a quarter of page
views.

Heat maps are stored as counts, not as a row per point:

| Kind | A cell is |
|---|---|
| click | an element (its CSS selector) and a position inside it, in percent of its box, so the map stays on the element when the layout changes |
| move | a position on the page: percent of its width, and a 20-pixel row |
| scroll | the deepest 100-pixel band a page view reached |

Cells are kept per page, day and viewport class (narrow, medium, wide), which the tray filters by.

## The collector

`POST index.php?analytics=collect` takes what the script reports. It is the one endpoint that
accepts input from any visitor:

- A report names its hit by a random 128-bit key the server rendered into that page. A report
  under any other key stores nothing, and the answer does not say whether a key exists.
- A report is accepted for 24 hours after its hit.
- A body is at most 64 KiB. A hit takes at most 200 events and 5,000 heat-map points.
- A request from another origin is refused.
- Every value is cleaned, cut to its column and range-checked. Numbers out of range are dropped.

## What this is not

The package covers the reports a site owner reads most. It does not have: demographics or
interests, cross-device identity, advertising integrations, IP geolocation (it reads a header),
attribution models beyond the source of the session, or sampling and export tooling. A
high-traffic site should use MySQL or PostgreSQL, set `RetentionDays`, and sample heat maps.

## Development

```sh
composer install
composer fulltest                         # php -l, php-cs-fixer, PHPStan, PHPUnit
composer coverage                         # unit suite with a text coverage report (Xdebug)
npm install && npx playwright install chromium
npx playwright test --project=chromium    # the tracker, the manager and the dashboard in a browser
php tests/playwright/seed.php             # invented traffic, for looking at the dashboard by hand
```

The end-to-end application is `tests/playwright/app`. Serve it with
`php -S 127.0.0.1:8383 -t tests/playwright` and open `/app/index.php`.

See [AGENTS.md](AGENTS.md) for the coding standards and [CHANGELOG.md](CHANGELOG.md) for changes.

## License

BSD 3-Clause. See [LICENSE](LICENSE).
