<?php

/**
 * TAnalyticsService class file
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/belisoful/prado-analytics
 * @license https://github.com/belisoful/prado-analytics/blob/main/LICENSE
 */

namespace belisoful\Analytics;

use belisoful\Analytics\Collect\TAnalyticsText;
use belisoful\Analytics\Data\TAnalyticsSchema;
use belisoful\Analytics\Report\TAnalyticsFilter;
use belisoful\Analytics\Report\TAnalyticsReport;
use Prado\Exceptions\TConfigurationException;
use Prado\Exceptions\TInvalidDataValueException;
use Prado\Prado;
use Prado\TPropertyValue;
use Prado\TService;
use Prado\Util\Clock\TApplicationClockAwareTrait;
use Prado\Util\Log\TLogger;

/**
 * TAnalyticsService class.
 *
 * TAnalyticsService is the endpoint the scripts of the package talk to. {@see TAnalyticsModule}
 * registers it under its `ServiceID` (`analytics`), so an application declares nothing. The
 * service parameter selects what a request does:
 *
 * | URL | Method | Does | Admits |
 * |---|---|---|---|
 * | `index.php?analytics=collect` | `POST` | adds what the browser reports to a hit | a request that names the key of a hit |
 * | `index.php?analytics=report` | `GET` | returns a report as JSON | a user {@see TAnalyticsModule::canView()} admits |
 * | `index.php?analytics=optout` | `POST` | sets or removes the opt-out cookie | a request with the CSRF token |
 *
 * **Collect.** The body is JSON of at most {@see MAX_BODY} bytes:
 *
 * | Member | Holds |
 * |---|---|
 * | `k` | the key of the hit, which the page was rendered with |
 * | `c` | the client: `sw`, `sh` screen, `vw`, `vh` viewport, `tz` time zone, `t` title |
 * | `p` | progress: `e` engaged milliseconds so far, `s` deepest scroll in percent, `d` deepest scroll in pixels |
 * | `v` | web vitals: `ttfb`, `fcp`, `lcp`, `inp`, `load` in milliseconds, `cls` times 1000 |
 * | `e` | events: a list of `{n, c, l, v, p}` for name, category, label, value, parameters |
 * | `h` | heat: `w` page width, `vw` viewport width, `pts` a list of `[kind, x, y, selector, ex, ey]` |
 * | `n` | a virtual page view: `{p, t}` for path and title; the response is `{"k": "<new key>"}` |
 *
 * The key is random and 128 bits long, so only a browser that was served the page reports to
 * its hit. A hit takes reports for {@see MAX_AGE} seconds, {@see MAX_EVENTS} events and
 * {@see MAX_HEAT} heat-map points. A request with a foreign `Origin` is refused. A body that
 * names no hit gets `204`, as a body that names one does.
 *
 * **Report.** `r` names the report and the other parameters are its arguments:
 *
 * | `r` | Parameters | Report |
 * |---|---|---|
 * | `overview` | `range`, `f[dimension]` | {@see TAnalyticsReport::compare()}, the series and the main breakdowns in one response |
 * | `summary` | `range`, `f[]` | {@see TAnalyticsReport::compare()} |
 * | `series` | `range`, `f[]`, `hourly` | {@see TAnalyticsReport::series()} |
 * | `breakdown` | `d`, `range`, `f[]`, `limit`, `offset` | {@see TAnalyticsReport::breakdown()} |
 * | `realtime` | `minutes` | {@see TAnalyticsReport::realtime()} |
 * | `page` | `path`, `range`, `f[]` | {@see TAnalyticsReport::page()} |
 * | `funnel` | `name` or `steps[]`, `range`, `f[]` | {@see TAnalyticsReport::funnel()} |
 * | `goals` | `range`, `f[]` | {@see TAnalyticsReport::goals()} of the module's `Goals` |
 * | `retention` | `range`, `f[]` | {@see TAnalyticsReport::retention()} |
 * | `vitals` | `range`, `f[]` | {@see TAnalyticsReport::vitals()} |
 * | `heat` | `path`, `kind`, `device`, `range` | {@see TAnalyticsReport::heat()} |
 * | `meta` | | the dimensions, goals and funnels |
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @since 0.1.0
 */
class TAnalyticsService extends TService
{
	use TApplicationClockAwareTrait;

	/** The longest body of a collect request, in bytes. */
	public const MAX_BODY = 65536;

	/** The seconds after a hit during which the browser reports to it. */
	public const MAX_AGE = 86400;

	/** The most events the browser reports to one hit. */
	public const MAX_EVENTS = 200;

	/** The most heat-map points the browser reports to one hit. */
	public const MAX_HEAT = 5000;

	/** The most events and heat-map points of one request. */
	public const MAX_BATCH = 500;

	/** The greatest duration a report takes, in milliseconds. */
	public const MAX_MS = 86400000;

	/** @var string the id of the analytics module */
	private string $_moduleID = '';

	/**
	 * @return string the id of the analytics module; empty for the first {@see TAnalyticsModule} of the application
	 */
	public function getModuleID(): string
	{
		return $this->_moduleID;
	}

	/**
	 * @param mixed $value the id of the analytics module
	 */
	public function setModuleID($value): void
	{
		$this->_moduleID = TPropertyValue::ensureString($value);
	}

	/**
	 * @throws TConfigurationException when the application has no analytics module
	 * @return TAnalyticsModule the module the service works for
	 */
	public function getModule(): TAnalyticsModule
	{
		$id = $this->getModuleID();
		$module = TAnalyticsModule::findModule($id);
		if ($module === null) {
			throw new TConfigurationException('analytics_module_required', $id);
		}
		return $module;
	}

	/**
	 * Runs the request the service parameter selects. An unknown parameter gets `404`.
	 */
	public function run()
	{
		$response = $this->getResponse();
		$response->appendHeader('Cache-Control: no-store');
		$response->appendHeader('X-Robots-Tag: noindex');
		try {
			match ((string) $this->getRequest()->getServiceParameter()) {
				'collect' => $this->collect(),
				'report' => $this->report(),
				'optout' => $this->optOut(),
				default => $response->setStatusCode(404),
			};
		} catch (TInvalidDataValueException $e) {
			$this->respond(400, ['error' => $e->getMessage()]);
		} catch (\Throwable $e) {
			Prado::log('The analytics request failed: ' . $e->getMessage(), TLogger::ERROR, static::class);
			$response->setStatusCode(500);
		}
	}

	/**
	 * Adds what the browser reports to a hit.
	 */
	protected function collect(): void
	{
		$request = $this->getRequest();
		$response = $this->getResponse();
		if (!$this->requirePost()) {
			return;
		}
		if (!$this->isSameOrigin()) {
			$response->setStatusCode(403);
			return;
		}
		if ((int) $request->getHeader('Content-Length', '0') > self::MAX_BODY) {
			$response->setStatusCode(413);
			return;
		}
		$body = $this->readBody();
		if (\strlen($body) > self::MAX_BODY) {
			$response->setStatusCode(413);
			return;
		}
		$data = $body === '' ? null : \json_decode($body, true, 8);
		$key = \is_array($data) ? ($data['k'] ?? null) : null;
		if (!\is_array($data) || !\is_string($key) || \preg_match(TAnalyticsModule::KEY_PATTERN, $key) !== 1) {
			$response->setStatusCode(400);
			return;
		}
		$response->setStatusCode(204);
		$module = $this->getModule();
		if (!$module->getEnabled() || $module->getIsOptedOut()) {
			return;
		}
		$store = $module->getStore();
		$created = $store->transaction(function () use ($module, $data, $key): ?string {
			$hit = $module->getStore()->findHit($key);
			if ($hit === null || (int) $hit['at'] < $this->getClock()->time() - self::MAX_AGE) {
				return null;
			}
			return $this->applyReport($module, $hit, $data);
		});
		if ($created !== null) {
			$this->respond(200, ['k' => $created]);
		}
	}

	/**
	 * Applies one report of the browser to its hit.
	 * @param TAnalyticsModule $module the module
	 * @param array<string, mixed> $hit the hit row
	 * @param array<mixed> $data the decoded body
	 * @return ?string the key of the virtual page view the report created; null without one
	 */
	protected function applyReport(TAnalyticsModule $module, array $hit, array $data): ?string
	{
		$store = $module->getStore();
		$now = $this->getClock()->time();
		$hitId = (int) $hit['id'];
		$sessionId = (int) $hit['session_id'];
		$hitSet = [];
		$hitAdd = [];
		$hitMax = [];
		$sessionSet = ['last_at' => $now];
		$sessionAdd = [];

		$client = $data['c'] ?? null;
		if (\is_array($client)) {
			foreach (['screen' => ['sw', 'sh'], 'viewport' => ['vw', 'vh']] as $column => [$w, $h]) {
				$width = TAnalyticsText::integer($client[$w] ?? null, 0, 20000);
				$height = TAnalyticsText::integer($client[$h] ?? null, 0, 20000);
				if ($width !== null && $height !== null && $width > 0 && $height > 0) {
					$sessionSet[$column] = $width . 'x' . $height;
				}
			}
			$zone = TAnalyticsText::clean($client['tz'] ?? null, 64);
			if (\preg_match('/^[A-Za-z][A-Za-z0-9_+\-\/]{0,63}$/', $zone) === 1) {
				$sessionSet['timezone'] = $zone;
			}
			$title = TAnalyticsText::clean($client['t'] ?? null);
			if ($title !== '') {
				$hitSet['title'] = $title;
			}
		}

		$progress = $data['p'] ?? null;
		if (\is_array($progress)) {
			$engaged = TAnalyticsText::integer($progress['e'] ?? null, 0, self::MAX_MS);
			if ($engaged !== null && $engaged > (int) $hit['engaged_ms']) {
				$hitSet['engaged_ms'] = $engaged;
				$sessionAdd['engaged_ms'] = $engaged - (int) $hit['engaged_ms'];
			}
			$scroll = TAnalyticsText::integer($progress['s'] ?? null, 0, 100);
			if ($scroll !== null) {
				$hitMax['scroll'] = $scroll;
			}
			$depth = TAnalyticsText::integer($progress['d'] ?? null, 0, 2000000);
			if ($depth !== null && $depth > (int) $hit['scroll_px'] && $this->collectsHeat($module, 'scroll')) {
				$hitSet['scroll_device'] = $this->moveScrollCell($module, $hit, $depth, $data);
				$hitSet['scroll_px'] = $depth;
			}
		}

		$vitals = $data['v'] ?? null;
		if (\is_array($vitals)) {
			foreach (['ttfb' => 600000, 'fcp' => 600000, 'lcp' => 600000, 'inp' => 600000, 'load' => 600000, 'cls' => 100000] as $vital => $max) {
				$value = TAnalyticsText::integer($vitals[$vital] ?? null, 0, $max);
				if ($value !== null) {
					$hitSet[$vital === 'load' ? 'load_ms' : $vital] = $value;
				}
			}
		}

		$events = $data['e'] ?? null;
		$room = self::MAX_EVENTS - (int) $hit['client_events'];
		if (\is_array($events) && $room > 0) {
			$count = 0;
			foreach (\array_slice($events, 0, \min($room, self::MAX_BATCH)) as $event) {
				$row = \is_array($event) ? $this->readEvent($event) : null;
				if ($row !== null) {
					$module->insertEvent($sessionId, $hitId, (string) $hit['visitor'], (string) $hit['path'], $row);
					$count++;
				}
			}
			if ($count > 0) {
				$hitAdd['client_events'] = $count;
			}
		}

		$heat = $data['h'] ?? null;
		$room = self::MAX_HEAT - (int) $hit['heat_points'];
		if (\is_array($heat) && $room > 0 && $module->getHeatMaps()) {
			$count = $this->addHeatPoints($module, $hit, $heat, \min($room, self::MAX_BATCH));
			if ($count > 0) {
				$hitAdd['heat_points'] = $count;
			}
		}

		$store->update(TAnalyticsSchema::HIT, $hitId, $hitSet, $hitAdd, $hitMax);
		$store->update(TAnalyticsSchema::SESSION, $sessionId, $sessionSet, $sessionAdd);

		$view = $data['n'] ?? null;
		if (\is_array($view)) {
			return $this->addVirtualView($module, $hit, $view);
		}
		return null;
	}

	/**
	 * @param array<mixed> $event an event as the browser reports it
	 * @return ?array<string, mixed> the event as {@see TAnalyticsModule::insertEvent()} takes it; null when its name is not valid
	 */
	protected function readEvent(array $event): ?array
	{
		// The pattern holds the name to 64 characters; a longer one is refused, as trackEvent() refuses it.
		$name = TAnalyticsText::clean($event['n'] ?? null);
		if (\preg_match(TAnalyticsModule::EVENT_PATTERN, $name) !== 1) {
			return null;
		}
		$value = $event['v'] ?? null;
		$params = [];
		if (\is_array($event['p'] ?? null)) {
			foreach (\array_slice($event['p'], 0, 16, true) as $param => $text) {
				$param = TAnalyticsText::clean($param, 64);
				$text = \is_bool($text) ? $text : TAnalyticsText::clean($text);
				if ($param !== '' && $text !== '') {
					$params[$param] = $text;
				}
			}
		}
		return [
			'name' => $name,
			'category' => TAnalyticsText::clean($event['c'] ?? null, 64),
			'label' => TAnalyticsText::clean($event['l'] ?? null),
			'value' => (\is_int($value) || \is_float($value)) && \is_finite((float) $value) ? (float) $value : null,
			'params' => $params,
		];
	}

	/**
	 * Adds the heat-map points of a report.
	 * @param TAnalyticsModule $module the module
	 * @param array<string, mixed> $hit the hit row
	 * @param array<mixed> $heat `w` the page width, `vw` the viewport width, `pts` the points
	 * @param int $limit the most points taken
	 * @return int the number of points added
	 */
	protected function addHeatPoints(TAnalyticsModule $module, array $hit, array $heat, int $limit): int
	{
		$width = TAnalyticsText::integer($heat['w'] ?? null, 1, 100000);
		$points = $heat['pts'] ?? null;
		if ($width === null || !\is_array($points)) {
			return 0;
		}
		$device = $this->deviceClass($heat['vw'] ?? null);
		$day = $module->dayOf((int) $hit['at']);
		$kinds = ['click' => TAnalyticsHeatKind::Click, 'move' => TAnalyticsHeatKind::Move];
		$allowed = [];
		foreach ($kinds as $name => $kind) {
			if ($this->collectsHeat($module, $name)) {
				$allowed[$kind] = true;
			}
		}
		$cells = [];
		$count = 0;
		foreach (\array_slice($points, 0, $limit) as $point) {
			$kind = \is_array($point) ? ($point[0] ?? null) : null;
			if (!\is_int($kind) || !isset($allowed[$kind])) {
				continue;
			}
			$selector = $kind === TAnalyticsHeatKind::Click ? TAnalyticsText::clean($point[3] ?? null) : '';
			if ($selector !== '') {
				$gx = TAnalyticsText::integer($point[4] ?? null, 0, 99);
				$gy = TAnalyticsText::integer($point[5] ?? null, 0, 99);
			} else {
				$x = TAnalyticsText::integer($point[1] ?? null, 0, $width);
				$y = TAnalyticsText::integer($point[2] ?? null, 0, 2000000);
				$gx = $x === null ? null : \min(99, \intdiv($x * 100, $width));
				$gy = $y === null ? null : \intdiv($y, 20);
			}
			if ($gx === null || $gy === null) {
				continue;
			}
			$cell = $kind . "\n" . $selector . "\n" . $gx . "\n" . $gy;
			$cells[$cell] = ($cells[$cell] ?? 0) + 1;
			$count++;
		}
		foreach ($cells as $cell => $n) {
			[$kind, $selector, $gx, $gy] = \explode("\n", $cell);
			$module->getStore()->addHeat((string) $hit['path'], $day, (int) $kind, $device, $selector, (int) $gx, (int) $gy, $n);
		}
		return $count;
	}

	/**
	 * Moves the scroll cell of a hit to the band of a greater depth.
	 *
	 * A hit counts in one cell: that of the deepest band it reached, in the viewport class of
	 * the report that reached it. The class the cell was counted in is kept on the hit
	 * (`scroll_device`), so a viewport that changes class between two reports, as a tablet
	 * does when it is turned, takes its cell along.
	 * @param TAnalyticsModule $module the module
	 * @param array<string, mixed> $hit the row of the hit
	 * @param int $depth the new depth in pixels, greater than the depth of the hit
	 * @param array<mixed> $data the report
	 * @return int the viewport class the cell is now counted in
	 */
	protected function moveScrollCell(TAnalyticsModule $module, array $hit, int $depth, array $data): int
	{
		$store = $module->getStore();
		$day = $module->dayOf((int) $hit['at']);
		$heat = $data['h'] ?? null;
		$client = $data['c'] ?? null;
		$width = \is_array($heat) ? ($heat['vw'] ?? null) : (\is_array($client) ? ($client['vw'] ?? null) : null);
		$counted = ($hit['scroll_device'] ?? null) === null ? null : (int) $hit['scroll_device'];
		// A report that names no width leaves the cell in the class it is in.
		$device = $counted !== null && TAnalyticsText::integer($width, 1, 100000) === null ? $counted : $this->deviceClass($width);
		$before = (int) $hit['scroll_px'];
		$path = (string) $hit['path'];
		if ($counted !== null) {
			$store->addHeat($path, $day, TAnalyticsHeatKind::Scroll, $counted, '', 0, \intdiv($before, 100), -1);
		}
		$store->addHeat($path, $day, TAnalyticsHeatKind::Scroll, $device, '', 0, \intdiv($depth, 100), 1);
		return $device;
	}

	/**
	 * @param mixed $viewportWidth the width of the viewport as the browser reports it
	 * @return int the width class: 0 for 1024 pixels and up or unknown, 1 for 640 and up, 2 below
	 */
	protected function deviceClass(mixed $viewportWidth): int
	{
		$width = TAnalyticsText::integer($viewportWidth, 1, 100000);
		return $width === null || $width >= 1024 ? 0 : ($width >= 640 ? 1 : 2);
	}

	/**
	 * @param TAnalyticsModule $module the module
	 * @param string $kind `click`, `scroll` or `move`
	 * @return bool whether the module collects heat-map cells of the kind
	 */
	protected function collectsHeat(TAnalyticsModule $module, string $kind): bool
	{
		return $module->getHeatMaps() && \in_array($kind, $module->getHeatMapKinds(), true);
	}

	/**
	 * Adds a page view the browser reports, as a single-page application does on navigation.
	 * @param TAnalyticsModule $module the module
	 * @param array<string, mixed> $hit the hit row the report came to
	 * @param array<mixed> $view `p` the path and `t` the title
	 * @return ?string the key of the new hit; null when the path is not valid
	 */
	protected function addVirtualView(TAnalyticsModule $module, array $hit, array $view): ?string
	{
		$path = TAnalyticsText::clean($view['p'] ?? null);
		if ($path === '' || $path[0] !== '/') {
			return null;
		}
		$store = $module->getStore();
		$now = $this->getClock()->time();
		$key = $module->createKey();
		$store->insert(TAnalyticsSchema::HIT, [
			'hit_key' => $key,
			'session_id' => (int) $hit['session_id'],
			'visitor' => (string) $hit['visitor'],
			'at' => $now,
			'day' => $module->dayOf($now),
			'hour' => $module->hourOf($now),
			'kind' => TAnalyticsHitKind::Virtual,
			'path' => $path,
			'page' => '',
			'title' => TAnalyticsText::clean($view['t'] ?? null),
			'prev_path' => (string) $hit['path'],
			'method' => 'GET',
			'status' => 200,
			'target' => '',
			'parameter' => '',
		]);
		$store->update(TAnalyticsSchema::SESSION, (int) $hit['session_id'], ['last_at' => $now, 'exit_path' => $path], ['hits' => 1, 'pageviews' => 1]);
		return $key;
	}

	/**
	 * Returns a report as JSON to a user who views the reports.
	 * @throws TInvalidDataValueException when a parameter is not valid
	 */
	protected function report(): void
	{
		$request = $this->getRequest();
		$module = $this->getModule();
		if (!$module->canView()) {
			$this->getResponse()->setStatusCode(403);
			return;
		}
		$query = $request->getQueryParameters();
		$dimensions = \is_array($query['f'] ?? null) ? $query['f'] : [];
		$name = TAnalyticsText::clean($query['r'] ?? 'overview', 32);
		$report = $module->getReport();
		$filter = $module->createFilter(TAnalyticsText::clean($query['range'] ?? '', 32), $dimensions);
		$limit = TAnalyticsText::integer($query['limit'] ?? null, 1, TAnalyticsReport::MAX_LIMIT) ?? 25;
		$path = TAnalyticsText::clean($query['path'] ?? '');
		$result = match ($name) {
			'overview' => $this->overview($module, $filter),
			'summary' => $report->compare($filter),
			'series' => $report->series($filter, TPropertyValue::ensureBoolean($query['hourly'] ?? false)),
			'breakdown' => $report->breakdown(TAnalyticsText::clean($query['d'] ?? '', 32), $filter, $limit, TAnalyticsText::integer($query['offset'] ?? null, 0, PHP_INT_MAX) ?? 0),
			'realtime' => $report->realtime($this->getClock()->time(), TAnalyticsText::integer($query['minutes'] ?? null, 1, 60) ?? 30),
			'page' => $report->page($path, $filter),
			'funnel' => $report->funnel($this->funnelSteps($module, $query), $filter),
			'goals' => $report->goals($module->getGoals(), $filter),
			'retention' => $report->retention($filter),
			'vitals' => $report->vitals($filter),
			'heat' => $report->heat(
				$path,
				$filter,
				TAnalyticsText::integer($query['kind'] ?? null, TAnalyticsHeatKind::Click, TAnalyticsHeatKind::Scroll) ?? TAnalyticsHeatKind::Click,
				TAnalyticsText::integer($query['device'] ?? null, 0, 2)
			),
			'meta' => [
				'dimensions' => TAnalyticsReport::getDimensions(),
				'goals' => $module->getGoals(),
				'funnels' => $module->getFunnels(),
				'heatMaps' => $module->getHeatMaps(),
				'heatMapKinds' => $module->getHeatMapKinds(),
			],
			default => throw new TInvalidDataValueException('analytics_report_unknown', $name),
		};
		$this->respond(200, [
			'report' => $name,
			'from' => TAnalyticsFilter::dateOf($filter->getFrom()),
			'to' => TAnalyticsFilter::dateOf($filter->getTo()),
			'filters' => $filter->getDimensions(),
			'data' => $result,
		]);
	}

	/**
	 * @param TAnalyticsModule $module the module
	 * @param TAnalyticsFilter $filter the days and the dimension values
	 * @return array<string, mixed> the totals with their comparison, the series, the main breakdowns, the goals and the realtime count
	 */
	protected function overview(TAnalyticsModule $module, TAnalyticsFilter $filter): array
	{
		$report = $module->getReport();
		$result = $report->compare($filter);
		$result['hourly'] = $filter->getLength() <= 2;
		$result['series'] = $report->series($filter, $result['hourly']);
		$result['previousSeries'] = $report->series($filter->getPrevious(), $result['hourly']);
		foreach (['path', 'entry', 'channel', 'source', 'referrer', 'campaign', 'device', 'browser', 'os', 'country', 'language', 'screen', 'event'] as $dimension) {
			$result['breakdowns'][$dimension] = $report->breakdown($dimension, $filter, 10);
		}
		$result['goals'] = $report->goals($module->getGoals(), $filter);
		$result['vitals'] = $report->vitals($filter);
		$result['realtime'] = $report->realtime($this->getClock()->time());
		return $result;
	}

	/**
	 * @param TAnalyticsModule $module the module
	 * @param array<mixed> $query the query parameters
	 * @throws TInvalidDataValueException when `name` is no funnel of the module
	 * @return string[] the steps of the funnel `name` names, else those of `steps`
	 */
	protected function funnelSteps(TAnalyticsModule $module, array $query): array
	{
		$name = TAnalyticsText::clean($query['name'] ?? '', 64);
		if ($name !== '') {
			$funnels = $module->getFunnels();
			if (!isset($funnels[$name])) {
				throw new TInvalidDataValueException('analytics_funnel_unknown', $name);
			}
			return $funnels[$name];
		}
		$steps = \is_array($query['steps'] ?? null) ? $query['steps'] : [];
		return \array_map(fn ($step): string => TAnalyticsText::clean($step), $steps);
	}

	/**
	 * Sets or removes the opt-out cookie of the browser.
	 *
	 * The body is JSON: `out` says whether the browser is no longer recorded and `token` is the
	 * CSRF token of the page.
	 */
	protected function optOut(): void
	{
		if (!$this->requirePost()) {
			return;
		}
		$data = \json_decode(\substr($this->readBody(), 0, 4096), true, 4);
		if (!\is_array($data) || !\is_string($data['token'] ?? null) || !$this->getRequest()->validateCsrfToken($data['token'])) {
			$this->getResponse()->setStatusCode(403);
			return;
		}
		$out = ($data['out'] ?? false) === true;
		$this->getModule()->setOptedOut($out);
		$this->respond(200, ['out' => $out]);
	}

	/**
	 * @return bool whether the request is a `POST`; else `405` is set
	 */
	protected function requirePost(): bool
	{
		if (\strtoupper((string) $this->getRequest()->getRequestType()) === 'POST') {
			return true;
		}
		$response = $this->getResponse();
		$response->setStatusCode(405);
		$response->appendHeader('Allow: POST');
		return false;
	}

	/**
	 * @return bool whether the request names no `Origin` or the origin of the host it came to: the same host name and the same port
	 */
	protected function isSameOrigin(): bool
	{
		$request = $this->getRequest();
		$origin = (string) $request->getHeader('Origin');
		if ($origin === '') {
			return true;
		}
		$host = \parse_url($origin, PHP_URL_HOST);
		$port = \parse_url($origin, PHP_URL_PORT);
		$own = \strtolower((string) ($request->getHeader('Host') ?? $request->getServerName()));
		return \is_string($host) && \strtolower($host . ($port ? ':' . $port : '')) === $own;
	}

	/**
	 * @return string the body of the request; a subclass supplies its own
	 */
	protected function readBody(): string
	{
		return (string) $this->getRequest()->getRawBody();
	}

	/**
	 * Writes a JSON response.
	 * @param int $status the HTTP status
	 * @param array<string, mixed> $data the data
	 */
	protected function respond(int $status, array $data): void
	{
		$response = $this->getResponse();
		$response->setStatusCode($status);
		$response->setContentType('application/json');
		$response->write((string) \json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR));
	}
}
