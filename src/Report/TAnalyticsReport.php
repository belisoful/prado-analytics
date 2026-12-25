<?php

/**
 * TAnalyticsReport class file
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/belisoful/prado-analytics
 * @license https://github.com/belisoful/prado-analytics/blob/main/LICENSE
 */

namespace belisoful\Analytics\Report;

use belisoful\Analytics\Data\TAnalyticsSchema;
use belisoful\Analytics\Data\TAnalyticsStore;
use belisoful\Analytics\TAnalyticsHeatKind;
use belisoful\Analytics\TAnalyticsHitKind;
use Prado\Exceptions\TInvalidDataValueException;

/**
 * TAnalyticsReport class.
 *
 * TAnalyticsReport reads the analytics tables into reports. Every report takes a
 * {@see TAnalyticsFilter}: a range of days and the dimension values the sessions must have.
 *
 * | Report | Answers |
 * |---|---|
 * | {@see summary()} | the totals of the range: visitors, sessions, page views, events, bounce rate, durations |
 * | {@see compare()} | the totals beside those of the range before |
 * | {@see series()} | the totals of each day, or of each hour |
 * | {@see breakdown()} | the totals of each value of one dimension |
 * | {@see realtime()} | the visitors of the last minutes and what they view |
 * | {@see page()} | one page: its totals, sources, next pages, events and scroll depths |
 * | {@see flow()} | the pages viewed before or after one page |
 * | {@see funnel()} | the sessions that reach each step of an ordered list |
 * | {@see goals()} | the sessions that complete each goal |
 * | {@see retention()} | the new visitors of each week that return in later weeks |
 * | {@see vitals()} | the percentiles of the web vitals |
 * | {@see heat()} | the cells of a heat map of one page |
 *
 * ```php
 * $report = new TAnalyticsReport($store);
 * $filter = TAnalyticsFilter::fromRange('28d', $today, ['device' => 'mobile']);
 * $totals = $report->summary($filter);
 * $pages = $report->breakdown('path', $filter, 25);
 * ```
 *
 * A dimension belongs to one of three tables, and the table decides the metrics of a row:
 *
 * | Dimensions | Metrics of a row |
 * |---|---|
 * | {@see SESSION_DIMENSIONS} | `sessions`, `visitors`, `pageviews`, `events`, `bounce_rate`, `avg_duration`, `avg_engaged` |
 * | {@see HIT_DIMENSIONS} | `pageviews`, `visitors`, `avg_engaged`, `avg_scroll`, `avg_server_ms`; `path` adds `entrances`, `exits`, `bounce_rate` |
 * | {@see EVENT_DIMENSIONS} | `events`, `visitors`, `sessions`, `value` |
 *
 * A session counts on the day it starts. A page view and an event count on the day they happen.
 * The `path` and `event` of a filter select the sessions that viewed that page or raised that
 * event. Where a report counts page views or events ({@see summary()}, {@see series()},
 * {@see breakdown()}, {@see page()}, {@see vitals()}), `path` also holds them to that page and
 * `event` holds the events to that name. {@see flow()}, {@see funnel()} and {@see goals()} name
 * pages and events of their own, so there the two only select sessions.
 * A session is a bounce when it has one page view or none, no event, and less than
 * {@see ENGAGED_MS} of engaged time. Durations are seconds; `avg_engaged` and the vitals are
 * milliseconds.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @since 0.1.0
 */
class TAnalyticsReport
{
	/** The engaged time, in milliseconds, from which a session of one page view is no bounce. */
	public const ENGAGED_MS = 10000;

	/** The most rows a breakdown returns. */
	public const MAX_LIMIT = 500;

	/** The most rows a report reads to aggregate in PHP. */
	public const MAX_ROWS = 200000;

	/** The most steps of a funnel. */
	public const MAX_STEPS = 12;

	/** @var array<string, string> dimension => column of the session table */
	public const SESSION_DIMENSIONS = [
		'source' => 'source',
		'medium' => 'medium',
		'campaign' => 'campaign',
		'term' => 'term',
		'content' => 'content',
		'channel' => 'channel',
		'referrer' => 'referrer_host',
		'device' => 'device',
		'browser' => 'browser',
		'browser_version' => 'browser_version',
		'os' => 'os',
		'os_version' => 'os_version',
		'language' => 'language',
		'country' => 'country',
		'screen' => 'screen',
		'viewport' => 'viewport',
		'timezone' => 'timezone',
		'entry' => 'entry_path',
		'exit' => 'exit_path',
		'host' => 'host',
		'visitor_type' => 'is_new',
		'hour' => 'hour',
		'user' => 'user_id',
	];

	/** @var array<string, array{string, int[]}> dimension => [column of the hit table, the hit kinds it counts] */
	public const HIT_DIMENSIONS = [
		'path' => ['path', [TAnalyticsHitKind::PageView, TAnalyticsHitKind::Virtual]],
		'page' => ['page', [TAnalyticsHitKind::PageView, TAnalyticsHitKind::Virtual]],
		'title' => ['title', [TAnalyticsHitKind::PageView, TAnalyticsHitKind::Virtual]],
		'status' => ['status', [TAnalyticsHitKind::PageView]],
		'view_hour' => ['hour', [TAnalyticsHitKind::PageView, TAnalyticsHitKind::Virtual]],
		'target' => ['target', [TAnalyticsHitKind::PostBack, TAnalyticsHitKind::Callback]],
	];

	/** @var array<string, string> dimension => column of the event table */
	public const EVENT_DIMENSIONS = [
		'event' => 'name',
		'event_category' => 'category',
		'event_label' => 'label',
		'event_path' => 'path',
	];

	/** The session columns that hold a number: a filter on one compares numbers. */
	public const INTEGER_COLUMNS = ['is_new', 'hour'];

	/** @var array<string, array{int, int}> vital => [the greatest good value, the greatest value that needs improvement] */
	public const VITAL_THRESHOLDS = [
		'lcp' => [2500, 4000],
		'inp' => [200, 500],
		'cls' => [100, 250],
		'fcp' => [1800, 3000],
		'ttfb' => [800, 1800],
	];

	/**
	 * @param TAnalyticsStore $store the store whose tables are read
	 */
	public function __construct(private TAnalyticsStore $store)
	{
	}

	/**
	 * @return TAnalyticsStore the store whose tables are read
	 */
	public function getStore(): TAnalyticsStore
	{
		return $this->store;
	}

	/**
	 * @return string[] every dimension {@see breakdown()} takes
	 */
	public static function getDimensions(): array
	{
		return \array_merge(\array_keys(self::SESSION_DIMENSIONS), \array_keys(self::HIT_DIMENSIONS), \array_keys(self::EVENT_DIMENSIONS));
	}

	/**
	 * Returns the totals of a range.
	 * @param TAnalyticsFilter $filter the days and the dimension values
	 * @throws TInvalidDataValueException when the filter names an unknown dimension
	 * @return array<string, float|int> `visitors`, `sessions`, `new_visitors`, `pageviews`, `events`, `bounces`, `bounce_rate`, `engagement_rate`, `pages_per_session`, `avg_duration`, `avg_engaged`
	 */
	public function summary(TAnalyticsFilter $filter): array
	{
		$params = [];
		$row = $this->row(
			'SELECT COUNT(*) AS sessions, COUNT(DISTINCT s.visitor) AS visitors, SUM(s.is_new) AS new_visitors, '
			. $this->bounceSum() . ' AS bounces, SUM(s.last_at - s.started_at) AS duration, SUM(s.engaged_ms) AS engaged_ms'
			. ' FROM ' . $this->store->table(TAnalyticsSchema::SESSION) . ' s WHERE ' . $this->where($filter, 's', $params),
			$params
		);
		$sessions = (int) ($row['sessions'] ?? 0);
		$pageviews = $this->countHits($filter, [TAnalyticsHitKind::PageView, TAnalyticsHitKind::Virtual]);
		$params = [];
		$events = (int) $this->scalar(
			'SELECT COUNT(*) FROM ' . $this->store->table(TAnalyticsSchema::EVENT) . ' e' . $this->joinFor($filter, 'e')
			. ' WHERE ' . $this->where($filter, 'e', $params),
			$params
		);
		$bounces = (int) ($row['bounces'] ?? 0);
		return [
			'visitors' => (int) ($row['visitors'] ?? 0),
			'sessions' => $sessions,
			'new_visitors' => (int) ($row['new_visitors'] ?? 0),
			'pageviews' => $pageviews,
			'events' => $events,
			'bounces' => $bounces,
			'bounce_rate' => $this->ratio($bounces, $sessions),
			'engagement_rate' => $sessions > 0 ? \round(1 - $bounces / $sessions, 4) : 0.0,
			'pages_per_session' => $sessions > 0 ? \round($pageviews / $sessions, 2) : 0.0,
			'avg_duration' => $sessions > 0 ? (int) \round(((int) ($row['duration'] ?? 0)) / $sessions) : 0,
			'avg_engaged' => $sessions > 0 ? (int) \round(((int) ($row['engaged_ms'] ?? 0)) / $sessions) : 0,
		];
	}

	/**
	 * Returns the totals of a range beside those of the range before it.
	 * @param TAnalyticsFilter $filter the days and the dimension values
	 * @throws TInvalidDataValueException when the filter names an unknown dimension
	 * @return array{current: array<string, float|int>, previous: array<string, float|int>, change: array<string, ?float>} the two summaries and, for each metric, the change as a fraction of the previous value; null where the previous value is zero
	 */
	public function compare(TAnalyticsFilter $filter): array
	{
		$current = $this->summary($filter);
		$previous = $this->summary($filter->getPrevious());
		$change = [];
		foreach ($current as $metric => $value) {
			$before = $previous[$metric];
			$change[$metric] = $before == 0 ? null : \round(($value - $before) / $before, 4);
		}
		return ['current' => $current, 'previous' => $previous, 'change' => $change];
	}

	/**
	 * Returns the totals of each day of a range, or of each hour.
	 * @param TAnalyticsFilter $filter the days and the dimension values
	 * @param bool $hourly whether a row is an hour; else a day
	 * @throws TInvalidDataValueException when the filter names an unknown dimension
	 * @return array<int, array<string, int|string>> one row per day or hour, in order, each with `day`, `date`, `hour` (hourly only), `visitors`, `sessions`, `pageviews`, `events`; a period with no traffic has zeros
	 */
	public function series(TAnalyticsFilter $filter, bool $hourly = false): array
	{
		$group = $hourly ? 'day, hour' : 'day';
		$rows = [];
		for ($day = $filter->getFrom(); $day <= $filter->getTo(); $day++) {
			for ($hour = 0; $hour < ($hourly ? 24 : 1); $hour++) {
				$row = ['day' => $day, 'date' => TAnalyticsFilter::dateOf($day)];
				if ($hourly) {
					$row['hour'] = $hour;
				}
				$rows[$day * 24 + $hour] = $row + ['visitors' => 0, 'sessions' => 0, 'pageviews' => 0, 'events' => 0];
			}
		}
		$params = [];
		$found = $this->rows(
			'SELECT ' . $this->prefixed($group, 's') . ', COUNT(*) AS sessions, COUNT(DISTINCT s.visitor) AS visitors FROM '
			. $this->store->table(TAnalyticsSchema::SESSION) . ' s WHERE ' . $this->where($filter, 's', $params)
			. ' GROUP BY ' . $this->prefixed($group, 's'),
			$params
		);
		foreach ($found as $row) {
			$key = (int) $row['day'] * 24 + (int) ($row['hour'] ?? 0);
			$rows[$key]['sessions'] = (int) $row['sessions'];
			$rows[$key]['visitors'] = (int) $row['visitors'];
		}
		$params = [];
		$found = $this->rows(
			'SELECT ' . $this->prefixed($group, 'h') . ', COUNT(*) AS pageviews FROM '
			. $this->store->table(TAnalyticsSchema::HIT) . ' h' . $this->joinFor($filter, 'h')
			. ' WHERE ' . $this->where($filter, 'h', $params) . ' AND ' . $this->kinds([TAnalyticsHitKind::PageView, TAnalyticsHitKind::Virtual])
			. ' GROUP BY ' . $this->prefixed($group, 'h'),
			$params
		);
		foreach ($found as $row) {
			$rows[(int) $row['day'] * 24 + (int) ($row['hour'] ?? 0)]['pageviews'] = (int) $row['pageviews'];
		}
		$params = [];
		$found = $this->rows(
			'SELECT ' . $this->prefixed($group, 'e') . ', COUNT(*) AS events FROM '
			. $this->store->table(TAnalyticsSchema::EVENT) . ' e' . $this->joinFor($filter, 'e')
			. ' WHERE ' . $this->where($filter, 'e', $params) . ' GROUP BY ' . $this->prefixed($group, 'e'),
			$params
		);
		foreach ($found as $row) {
			$rows[(int) $row['day'] * 24 + (int) ($row['hour'] ?? 0)]['events'] = (int) $row['events'];
		}
		return \array_values($rows);
	}

	/**
	 * Returns the totals of each value of one dimension, the greatest first.
	 * @param string $dimension a dimension of {@see getDimensions()}
	 * @param TAnalyticsFilter $filter the days and the dimension values
	 * @param int $limit the most rows, up to {@see MAX_LIMIT}
	 * @param int $offset the rows to skip
	 * @throws TInvalidDataValueException when the dimension, or one the filter names, is unknown
	 * @return array<int, array<string, float|int|string>> the rows; each has `label` and the metrics of its table
	 */
	public function breakdown(string $dimension, TAnalyticsFilter $filter, int $limit = 25, int $offset = 0): array
	{
		$limit = \max(1, \min(self::MAX_LIMIT, $limit));
		$page = ' LIMIT ' . $limit . ' OFFSET ' . \max(0, $offset);
		if (isset(self::SESSION_DIMENSIONS[$dimension])) {
			return $this->sessionBreakdown(self::SESSION_DIMENSIONS[$dimension], $filter, $page);
		}
		if (isset(self::HIT_DIMENSIONS[$dimension])) {
			[$column, $kinds] = self::HIT_DIMENSIONS[$dimension];
			$rows = $this->hitBreakdown($column, $kinds, $filter, $page);
			return $dimension === 'path' ? $this->withEntrances($rows, $filter) : $rows;
		}
		if (isset(self::EVENT_DIMENSIONS[$dimension])) {
			return $this->eventBreakdown(self::EVENT_DIMENSIONS[$dimension], $filter, $page);
		}
		throw new TInvalidDataValueException('analytics_dimension_unknown', $dimension);
	}

	/**
	 * Returns the visitors of the last minutes and what they view.
	 * @param int $now the current Unix time
	 * @param int $minutes the length of the per-minute series, 1 to 60
	 * @param int $active the seconds since its last activity within which a session is active
	 * @return array{visitors: int, pageviews: int, minutes: int[], pages: array<int, array{label: string, visitors: int}>, sources: array<int, array{label: string, visitors: int}>, devices: array<int, array{label: string, visitors: int}>, events: array<int, array<string, mixed>>} the active visitors, the page views of the series, the page views of each minute oldest first, and the pages, sources and devices of the active sessions, with the latest events
	 */
	public function realtime(int $now, int $minutes = 30, int $active = 300): array
	{
		$minutes = \max(1, \min(60, $minutes));
		$since = $now - $active;
		$sessions = $this->store->table(TAnalyticsSchema::SESSION);
		$visitors = (int) $this->scalar('SELECT COUNT(DISTINCT visitor) FROM ' . $sessions . ' WHERE last_at >= :since', [':since' => $since]);
		$start = $now - $minutes * 60;
		$series = \array_fill(0, $minutes, 0);
		$times = $this->rows(
			'SELECT at FROM ' . $this->store->table(TAnalyticsSchema::HIT) . ' WHERE at > :start AND '
			. $this->kinds([TAnalyticsHitKind::PageView, TAnalyticsHitKind::Virtual], '') . ' ORDER BY at DESC LIMIT ' . self::MAX_ROWS,
			[':start' => $start]
		);
		foreach ($times as $row) {
			$index = \intdiv((int) $row['at'] - $start - 1, 60);
			if ($index >= 0 && $index < $minutes) {
				$series[$index]++;
			}
		}
		$top = function (string $column) use ($sessions, $since): array {
			$rows = $this->rows(
				'SELECT ' . $column . ' AS label, COUNT(DISTINCT visitor) AS visitors FROM ' . $sessions
				. ' WHERE last_at >= :since GROUP BY ' . $column . ' ORDER BY visitors DESC, ' . $this->byLabel(TAnalyticsSchema::SESSION, $column) . ' LIMIT 10',
				[':since' => $since]
			);
			return \array_map(fn (array $row): array => ['label' => (string) $row['label'], 'visitors' => (int) $row['visitors']], $rows);
		};
		$events = $this->rows(
			'SELECT at, name, label, path FROM ' . $this->store->table(TAnalyticsSchema::EVENT)
			. ' WHERE at > :start ORDER BY at DESC, id DESC LIMIT 20',
			[':start' => $start]
		);
		return [
			'visitors' => $visitors,
			'pageviews' => \array_sum($series),
			'minutes' => $series,
			'pages' => $top('exit_path'),
			'sources' => $top('source'),
			'devices' => $top('device'),
			'events' => \array_map(fn (array $row): array => ['at' => (int) $row['at'], 'name' => (string) $row['name'], 'label' => (string) $row['label'], 'path' => (string) $row['path']], $events),
		];
	}

	/**
	 * Returns the report of one page.
	 * @param string $path the page
	 * @param TAnalyticsFilter $filter the days and the dimension values
	 * @throws TInvalidDataValueException when the path is empty, or the filter names an unknown dimension
	 * @return array<string, mixed> `path`, `totals` (the `path` breakdown row of the page), `series` (page views of each day), `sources`, `next`, `previous`, `events` and `scroll` (the page views that reached 25, 50, 75 and 100 percent)
	 */
	public function page(string $path, TAnalyticsFilter $filter): array
	{
		// A filter ignores an empty value, so an empty path would report on every page.
		if ($path === '') {
			throw new TInvalidDataValueException('analytics_path_required');
		}
		$onPage = $filter->with('path', $path);
		$params = [];
		$totals = $this->withEntrances($this->hitBreakdown('path', self::HIT_DIMENSIONS['path'][1], $onPage, ' LIMIT 1'), $filter);
		$series = [];
		foreach ($this->series($onPage) as $row) {
			$series[] = ['day' => $row['day'], 'date' => $row['date'], 'pageviews' => $row['pageviews']];
		}
		$scroll = $this->row(
			'SELECT COUNT(*) AS views, SUM(CASE WHEN h.scroll >= 25 THEN 1 ELSE 0 END) AS q25, SUM(CASE WHEN h.scroll >= 50 THEN 1 ELSE 0 END) AS q50,'
			. ' SUM(CASE WHEN h.scroll >= 75 THEN 1 ELSE 0 END) AS q75, SUM(CASE WHEN h.scroll >= 100 THEN 1 ELSE 0 END) AS q100 FROM '
			. $this->store->table(TAnalyticsSchema::HIT) . ' h' . $this->joinFor($onPage, 'h')
			. ' WHERE ' . $this->where($onPage, 'h', $params) . ' AND h.scroll > 0 AND ' . $this->kinds(self::HIT_DIMENSIONS['path'][1]),
			$params
		);
		return [
			'path' => $path,
			'totals' => $totals[0] ?? ['label' => $path, 'pageviews' => 0, 'visitors' => 0, 'avg_engaged' => 0, 'avg_scroll' => 0, 'avg_server_ms' => 0, 'entrances' => 0, 'exits' => 0, 'bounce_rate' => 0.0],
			'series' => $series,
			'sources' => $this->sessionBreakdown('source', $filter->with('entry', $path), ' LIMIT 10'),
			'next' => $this->flow($path, $filter, true),
			'previous' => $this->flow($path, $filter, false),
			'events' => $this->eventBreakdown('name', $onPage, ' LIMIT 10'),
			'scroll' => [
				'views' => (int) ($scroll['views'] ?? 0),
				'25' => (int) ($scroll['q25'] ?? 0),
				'50' => (int) ($scroll['q50'] ?? 0),
				'75' => (int) ($scroll['q75'] ?? 0),
				'100' => (int) ($scroll['q100'] ?? 0),
			],
		];
	}

	/**
	 * Returns the pages viewed after a page, or before it. A reload of the page is no move to another.
	 * @param string $path the page
	 * @param TAnalyticsFilter $filter the days and the dimension values
	 * @param bool $next whether the pages viewed after it are returned; else the pages viewed before it
	 * @param int $limit the most rows
	 * @throws TInvalidDataValueException when the filter names an unknown dimension
	 * @return array<int, array{label: string, pageviews: int}> the pages, the most viewed first
	 */
	public function flow(string $path, TAnalyticsFilter $filter, bool $next = true, int $limit = 10): array
	{
		$params = [];
		// The page is the report's own, so a `path` of the filter selects sessions.
		$where = $this->where($filter, 'h', $params, false);
		$params[':flow'] = $path;
		[$select, $match] = $next ? ['h.path', 'h.prev_path'] : ['h.prev_path', 'h.path'];
		$rows = $this->rows(
			'SELECT ' . $select . ' AS label, COUNT(*) AS pageviews FROM ' . $this->store->table(TAnalyticsSchema::HIT) . ' h'
			. $this->joinFor($filter, 'h') . ' WHERE ' . $where . ' AND ' . $match . ' = :flow AND ' . $select . " <> '' AND h.path <> h.prev_path AND "
			. $this->kinds([TAnalyticsHitKind::PageView, TAnalyticsHitKind::Virtual])
			. ' GROUP BY ' . $select . ' ORDER BY pageviews DESC, ' . $this->byLabel(TAnalyticsSchema::HIT, $select) . ' LIMIT ' . \max(1, \min(self::MAX_LIMIT, $limit)),
			$params
		);
		return \array_map(fn (array $row): array => ['label' => (string) $row['label'], 'pageviews' => (int) $row['pageviews']], $rows);
	}

	/**
	 * Returns the sessions that reach each step of an ordered list.
	 *
	 * A step is a page path, in which `*` stands for any text, or `event:` and an event name. A
	 * session reaches a step when it reached the step before and the page view or event of the
	 * step happens at that time or later.
	 * @param string[] $steps the steps, in order
	 * @param TAnalyticsFilter $filter the days and the dimension values
	 * @throws TInvalidDataValueException when there are no steps or more than {@see MAX_STEPS}, or the filter names an unknown dimension
	 * @return array<int, array{step: string, sessions: int, rate: float, drop: float}> one row per step: the sessions that reach it, their share of the first step, and the share of the step before that did not reach it
	 */
	public function funnel(array $steps, TAnalyticsFilter $filter): array
	{
		$steps = \array_values(\array_filter(\array_map(fn ($step): string => \is_string($step) ? \trim($step) : '', $steps), fn (string $step): bool => $step !== ''));
		if ($steps === [] || \count($steps) > self::MAX_STEPS) {
			throw new TInvalidDataValueException('analytics_funnel_invalid', \count($steps), self::MAX_STEPS);
		}
		/** @var ?array<int, int> $reached session id => the time it reached the step before */
		$reached = null;
		$result = [];
		$first = 0;
		$before = 0;
		foreach ($steps as $index => $step) {
			$next = [];
			foreach ($this->stepTimes($step, $filter) as $session => $times) {
				if ($reached === null) {
					$next[$session] = $times[0];
					continue;
				}
				if (!isset($reached[$session])) {
					continue;
				}
				foreach ($times as $time) {
					if ($time >= $reached[$session]) {
						$next[$session] = $time;
						break;
					}
				}
			}
			$reached = $next;
			$count = \count($reached);
			if ($index === 0) {
				$first = $count;
			}
			$result[] = [
				'step' => $step,
				'sessions' => $count,
				'rate' => $this->ratio($count, $first),
				'drop' => $index === 0 || $before === 0 ? 0.0 : \round(1 - $count / $before, 4),
			];
			$before = $count;
		}
		return $result;
	}

	/**
	 * Returns the sessions that complete each goal.
	 * @param array<string, string> $goals goal name => a page path in which `*` stands for any text, or `event:` and an event name
	 * @param TAnalyticsFilter $filter the days and the dimension values
	 * @throws TInvalidDataValueException when the filter names an unknown dimension
	 * @return array<int, array{goal: string, match: string, conversions: int, visitors: int, rate: float}> one row per goal: the sessions and visitors that complete it and their share of all sessions of the filter
	 */
	public function goals(array $goals, TAnalyticsFilter $filter): array
	{
		$params = [];
		$sessions = (int) $this->scalar(
			'SELECT COUNT(*) FROM ' . $this->store->table(TAnalyticsSchema::SESSION) . ' s WHERE ' . $this->where($filter, 's', $params),
			$params
		);
		$result = [];
		foreach ($goals as $name => $match) {
			$match = \trim((string) $match);
			if ($match === '') {
				continue;
			}
			$params = [];
			[$table, $alias, $condition] = $this->stepCondition($match, $params);
			$row = $this->row(
				'SELECT COUNT(DISTINCT ' . $alias . '.session_id) AS conversions, COUNT(DISTINCT ' . $alias . '.visitor) AS visitors FROM '
				. $table . ' ' . $alias . $this->joinFor($filter, $alias) . ' WHERE ' . $this->where($filter, $alias, $params, false) . ' AND ' . $condition,
				$params
			);
			$conversions = (int) ($row['conversions'] ?? 0);
			$result[] = [
				'goal' => (string) $name,
				'match' => $match,
				'conversions' => $conversions,
				'visitors' => (int) ($row['visitors'] ?? 0),
				'rate' => $this->ratio($conversions, $sessions),
			];
		}
		return $result;
	}

	/**
	 * Returns the new visitors of each week that return in later weeks.
	 *
	 * A cohort is the visitors whose first session starts in one week of the range. A week is
	 * seven days counted from the first day of the range.
	 * @param TAnalyticsFilter $filter the days and the dimension values
	 * @throws TInvalidDataValueException when the filter names an unknown dimension
	 * @return array<int, array{week: int, date: string, visitors: int, returned: int[], rates: float[]}> one row per week: the first date of the week, its new visitors, and for each week from the cohort's own onward, the visitors that have a session in it and their share
	 */
	public function retention(TAnalyticsFilter $filter): array
	{
		$sessions = $this->store->table(TAnalyticsSchema::SESSION);
		$params = [];
		$firsts = $this->rows(
			'SELECT s.visitor, MIN(s.day) AS day FROM ' . $sessions . ' s WHERE ' . $this->where($filter, 's', $params)
			. ' AND s.is_new = 1 GROUP BY s.visitor LIMIT ' . self::MAX_ROWS,
			$params
		);
		$from = $filter->getFrom();
		$weeks = \intdiv($filter->getLength() + 6, 7);
		$cohortOf = [];
		$cohorts = [];
		for ($week = 0; $week < $weeks; $week++) {
			$cohorts[$week] = ['week' => $week, 'date' => TAnalyticsFilter::dateOf($from + $week * 7), 'visitors' => 0, 'seen' => []];
		}
		foreach ($firsts as $row) {
			$week = \intdiv((int) $row['day'] - $from, 7);
			$cohortOf[(string) $row['visitor']] = $week;
			$cohorts[$week]['visitors']++;
		}
		$params = [];
		$activity = $this->rows(
			'SELECT s.visitor, s.day FROM ' . $sessions . ' s WHERE ' . $this->where($filter, 's', $params)
			. ' GROUP BY s.visitor, s.day LIMIT ' . self::MAX_ROWS,
			$params
		);
		foreach ($activity as $row) {
			$visitor = (string) $row['visitor'];
			if (isset($cohortOf[$visitor])) {
				$cohorts[$cohortOf[$visitor]]['seen'][\intdiv((int) $row['day'] - $from, 7)][$visitor] = true;
			}
		}
		$result = [];
		foreach ($cohorts as $week => $cohort) {
			$returned = [];
			$rates = [];
			for ($later = $week; $later < $weeks; $later++) {
				$count = \count($cohort['seen'][$later] ?? []);
				$returned[] = $count;
				$rates[] = $this->ratio($count, $cohort['visitors']);
			}
			$result[] = ['week' => $week, 'date' => $cohort['date'], 'visitors' => $cohort['visitors'], 'returned' => $returned, 'rates' => $rates];
		}
		return $result;
	}

	/**
	 * Returns the percentiles of the web vitals.
	 *
	 * The values are those of the latest hits that report the vital, up to 10000 of them. A page
	 * view and a postback both load a page, and both report.
	 * `cls` is the layout shift times 1000; the others are milliseconds.
	 * @param TAnalyticsFilter $filter the days and the dimension values; `path` holds the report to one page
	 * @throws TInvalidDataValueException when the filter names an unknown dimension
	 * @return array<string, array{samples: int, p50: ?int, p75: ?int, p90: ?int, rating: string, good: float}> vital => the count of values, three percentiles, the rating of the 75th percentile (`good`, `needs-improvement`, `poor`, or empty without values) and the share of values that are good
	 */
	public function vitals(TAnalyticsFilter $filter): array
	{
		$result = [];
		foreach (self::VITAL_THRESHOLDS as $vital => [$good, $poor]) {
			$params = [];
			$rows = $this->rows(
				'SELECT h.' . $vital . ' AS value FROM ' . $this->store->table(TAnalyticsSchema::HIT) . ' h' . $this->joinFor($filter, 'h')
				. ' WHERE ' . $this->where($filter, 'h', $params) . ' AND h.' . $vital . ' IS NOT NULL ORDER BY h.id DESC LIMIT 10000',
				$params
			);
			$values = \array_map(fn (array $row): int => (int) $row['value'], $rows);
			\sort($values);
			$count = \count($values);
			$p75 = $this->percentile($values, 0.75);
			$result[$vital] = [
				'samples' => $count,
				'p50' => $this->percentile($values, 0.50),
				'p75' => $p75,
				'p90' => $this->percentile($values, 0.90),
				'rating' => $p75 === null ? '' : ($p75 <= $good ? 'good' : ($p75 <= $poor ? 'needs-improvement' : 'poor')),
				'good' => $this->ratio(\count(\array_filter($values, fn (int $value): bool => $value <= $good)), $count),
			];
		}
		return $result;
	}

	/**
	 * Returns the cells of a heat map of one page.
	 * @param string $path the page
	 * @param TAnalyticsFilter $filter the days; its dimension values do not apply, since a cell is a count with no session
	 * @param int $kind the kind of cell, a {@see TAnalyticsHeatKind} value
	 * @param ?int $device the width class of the viewport (0 wide, 1 medium, 2 narrow); null for all
	 * @param int $limit the most cells, the fullest first
	 * @return array{path: string, kind: int, total: int, max: int, views: int, cells: array<int, array{s: string, x: int, y: int, n: int}>} the cells (`s` the selector, `x` and `y` the column and row, `n` the count), the sum and the greatest of their counts, and the page views of the page in the range
	 */
	public function heat(string $path, TAnalyticsFilter $filter, int $kind = TAnalyticsHeatKind::Click, ?int $device = null, int $limit = 20000): array
	{
		$params = [':path' => $path, ':kind' => $kind, ':from' => $filter->getFrom(), ':to' => $filter->getTo()];
		$sql = 'SELECT selector, gx, gy, SUM(n) AS n FROM ' . $this->store->table(TAnalyticsSchema::HEAT)
			. ' WHERE path = :path AND kind = :kind AND day >= :from AND day <= :to';
		if ($device !== null) {
			$sql .= ' AND device = :device';
			$params[':device'] = $device;
		}
		$rows = $this->rows($sql . ' GROUP BY selector, gx, gy ORDER BY n DESC LIMIT ' . \max(1, \min(self::MAX_ROWS, $limit)), $params);
		$cells = [];
		$total = 0;
		$max = 0;
		foreach ($rows as $row) {
			$n = (int) $row['n'];
			$cells[] = ['s' => (string) $row['selector'], 'x' => (int) $row['gx'], 'y' => (int) $row['gy'], 'n' => $n];
			$total += $n;
			$max = \max($max, $n);
		}
		$views = (int) $this->scalar(
			'SELECT COUNT(*) FROM ' . $this->store->table(TAnalyticsSchema::HIT) . ' WHERE path = :path AND day >= :from AND day <= :to AND '
			. $this->kinds([TAnalyticsHitKind::PageView, TAnalyticsHitKind::Virtual], ''),
			[':path' => $path, ':from' => $filter->getFrom(), ':to' => $filter->getTo()]
		);
		return ['path' => $path, 'kind' => $kind, 'total' => $total, 'max' => $max, 'views' => $views, 'cells' => $cells];
	}

	/**
	 * @param string $column a column of the session table
	 * @param TAnalyticsFilter $filter the days and the dimension values
	 * @param string $page the `LIMIT` clause
	 * @return array<int, array<string, float|int|string>> the session metrics of each value of the column
	 */
	protected function sessionBreakdown(string $column, TAnalyticsFilter $filter, string $page): array
	{
		$params = [];
		$rows = $this->rows(
			'SELECT s.' . $column . ' AS label, COUNT(*) AS sessions, COUNT(DISTINCT s.visitor) AS visitors, SUM(s.pageviews) AS pageviews,'
			. ' SUM(s.events) AS events, ' . $this->bounceSum() . ' AS bounces, SUM(s.last_at - s.started_at) AS duration, SUM(s.engaged_ms) AS engaged_ms'
			. ' FROM ' . $this->store->table(TAnalyticsSchema::SESSION) . ' s WHERE ' . $this->where($filter, 's', $params)
			. ' GROUP BY s.' . $column . ' ORDER BY sessions DESC, ' . $this->byLabel(TAnalyticsSchema::SESSION, 's.' . $column) . $page,
			$params
		);
		$result = [];
		foreach ($rows as $row) {
			$sessions = (int) $row['sessions'];
			$result[] = [
				'label' => (string) $row['label'],
				'sessions' => $sessions,
				'visitors' => (int) $row['visitors'],
				'pageviews' => (int) $row['pageviews'],
				'events' => (int) $row['events'],
				'bounce_rate' => $this->ratio((int) $row['bounces'], $sessions),
				'avg_duration' => (int) \round((int) $row['duration'] / $sessions),
				'avg_engaged' => (int) \round((int) $row['engaged_ms'] / $sessions),
			];
		}
		return $result;
	}

	/**
	 * @param string $column a column of the hit table
	 * @param int[] $kinds the hit kinds counted
	 * @param TAnalyticsFilter $filter the days and the dimension values
	 * @param string $page the `LIMIT` clause
	 * @return array<int, array<string, float|int|string>> the hit metrics of each value of the column
	 */
	protected function hitBreakdown(string $column, array $kinds, TAnalyticsFilter $filter, string $page): array
	{
		$params = [];
		$rows = $this->rows(
			'SELECT h.' . $column . ' AS label, COUNT(*) AS pageviews, COUNT(DISTINCT h.visitor) AS visitors, SUM(h.engaged_ms) AS engaged_ms,'
			. ' SUM(h.scroll) AS scroll, SUM(CASE WHEN h.scroll > 0 THEN 1 ELSE 0 END) AS scrolled, SUM(h.duration_ms) AS duration_ms'
			. ' FROM ' . $this->store->table(TAnalyticsSchema::HIT) . ' h' . $this->joinFor($filter, 'h')
			. ' WHERE ' . $this->where($filter, 'h', $params) . ' AND ' . $this->kinds($kinds)
			. ' GROUP BY h.' . $column . ' ORDER BY pageviews DESC, ' . $this->byLabel(TAnalyticsSchema::HIT, 'h.' . $column) . $page,
			$params
		);
		$result = [];
		foreach ($rows as $row) {
			$views = (int) $row['pageviews'];
			$scrolled = (int) $row['scrolled'];
			$result[] = [
				'label' => (string) $row['label'],
				'pageviews' => $views,
				'visitors' => (int) $row['visitors'],
				'avg_engaged' => (int) \round((int) $row['engaged_ms'] / $views),
				'avg_scroll' => $scrolled > 0 ? (int) \round((int) $row['scroll'] / $scrolled) : 0,
				'avg_server_ms' => (int) \round((int) $row['duration_ms'] / $views),
			];
		}
		return $result;
	}

	/**
	 * @param string $column a column of the event table
	 * @param TAnalyticsFilter $filter the days and the dimension values
	 * @param string $page the `LIMIT` clause
	 * @return array<int, array<string, float|int|string>> the event metrics of each value of the column
	 */
	protected function eventBreakdown(string $column, TAnalyticsFilter $filter, string $page): array
	{
		$params = [];
		$rows = $this->rows(
			'SELECT e.' . $column . ' AS label, COUNT(*) AS events, COUNT(DISTINCT e.visitor) AS visitors, COUNT(DISTINCT e.session_id) AS sessions,'
			. ' SUM(e.value) AS value FROM ' . $this->store->table(TAnalyticsSchema::EVENT) . ' e' . $this->joinFor($filter, 'e')
			. ' WHERE ' . $this->where($filter, 'e', $params) . ' GROUP BY e.' . $column . ' ORDER BY events DESC, ' . $this->byLabel(TAnalyticsSchema::EVENT, 'e.' . $column) . $page,
			$params
		);
		return \array_map(fn (array $row): array => [
			'label' => (string) $row['label'],
			'events' => (int) $row['events'],
			'visitors' => (int) $row['visitors'],
			'sessions' => (int) $row['sessions'],
			'value' => \round((float) $row['value'], 4),
		], $rows);
	}

	/**
	 * Adds to rows of pages the sessions that enter and leave on each page.
	 * @param array<int, array<string, float|int|string>> $rows rows whose `label` is a page path
	 * @param TAnalyticsFilter $filter the days and the dimension values
	 * @return array<int, array<string, float|int|string>> the rows with `entrances`, `exits` and `bounce_rate`, the share of the entering sessions that bounce
	 */
	protected function withEntrances(array $rows, TAnalyticsFilter $filter): array
	{
		if ($rows === []) {
			return [];
		}
		$found = [];
		foreach (['entry_path' => 'entrances', 'exit_path' => 'exits'] as $column => $metric) {
			$params = [];
			$where = $this->where($filter, 's', $params);
			$names = [];
			foreach ($rows as $index => $row) {
				$names[] = ':' . $metric . $index;
				$params[':' . $metric . $index] = $row['label'];
			}
			$found[$metric] = [];
			$grouped = $this->rows(
				'SELECT s.' . $column . ' AS label, COUNT(*) AS sessions, ' . $this->bounceSum() . ' AS bounces FROM '
				. $this->store->table(TAnalyticsSchema::SESSION) . ' s WHERE ' . $where . ' AND s.' . $column . ' IN (' . \implode(', ', $names) . ')'
				. ' GROUP BY s.' . $column,
				$params
			);
			foreach ($grouped as $row) {
				$found[$metric][(string) $row['label']] = [(int) $row['sessions'], (int) $row['bounces']];
			}
		}
		foreach ($rows as $index => $row) {
			[$entrances, $bounces] = $found['entrances'][$row['label']] ?? [0, 0];
			$rows[$index]['entrances'] = $entrances;
			$rows[$index]['exits'] = $found['exits'][$row['label']][0] ?? 0;
			$rows[$index]['bounce_rate'] = $this->ratio($bounces, $entrances);
		}
		return $rows;
	}

	/**
	 * @param string $step a funnel step
	 * @param TAnalyticsFilter $filter the days and the dimension values
	 * @return array<int, int[]> session id => the times the session matches the step, ascending
	 */
	protected function stepTimes(string $step, TAnalyticsFilter $filter): array
	{
		$params = [];
		[$table, $alias, $condition] = $this->stepCondition($step, $params);
		$rows = $this->rows(
			'SELECT ' . $alias . '.session_id AS session_id, ' . $alias . '.at AS at FROM ' . $table . ' ' . $alias . $this->joinFor($filter, $alias)
			. ' WHERE ' . $this->where($filter, $alias, $params, false) . ' AND ' . $condition
			. ' ORDER BY ' . $alias . '.at ASC, ' . $alias . '.id ASC LIMIT ' . self::MAX_ROWS,
			$params
		);
		$times = [];
		foreach ($rows as $row) {
			$times[(int) $row['session_id']][] = (int) $row['at'];
		}
		return $times;
	}

	/**
	 * @param string $step a page path in which `*` stands for any text, or `event:` and an event name
	 * @param array<string, mixed> $params the bound values, added to
	 * @return array{string, string, string} the table, its alias and the condition that matches the step
	 */
	protected function stepCondition(string $step, array &$params): array
	{
		$name = ':step' . \count($params);
		if (\str_starts_with($step, 'event:')) {
			$params[$name] = \substr($step, 6);
			return [$this->store->table(TAnalyticsSchema::EVENT), 'e', 'e.name = ' . $name];
		}
		$kinds = $this->kinds([TAnalyticsHitKind::PageView, TAnalyticsHitKind::Virtual]);
		if (!\str_contains($step, '*')) {
			$params[$name] = $step;
			return [$this->store->table(TAnalyticsSchema::HIT), 'h', 'h.path = ' . $name . ' AND ' . $kinds];
		}
		$params[$name] = \str_replace('*', '%', \str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $step));
		return [$this->store->table(TAnalyticsSchema::HIT), 'h', 'h.path LIKE ' . $name . " ESCAPE '!' AND " . $kinds];
	}

	/**
	 * @param TAnalyticsFilter $filter the days and the dimension values
	 * @param int[] $kinds the hit kinds counted
	 * @return int the hits of those kinds
	 */
	protected function countHits(TAnalyticsFilter $filter, array $kinds): int
	{
		$params = [];
		return (int) $this->scalar(
			'SELECT COUNT(*) FROM ' . $this->store->table(TAnalyticsSchema::HIT) . ' h' . $this->joinFor($filter, 'h')
			. ' WHERE ' . $this->where($filter, 'h', $params) . ' AND ' . $this->kinds($kinds),
			$params
		);
	}

	/**
	 * Builds the condition of a filter for a query on one table.
	 * @param TAnalyticsFilter $filter the days and the dimension values
	 * @param string $alias the alias of the queried table: `s` session, `h` hit, `e` event
	 * @param array<string, mixed> $params the bound values, added to
	 * @param bool $ofRow whether `path` holds a hit or an event to that page, and `event` an event to that name; else both are asked of the session of the row, as they are of a session
	 * @throws TInvalidDataValueException when the filter names an unknown dimension
	 * @return string the condition; a hit or event query that has session dimensions needs {@see joinFor()}
	 */
	protected function where(TAnalyticsFilter $filter, string $alias, array &$params, bool $ofRow = true): string
	{
		$base = \count($params);
		$params[':from' . $base] = $filter->getFrom();
		$params[':to' . $base] = $filter->getTo();
		$conditions = [$alias . '.day >= :from' . $base, $alias . '.day <= :to' . $base];
		$session = $alias === 's' ? 's.id' : $alias . '.session_id';
		foreach ($filter->getDimensions() as $dimension => $value) {
			$name = ':f' . \count($params);
			if (isset(self::SESSION_DIMENSIONS[$dimension])) {
				$column = self::SESSION_DIMENSIONS[$dimension];
				if (\in_array($column, self::INTEGER_COLUMNS, true)) {
					// A number column equals no text; bound as text it is an error on PostgreSQL.
					if (\preg_match('/^\d{1,9}$/D', $value) !== 1) {
						$conditions[] = '1 = 0';
						continue;
					}
					$value = (int) $value;
				}
				$params[$name] = $value;
				$conditions[] = 's.' . $column . ' = ' . $name;
				continue;
			}
			$params[$name] = $value;
			if ($dimension === 'path') {
				$conditions[] = $alias === 's' || !$ofRow
					? 'EXISTS (SELECT 1 FROM ' . $this->store->table(TAnalyticsSchema::HIT) . ' fh WHERE fh.session_id = ' . $session . ' AND fh.path = ' . $name . ')'
					: $alias . '.path = ' . $name;
			} elseif ($dimension === 'event') {
				$conditions[] = $alias === 'e' && $ofRow
					? 'e.name = ' . $name
					: 'EXISTS (SELECT 1 FROM ' . $this->store->table(TAnalyticsSchema::EVENT) . ' fe WHERE fe.session_id = ' . $session . ' AND fe.name = ' . $name . ')';
			} else {
				throw new TInvalidDataValueException('analytics_dimension_unknown', $dimension);
			}
		}
		return \implode(' AND ', $conditions);
	}

	/**
	 * @param TAnalyticsFilter $filter the days and the dimension values
	 * @param string $alias the alias of the queried table: `h` hit or `e` event
	 * @return string the join to the session table when the filter has a session dimension; else empty
	 */
	protected function joinFor(TAnalyticsFilter $filter, string $alias): string
	{
		foreach ($filter->getDimensions() as $dimension => $value) {
			if (isset(self::SESSION_DIMENSIONS[$dimension])) {
				return ' JOIN ' . $this->store->table(TAnalyticsSchema::SESSION) . ' s ON s.id = ' . $alias . '.session_id';
			}
		}
		return '';
	}

	/**
	 * @return string the expression that counts the sessions that bounce
	 */
	protected function bounceSum(): string
	{
		return 'SUM(CASE WHEN s.pageviews <= 1 AND s.events = 0 AND s.engaged_ms < ' . self::ENGAGED_MS . ' THEN 1 ELSE 0 END)';
	}

	/**
	 * @param int[] $kinds hit kinds
	 * @param string $alias the alias of the hit table; empty for none
	 * @return string the condition that a hit is of one of the kinds
	 */
	protected function kinds(array $kinds, string $alias = 'h'): string
	{
		return ($alias === '' ? '' : $alias . '.') . 'kind IN (' . \implode(', ', \array_map('intval', $kinds)) . ')';
	}

	/**
	 * @param string $columns column names separated by commas
	 * @param string $alias a table alias
	 * @return string the columns, each with the alias
	 */
	protected function prefixed(string $columns, string $alias): string
	{
		return $alias . '.' . \str_replace(', ', ', ' . $alias . '.', $columns);
	}

	/**
	 * @param int $part a count
	 * @param int $whole the count it is a share of
	 * @return float the share, to four places; zero of nothing
	 */
	protected function ratio(int $part, int $whole): float
	{
		return $whole > 0 ? \round($part / $whole, 4) : 0.0;
	}

	/**
	 * @param int[] $sorted values in ascending order
	 * @param float $fraction the percentile, 0 to 1
	 * @return ?int the value at the percentile by the nearest-rank method; null without values
	 */
	protected function percentile(array $sorted, float $fraction): ?int
	{
		$count = \count($sorted);
		if ($count === 0) {
			return null;
		}
		return $sorted[\max(0, (int) \ceil($fraction * $count) - 1)];
	}

	/**
	 * Orders rows by the column their label is, so rows with equal counts come in the same order
	 * on every driver: numbers by value, text by its bytes. PostgreSQL orders text by the locale
	 * of the database unless a collation is named. The MySQL tables are in a binary collation.
	 * @param string $table the table of the column, without a prefix
	 * @param string $column the column, with its table alias when the query has one
	 * @return string the `ORDER BY` term
	 */
	protected function byLabel(string $table, string $column): string
	{
		$dot = \strrpos($column, '.');
		$name = $dot === false ? $column : \substr($column, $dot + 1);
		$isText = \str_contains(TAnalyticsSchema::getColumns($table, 'pgsql')[$name], 'CHAR');
		$collation = $isText && $this->store->getConnection()->getDriverName() === 'pgsql' ? ' COLLATE "C"' : '';
		return $column . $collation . ' ASC';
	}

	/**
	 * @param string $sql a query
	 * @param array<string, mixed> $params placeholder => value
	 * @return array<int, array<string, mixed>> the rows
	 */
	protected function rows(string $sql, array $params = []): array
	{
		$command = $this->store->getConnection()->createCommand($sql);
		foreach ($params as $name => $value) {
			$command->bindValue($name, $value);
		}
		return $command->queryAll();
	}

	/**
	 * @param string $sql a query
	 * @param array<string, mixed> $params placeholder => value
	 * @return array<string, mixed> the first row; empty without one
	 */
	protected function row(string $sql, array $params = []): array
	{
		return $this->rows($sql, $params)[0] ?? [];
	}

	/**
	 * @param string $sql a query
	 * @param array<string, mixed> $params placeholder => value
	 * @return mixed the first column of the first row; null without one
	 */
	protected function scalar(string $sql, array $params = []): mixed
	{
		$row = $this->row($sql, $params);
		return $row === [] ? null : \reset($row);
	}
}
