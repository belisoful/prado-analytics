<?php

namespace belisoful\Analytics\Test\Unit;

use belisoful\Analytics\Report\TAnalyticsFilter;
use belisoful\Analytics\Report\TAnalyticsReport;
use belisoful\Analytics\TAnalyticsHeatKind;

/**
 * The report service: whom it answers, the report each `r` names, its arguments and the
 * envelope of the answer.
 *
 * The data of an answer is compared with what TAnalyticsReport returns for the arguments the
 * request names, on tables in which each argument changes the result.
 */
class TAnalyticsServiceReportTest extends ServiceTestCase
{
	private const HOME = '/index.php?page=Home';

	private const PRICING = '/index.php?page=Pricing';

	private const THANKS = '/index.php?page=Thanks';

	private const FUNNEL = [self::HOME, self::PRICING, 'event:purchase'];

	private const GOALS = ['Purchase' => 'event:purchase', 'Saw pricing' => self::PRICING];

	private ProbeAnalyticsModule $module;

	/**
	 * Creates the module and records the traffic the reports are read from: a desktop visitor
	 * three days ago and yesterday, and a phone visitor two minutes ago.
	 * @param array<string, mixed> $properties the properties of the module beside the ones the tests share
	 */
	private function seed(array $properties = ['ViewUsers' => '*']): void
	{
		$this->module = $module = $this->createModule($properties + [
			'HeatMaps' => true,
			'Goals' => self::GOALS,
			'Funnels' => ['Checkout' => self::FUNNEL, 'Short' => [self::HOME]],
		]);
		$desktop = \str_repeat('a', 32);
		$phone = \str_repeat('b', 32);

		$this->visit($desktop, self::NOW - 3 * 86400);
		$hit = $this->pageView($module, 'Home');
		$this->collect([
			'k' => $hit['hit_key'],
			'c' => ['sw' => 1920, 'sh' => 1080, 'vw' => 1280, 'vh' => 720, 'tz' => 'Europe/Berlin', 't' => 'Home'],
			'p' => ['e' => 15000, 's' => 80, 'd' => 1650],
			'v' => ['ttfb' => 100, 'fcp' => 900, 'lcp' => 2000, 'inp' => 120, 'cls' => 30, 'load' => 2500],
			'e' => [['n' => 'sign_up', 'l' => 'footer']],
			'h' => ['w' => 1000, 'vw' => 1280, 'pts' => [[1, 0, 0, '#buy', 10, 20], [1, 0, 0, '#buy', 10, 20], [1, 500, 400]]],
		]);

		$this->visit($desktop, self::NOW - 86400);
		$this->pageView($module, 'Home');
		$this->clock->setTime(self::NOW - 86400 + 60);
		$hit = $this->pageView($module, 'Pricing');
		$this->collect(['k' => $hit['hit_key'], 'p' => ['e' => 4000, 's' => 30], 'v' => ['lcp' => 4500]]);
		$this->clock->setTime(self::NOW - 86400 + 120);
		$hit = $this->pageView($module, 'Thanks');
		$this->collect(['k' => $hit['hit_key'], 'e' => [['n' => 'purchase', 'v' => 49.5]]]);

		$this->request->agent = self::PHONE;
		$this->visit($phone, self::NOW - 120);
		$hit = $this->pageView($module, 'Home');
		$this->collect([
			'k' => $hit['hit_key'],
			'c' => ['sw' => 390, 'sh' => 844, 'vw' => 390, 'vh' => 664],
			'p' => ['e' => 2000, 's' => 100, 'd' => 700],
			'h' => ['w' => 390, 'vw' => 390, 'pts' => [[1, 0, 0, '#buy', 50, 50]]],
		]);

		$this->request->getCookies()->clear();
		$this->clock->setTime(self::NOW);
	}

	/**
	 * Makes the next requests those of a visitor at a time.
	 * @param string $visitor the visitor id of the cookie
	 * @param int $time the time
	 */
	private function visit(string $visitor, int $time): void
	{
		$this->request->getCookies()->clear();
		$this->request->addCookie('_pa', $visitor);
		$this->clock->setTime($time);
	}

	/**
	 * @param string $range a range
	 * @param array<string, mixed> $dimensions the dimension values
	 * @return TAnalyticsFilter the filter of a range that ends today
	 */
	private function filter(string $range = '', array $dimensions = []): TAnalyticsFilter
	{
		return TAnalyticsFilter::fromRange($range, self::TODAY, $dimensions);
	}

	/**
	 * @param mixed $value what a report returns
	 * @return mixed the value as the client reads it from JSON
	 */
	private function asJson(mixed $value): mixed
	{
		return \json_decode((string) \json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE), true);
	}

	/**
	 * Asks for a report and expects an answer.
	 * @param array<string, mixed> $query the query variables
	 * @return mixed the `data` of the answer
	 */
	private function data(array $query): mixed
	{
		$response = $this->report($query);
		$this->assertSame(200, $response->status, $response->body);
		$this->assertSame('application/json', $response->type);
		$this->assertSame([], $this->logged());
		$json = $response->json();
		$this->assertSame(['report', 'from', 'to', 'filters', 'data'], \array_keys($json));
		return $json['data'];
	}

	/**
	 * Asks for a report and expects it to be refused as invalid.
	 * @param array<string, mixed> $query the query variables
	 * @return string the error of the answer
	 */
	private function error(array $query): string
	{
		$response = $this->report($query);
		$this->assertSame(400, $response->status, $response->body);
		$this->assertSame('application/json', $response->type);
		$this->assertSame(['error'], \array_keys($response->json()));
		$this->assertSame([], $this->logged());
		return $response->json()['error'];
	}

	/**
	 * @return array<string, array{array<string, mixed>}>
	 */
	public static function reports(): array
	{
		return [
			'none' => [[]],
			'overview' => [['r' => 'overview']],
			'summary' => [['r' => 'summary']],
			'series' => [['r' => 'series']],
			'breakdown' => [['r' => 'breakdown', 'd' => 'path']],
			'realtime' => [['r' => 'realtime']],
			'page' => [['r' => 'page', 'path' => self::HOME]],
			'funnel' => [['r' => 'funnel', 'name' => 'Checkout']],
			'goals' => [['r' => 'goals']],
			'retention' => [['r' => 'retention']],
			'vitals' => [['r' => 'vitals']],
			'heat' => [['r' => 'heat', 'path' => self::HOME]],
			'meta' => [['r' => 'meta']],
			'an unknown report' => [['r' => 'bogus']],
			'an invalid range' => [['r' => 'summary', 'range' => 'bogus']],
		];
	}

	/**
	 * @dataProvider reports
	 * @param array<string, mixed> $query
	 */
	public function testAGuestIsRefusedEveryReport(array $query): void
	{
		$this->seed([]);
		$response = $this->report($query);
		$this->assertSame(403, $response->status);
		$this->assertSame('', $response->body);
		$this->assertSame('', $response->type);
		$this->assertContains('Cache-Control: no-store', $response->headers);
	}

	/**
	 * @dataProvider reports
	 * @param array<string, mixed> $query
	 */
	public function testAUserOutsideTheViewRolesIsRefusedEveryReport(array $query): void
	{
		$this->seed([]);
		$this->login('carol', ['Editor']);
		$response = $this->report($query);
		$this->assertSame(403, $response->status);
		$this->assertSame('', $response->body);
	}

	public function testAUserInAViewRoleIsAnswered(): void
	{
		$this->seed([]);
		$this->login('alice', ['Administrator']);
		$response = $this->report(['r' => 'meta']);
		$this->assertSame(200, $response->status);
		$this->assertSame('application/json', $response->type);
		$this->assertContains('Cache-Control: no-store', $response->headers);
		$this->assertContains('X-Robots-Tag: noindex', $response->headers);
	}

	public function testAUserOfViewUsersIsAnswered(): void
	{
		$this->seed(['ViewUsers' => 'bob', 'ViewRoles' => '']);
		$this->login('bob');
		$this->assertSame(200, $this->report(['r' => 'meta'])->status);
		$this->login('alice', ['Administrator']);
		$this->assertSame(403, $this->report(['r' => 'meta'])->status);
	}

	public function testEveryoneIsAnsweredWithAStarInViewUsers(): void
	{
		$this->seed(['ViewUsers' => '*']);
		$this->assertSame(200, $this->report(['r' => 'meta'])->status);
	}

	public function testADisabledModuleStillReports(): void
	{
		$this->seed();
		$this->module->setEnabled(false);
		$this->assertSame(3, $this->data(['r' => 'summary'])['current']['sessions']);
	}

	public function testTheAnswerNamesTheReportTheDaysAndTheFilters(): void
	{
		$this->seed();
		$json = $this->report(['r' => 'summary', 'range' => '7d', 'f' => ['device' => 'mobile', 'path' => self::HOME]])->json();
		$this->assertSame('summary', $json['report']);
		$this->assertSame('2026-09-23', $json['from']);
		$this->assertSame('2026-09-29', $json['to']);
		$this->assertSame(['device' => 'mobile', 'path' => self::HOME], $json['filters']);
		$this->assertSame(['current', 'previous', 'change'], \array_keys($json['data']));
	}

	/**
	 * @return array<string, array{mixed, string, string}> the range, then the first and the last day of the answer
	 */
	public static function ranges(): array
	{
		return [
			'none' => [null, '2026-09-02', '2026-09-29'],
			'empty' => ['', '2026-09-02', '2026-09-29'],
			'today' => ['today', '2026-09-29', '2026-09-29'],
			'yesterday' => ['yesterday', '2026-09-28', '2026-09-28'],
			'days' => ['7d', '2026-09-23', '2026-09-29'],
			'one day' => ['1d', '2026-09-29', '2026-09-29'],
			'months of 30 days' => ['2m', '2026-08-01', '2026-09-29'],
			'the month so far' => ['mtd', '2026-09-01', '2026-09-29'],
			'the year so far' => ['ytd', '2026-01-01', '2026-09-29'],
			'two dates' => ['2026-09-01..2026-09-10', '2026-09-01', '2026-09-10'],
			'one date' => ['2026-09-05', '2026-09-05', '2026-09-05'],
			'days ahead' => ['2026-10-01..2026-10-02', '2026-10-01', '2026-10-02'],
			'another case and padding' => [' MTD ', '2026-09-01', '2026-09-29'],
			'a list is no range' => [['7d'], '2026-09-02', '2026-09-29'],
		];
	}

	/**
	 * @dataProvider ranges
	 * @param mixed $range
	 * @param string $from
	 * @param string $to
	 */
	public function testTheRangeIsReadFromToday(mixed $range, string $from, string $to): void
	{
		$this->seed();
		$json = $this->report(['r' => 'meta'] + ($range === null ? [] : ['range' => $range]))->json();
		$this->assertSame([$from, $to], [$json['from'], $json['to']]);
	}

	public function testTheRangeEndsOnTheDayOfTheClock(): void
	{
		$this->seed();
		$this->clock->setTime(self::NOW + 86400 * 3);
		$json = $this->report(['r' => 'meta', 'range' => '3d'])->json();
		$this->assertSame(['2026-09-30', '2026-10-02'], [$json['from'], $json['to']]);
	}

	/**
	 * @return array<string, array{string, string}> the range, then the range the error names
	 */
	public static function invalidRanges(): array
	{
		return [
			'words' => ['last week', 'last week'],
			'no days' => ['0d', '0d'],
			'a unit that is none' => ['7w', '7w'],
			'a date that is none' => ['2026-02-30', '2026-02-30'],
			'a month that is none' => ['2026-13-01..2026-13-02', '2026-13-01..2026-13-02'],
			'dates in reverse' => ['2026-09-10..2026-09-01', '2026-09-10..2026-09-01'],
			'more days than a range has' => ['9999d', '1999-05-16..2026-09-29'],
			'a statement' => ["7d'; DROP TABLE x; --", "7d'; drop table x; --"],
			'markup' => ['<script>alert(1)</script>', '<script>alert(1)</script>'],
			'more than 32 bytes' => [\str_repeat('x', 100), \str_repeat('x', 32)],
		];
	}

	/**
	 * @dataProvider invalidRanges
	 * @param string $range
	 * @param string $named
	 */
	public function testARangeThatDoesNotReadGets400(string $range, string $named): void
	{
		$this->seed();
		foreach (['summary', 'meta', 'realtime'] as $report) {
			$error = $this->error(['r' => $report, 'range' => $range]);
			$this->assertStringStartsWith("'" . $named . "' is no range of days; use a form such as", $error);
		}
	}

	public function testWithoutAReportNameTheOverviewIsReturned(): void
	{
		$this->seed();
		$response = $this->report(['range' => '7d']);
		$this->assertSame('overview', $response->json()['report']);
		$this->assertSame($this->data(['r' => 'overview', 'range' => '7d']), $response->json()['data']);
	}

	public function testOverviewHoldsTheTotalsTheSeriesAndTheMainBreakdowns(): void
	{
		$this->seed();
		$report = $this->module->getReport();
		$filter = $this->filter('7d', ['device' => 'desktop']);
		$data = $this->data(['r' => 'overview', 'range' => '7d', 'f' => ['device' => 'desktop']]);
		$this->assertSame(
			['current', 'previous', 'change', 'hourly', 'series', 'previousSeries', 'breakdowns', 'goals', 'vitals', 'realtime'],
			\array_keys($data)
		);
		$compare = $report->compare($filter);
		$this->assertSame($this->asJson($compare), $this->pick($data, ['current', 'previous', 'change']));
		$this->assertSame(2, $data['current']['sessions']);
		$this->assertFalse($data['hourly']);
		$this->assertCount(7, $data['series']);
		$this->assertSame($this->asJson($report->series($filter)), $data['series']);
		$this->assertSame($this->asJson($report->series($filter->getPrevious())), $data['previousSeries']);
		$this->assertSame('2026-09-16', $data['previousSeries'][0]['date']);
		$dimensions = ['path', 'entry', 'channel', 'source', 'referrer', 'campaign', 'device', 'browser', 'os', 'country', 'language', 'screen', 'event'];
		$this->assertSame($dimensions, \array_keys($data['breakdowns']));
		foreach ($dimensions as $dimension) {
			$this->assertSame($this->asJson($report->breakdown($dimension, $filter, 10)), $data['breakdowns'][$dimension], $dimension);
		}
		$this->assertSame([['label' => 'desktop', 'sessions' => 2]], \array_map(fn (array $row): array => $this->pick($row, ['label', 'sessions']), $data['breakdowns']['device']));
		$this->assertSame($this->asJson($report->goals(self::GOALS, $filter)), $data['goals']);
		$this->assertSame(['Purchase', 'Saw pricing'], \array_column($data['goals'], 'goal'));
		$this->assertSame($this->asJson($report->vitals($filter)), $data['vitals']);
		$this->assertSame($this->asJson($report->realtime(self::NOW)), $data['realtime']);
		$this->assertSame(1, $data['realtime']['visitors'], 'the realtime numbers are of every visitor, whatever the filter');
	}

	/**
	 * @return array<string, array{string, bool, int}> the range, whether the series is by the hour, and its rows
	 */
	public static function overviewRanges(): array
	{
		return ['one day' => ['today', true, 24], 'two days' => ['2d', true, 48], 'three days' => ['3d', false, 3]];
	}

	/**
	 * @dataProvider overviewRanges
	 * @param string $range
	 * @param bool $hourly
	 * @param int $rows
	 */
	public function testOverviewIsByTheHourForOneOrTwoDays(string $range, bool $hourly, int $rows): void
	{
		$this->seed();
		$data = $this->data(['range' => $range]);
		$this->assertSame($hourly, $data['hourly']);
		$this->assertCount($rows, $data['series']);
		$this->assertCount($rows, $data['previousSeries']);
		$this->assertSame($hourly, isset($data['series'][0]['hour']));
		$this->assertSame($this->asJson($this->module->getReport()->series($this->filter($range), $hourly)), $data['series']);
	}

	public function testSummaryComparesTheRangeWithTheOneBefore(): void
	{
		$this->seed();
		$data = $this->data(['r' => 'summary', 'range' => '2d']);
		$this->assertSame($this->asJson($this->module->getReport()->compare($this->filter('2d'))), $data);
		$this->assertSame([2, 4, 1], [$data['current']['sessions'], $data['current']['pageviews'], $data['previous']['sessions']]);
		$this->assertNotSame($data, $this->data(['r' => 'summary', 'range' => '7d']));
	}

	/**
	 * @return array<string, array{mixed, bool}> `hourly`, then whether the rows are hours
	 */
	public static function hourlyValues(): array
	{
		return [
			'none' => [null, false], 'true' => ['true', true], 'one' => ['1', true], 'false' => ['false', false], 'zero' => ['0', false],
			'empty' => ['', false], 'other text' => ['yes', false],
		];
	}

	/**
	 * @dataProvider hourlyValues
	 * @param mixed $value
	 * @param bool $hourly
	 */
	public function testSeriesIsByTheDayOrByTheHour(mixed $value, bool $hourly): void
	{
		$this->seed();
		$data = $this->data(['r' => 'series', 'range' => '4d'] + ($value === null ? [] : ['hourly' => $value]));
		$this->assertSame($this->asJson($this->module->getReport()->series($this->filter('4d'), $hourly)), $data);
		$this->assertCount($hourly ? 96 : 4, $data);
		$this->assertSame(3, \array_sum(\array_column($data, 'sessions')));
	}

	public function testBreakdownTakesADimensionALimitAndAnOffset(): void
	{
		$this->seed();
		$report = $this->module->getReport();
		$filter = $this->filter('7d');
		$all = $this->data(['r' => 'breakdown', 'd' => 'path', 'range' => '7d']);
		$this->assertSame($this->asJson($report->breakdown('path', $filter, 25, 0)), $all);
		$this->assertSame([self::HOME, self::PRICING, self::THANKS], \array_column($all, 'label'));
		$this->assertSame([3, 1, 1], \array_column($all, 'pageviews'));

		$this->assertSame([$all[0], $all[1]], $this->data(['r' => 'breakdown', 'd' => 'path', 'range' => '7d', 'limit' => '2']));
		$this->assertSame([$all[1], $all[2]], $this->data(['r' => 'breakdown', 'd' => 'path', 'range' => '7d', 'offset' => '1']));
		$this->assertSame([$all[2]], $this->data(['r' => 'breakdown', 'd' => 'path', 'range' => '7d', 'limit' => 1, 'offset' => 2]));
		$this->assertSame([], $this->data(['r' => 'breakdown', 'd' => 'path', 'range' => '7d', 'offset' => 3]));

		$devices = $this->data(['r' => 'breakdown', 'd' => 'device', 'range' => '7d']);
		$this->assertSame($this->asJson($report->breakdown('device', $filter)), $devices);
		$this->assertSame(['desktop' => 2, 'mobile' => 1], \array_column($devices, 'sessions', 'label'));
		$events = $this->data(['r' => 'breakdown', 'd' => 'event', 'range' => '7d']);
		$this->assertSame(['purchase' => 49.5, 'sign_up' => 0], \array_column($events, 'value', 'label'));
	}

	/**
	 * @return array<string, array{mixed, mixed, int[]}> `limit`, `offset`, then the places of the rows returned
	 */
	public static function pages(): array
	{
		return [
			'no limit is 25' => [null, null, [0, 1, 2]],
			'a limit of zero is one' => [0, null, [0]],
			'a negative limit is one' => [-5, null, [0]],
			'a limit past the greatest' => [TAnalyticsReport::MAX_LIMIT + 1000, null, [0, 1, 2]],
			'a limit of text is 25' => ['two', null, [0, 1, 2]],
			'a limit in a list is 25' => [[2], null, [0, 1, 2]],
			'a limit with a statement is 25' => ['1; DROP TABLE analytics_hit', null, [0, 1, 2]],
			'a fraction is rounded' => [1.6, null, [0, 1]],
			'a negative offset is none' => [null, -1, [0, 1, 2]],
			'an offset of text is none' => [null, 'x', [0, 1, 2]],
			'an offset in a list is none' => [null, [1], [0, 1, 2]],
			'an offset past every row' => [null, PHP_INT_MAX, []],
			'an offset past an integer' => [null, '1e30', []],
		];
	}

	/**
	 * @dataProvider pages
	 * @param int[] $places
	 * @param mixed $limit
	 * @param mixed $offset
	 */
	public function testALimitAndAnOffsetAreHeldToTheirRange(mixed $limit, mixed $offset, array $places): void
	{
		$this->seed();
		$all = $this->asJson($this->module->getReport()->breakdown('path', $this->filter('7d')));
		$query = ['r' => 'breakdown', 'd' => 'path', 'range' => '7d'];
		if ($limit !== null) {
			$query['limit'] = $limit;
		}
		if ($offset !== null) {
			$query['offset'] = $offset;
		}
		$this->assertSame(\array_map(fn (int $place): array => $all[$place], $places), $this->data($query));
	}

	/**
	 * @return array<string, array{array<string, mixed>, string}> the query beside `r`, then the dimension the error names
	 */
	public static function unknownDimensions(): array
	{
		return [
			'none' => [[], ''],
			'empty' => [['d' => ''], ''],
			'unknown' => [['d' => 'bogus'], 'bogus'],
			'a column' => [['d' => 'visitor'], 'visitor'],
			'a statement' => [['d' => 'path; DROP TABLE x'], 'path; DROP TABLE x'],
			'another case' => [['d' => 'Path'], 'Path'],
			'a list' => [['d' => ['path']], ''],
			'more than 32 bytes' => [['d' => \str_repeat('d', 40)], \str_repeat('d', 32)],
		];
	}

	/**
	 * @dataProvider unknownDimensions
	 * @param array<string, mixed> $query
	 * @param string $named
	 */
	public function testABreakdownByAnUnknownDimensionGets400(array $query, string $named): void
	{
		$this->seed();
		$this->assertSame("'" . $named . "' is no analytics dimension.", $this->error(['r' => 'breakdown'] + $query));
	}

	public function testEveryDimensionOfMetaIsABreakdown(): void
	{
		$this->seed();
		$report = $this->module->getReport();
		foreach ($this->data(['r' => 'meta'])['dimensions'] as $dimension) {
			$this->assertSame(
				$this->asJson($report->breakdown($dimension, $this->filter('7d'))),
				$this->data(['r' => 'breakdown', 'd' => $dimension, 'range' => '7d']),
				$dimension
			);
		}
	}

	/**
	 * @return array<string, array{mixed, int}> `minutes`, then the length of the series
	 */
	public static function minutes(): array
	{
		return [
			'none is 30' => [null, 30], 'five' => ['5', 5], 'one' => [1, 1], 'sixty' => [60, 60], 'zero is one' => [0, 1],
			'negative is one' => [-10, 1], 'more is sixty' => [600, 60], 'text is 30' => ['soon', 30], 'a list is 30' => [[5], 30],
		];
	}

	/**
	 * @dataProvider minutes
	 * @param mixed $minutes
	 * @param int $length
	 */
	public function testRealtimeTakesTheMinutesOfItsSeries(mixed $minutes, int $length): void
	{
		$this->seed();
		$data = $this->data(['r' => 'realtime'] + ($minutes === null ? [] : ['minutes' => $minutes]));
		$this->assertSame($this->asJson($this->module->getReport()->realtime(self::NOW, $length)), $data);
		$this->assertCount($length, $data['minutes']);
		$this->assertSame(1, $data['visitors']);
		$this->assertSame($length >= 3 ? 1 : 0, $data['pageviews'], 'the page view of two minutes ago');
	}

	public function testRealtimeIsOfTheTimeOfTheClock(): void
	{
		$this->seed();
		$this->clock->setTime(self::NOW + 600);
		$data = $this->data(['r' => 'realtime']);
		$this->assertSame($this->asJson($this->module->getReport()->realtime(self::NOW + 600)), $data);
		$this->assertSame(0, $data['visitors']);
	}

	public function testPageIsTheReportOfThePath(): void
	{
		$this->seed();
		$report = $this->module->getReport();
		$data = $this->data(['r' => 'page', 'path' => self::PRICING, 'range' => '7d']);
		$this->assertSame($this->asJson($report->page(self::PRICING, $this->filter('7d'))), $data);
		$this->assertSame(self::PRICING, $data['path']);
		$this->assertSame(1, $data['totals']['pageviews']);
		$this->assertSame([['label' => self::THANKS, 'pageviews' => 1]], $data['next']);
		$this->assertSame([['label' => self::HOME, 'pageviews' => 1]], $data['previous']);

		$filtered = $this->data(['r' => 'page', 'path' => self::HOME, 'range' => '7d', 'f' => ['device' => 'mobile']]);
		$this->assertSame($this->asJson($report->page(self::HOME, $this->filter('7d', ['device' => 'mobile']))), $filtered);
		$this->assertSame(1, $filtered['totals']['pageviews']);
	}

	/**
	 * @return array<string, array{array<string, mixed>, string}> the query beside `r`, then the path of the answer
	 */
	public static function noPaths(): array
	{
		return [
			'a page that was never viewed' => [['path' => '/nowhere'], '/nowhere'],
			'a wildcard' => [['path' => '%'], '%'],
			'a statement' => [['path' => "' OR 1=1 --"], "' OR 1=1 --"],
			'a path is cut to 255 bytes' => [['path' => '/' . \str_repeat('p', 300)], '/' . \str_repeat('p', 254)],
		];
	}

	/**
	 * @dataProvider noPaths
	 * @param array<string, mixed> $query
	 * @param string $path
	 */
	public function testPageAndHeatTakeThePathAsCleanedText(array $query, string $path): void
	{
		$this->seed();
		$page = $this->data(['r' => 'page'] + $query);
		$this->assertSame($path, $page['path']);
		$this->assertSame($this->asJson($this->module->getReport()->page($path, $this->filter())), $page);
		$this->assertSame(0, $page['totals']['pageviews']);
		$heat = $this->data(['r' => 'heat'] + $query);
		$this->assertSame(['path' => $path, 'kind' => 1, 'total' => 0, 'max' => 0, 'views' => 0, 'cells' => []], $heat);
	}

	/**
	 * @return array<string, array{array<string, mixed>}>
	 */
	public static function missingPaths(): array
	{
		return [
			'none' => [[]],
			'empty' => [['path' => '']],
			'a list' => [['path' => [self::HOME]]],
		];
	}

	/**
	 * @dataProvider missingPaths
	 * @param array<string, mixed> $query
	 */
	public function testThePageReportNeedsAPath(array $query): void
	{
		$this->seed();
		$response = $this->report(['r' => 'page'] + $query);
		$this->assertSame(400, $response->status);
		$this->assertSame(['error' => 'The page report needs the path of a page.'], $response->json());
		// The heat map of no page is an empty one.
		$this->assertSame(['path' => '', 'kind' => 1, 'total' => 0, 'max' => 0, 'views' => 0, 'cells' => []], $this->data(['r' => 'heat'] + $query));
	}

	public function testFunnelTakesAFunnelOfTheModuleByName(): void
	{
		$this->seed();
		$report = $this->module->getReport();
		$data = $this->data(['r' => 'funnel', 'name' => 'Checkout', 'range' => '7d']);
		$this->assertSame($this->asJson($report->funnel(self::FUNNEL, $this->filter('7d'))), $data);
		$this->assertSame(self::FUNNEL, \array_column($data, 'step'));
		$this->assertSame([3, 1, 1], \array_column($data, 'sessions'));
		$this->assertSame([['step' => self::HOME, 'sessions' => 3]], \array_map(fn (array $row): array => $this->pick($row, ['step', 'sessions']), $this->data(['r' => 'funnel', 'name' => 'Short', 'range' => '7d'])));

		$filtered = $this->data(['r' => 'funnel', 'name' => 'Checkout', 'range' => '7d', 'f' => ['device' => 'mobile']]);
		$this->assertSame([1, 0, 0], \array_column($filtered, 'sessions'));
	}

	public function testANameGoesBeforeSteps(): void
	{
		$this->seed();
		$data = $this->data(['r' => 'funnel', 'name' => 'Short', 'steps' => [self::PRICING, self::THANKS], 'range' => '7d']);
		$this->assertSame([self::HOME], \array_column($data, 'step'));
	}

	public function testFunnelTakesStepsOfTheRequest(): void
	{
		$this->seed();
		$steps = [self::PRICING, 'event:purchase'];
		$data = $this->data(['r' => 'funnel', 'steps' => $steps, 'range' => '7d']);
		$this->assertSame($this->asJson($this->module->getReport()->funnel($steps, $this->filter('7d'))), $data);
		$this->assertSame([[self::PRICING, 1], ['event:purchase', 1]], \array_map(fn (array $row): array => [$row['step'], $row['sessions']], $data));

		$data = $this->data(['r' => 'funnel', 'steps' => ["  /index.php?page=*\n", ['x'], '', 'event:sign_up'], 'range' => '7d']);
		$this->assertSame(['/index.php?page=*', 'event:sign_up'], \array_column($data, 'step'), 'the steps are cleaned and the empty ones left out');
		$this->assertSame([3, 1], \array_column($data, 'sessions'));
	}

	/**
	 * @return array<string, array{array<string, mixed>, string}> the query beside `r`, then the error
	 */
	public static function invalidFunnels(): array
	{
		return [
			'no name and no steps' => [[], 'A funnel has 1 to 12 steps; 0 were given.'],
			'steps that are no list' => [['steps' => self::HOME], 'A funnel has 1 to 12 steps; 0 were given.'],
			'an empty list of steps' => [['steps' => []], 'A funnel has 1 to 12 steps; 0 were given.'],
			'steps of no text' => [['steps' => [[], ['a' => 'b'], '']], 'A funnel has 1 to 12 steps; 0 were given.'],
			'thirteen steps' => [['steps' => \array_fill(0, 13, self::HOME)], 'A funnel has 1 to 12 steps; 13 were given.'],
			'an unknown name' => [['name' => 'Signup'], "'Signup' is no funnel of the analytics module."],
			'a name in another case' => [['name' => 'checkout'], "'checkout' is no funnel of the analytics module."],
			'an unknown name beside steps' => [['name' => 'Signup', 'steps' => [self::HOME]], "'Signup' is no funnel of the analytics module."],
		];
	}

	/**
	 * @dataProvider invalidFunnels
	 * @param array<string, mixed> $query
	 * @param string $error
	 */
	public function testAFunnelWithoutItsStepsGets400(array $query, string $error): void
	{
		$this->seed();
		$this->assertSame($error, $this->error(['r' => 'funnel'] + $query));
	}

	public function testTwelveStepsAreAFunnel(): void
	{
		$this->seed();
		$this->assertCount(12, $this->data(['r' => 'funnel', 'steps' => \array_fill(0, 12, self::HOME)]));
	}

	public function testGoalsAreTheGoalsOfTheModule(): void
	{
		$this->seed();
		$report = $this->module->getReport();
		$data = $this->data(['r' => 'goals', 'range' => '7d']);
		$this->assertSame($this->asJson($report->goals(self::GOALS, $this->filter('7d'))), $data);
		$this->assertSame(
			[['goal' => 'Purchase', 'match' => 'event:purchase', 'conversions' => 1], ['goal' => 'Saw pricing', 'match' => self::PRICING, 'conversions' => 1]],
			\array_map(fn (array $row): array => $this->pick($row, ['goal', 'match', 'conversions']), $data)
		);
		$filtered = $this->data(['r' => 'goals', 'range' => '7d', 'f' => ['device' => 'mobile']]);
		$this->assertSame([0, 0], \array_column($filtered, 'conversions'));
	}

	public function testGoalsOfAModuleWithoutGoalsAreNone(): void
	{
		$this->module = $this->createModule(['ViewUsers' => '*']);
		$this->assertSame([], $this->data(['r' => 'goals']));
	}

	public function testRetentionIsOfTheRangeAndTheFilters(): void
	{
		$this->seed();
		$report = $this->module->getReport();
		$data = $this->data(['r' => 'retention', 'range' => '14d']);
		$this->assertSame($this->asJson($report->retention($this->filter('14d'))), $data);
		$this->assertCount(2, $data);
		$this->assertSame([0, 2], \array_column($data, 'visitors'));
		$filtered = $this->data(['r' => 'retention', 'range' => '14d', 'f' => ['device' => 'mobile']]);
		$this->assertSame($this->asJson($report->retention($this->filter('14d', ['device' => 'mobile']))), $filtered);
		$this->assertSame([0, 1], \array_column($filtered, 'visitors'));
	}

	public function testVitalsAreOfTheRangeAndTheFilters(): void
	{
		$this->seed();
		$report = $this->module->getReport();
		$data = $this->data(['r' => 'vitals', 'range' => '7d']);
		$this->assertSame($this->asJson($report->vitals($this->filter('7d'))), $data);
		$this->assertSame(['lcp', 'inp', 'cls', 'fcp', 'ttfb'], \array_keys($data));
		$this->assertSame(['samples' => 2, 'p50' => 2000, 'p75' => 4500, 'p90' => 4500, 'rating' => 'poor', 'good' => 0.5], $data['lcp']);
		$onPage = $this->data(['r' => 'vitals', 'range' => '7d', 'f' => ['path' => self::HOME]]);
		$this->assertSame(['samples' => 1, 'p50' => 2000, 'p75' => 2000, 'p90' => 2000, 'rating' => 'good', 'good' => 1], $onPage['lcp']);
		$this->assertSame(0, $this->data(['r' => 'vitals', 'range' => 'today'])['lcp']['samples']);
	}

	public function testHeatIsOfAPathAKindAndAWidthClass(): void
	{
		$this->seed();
		$report = $this->module->getReport();
		$filter = $this->filter('7d');
		$clicks = $this->data(['r' => 'heat', 'path' => self::HOME, 'range' => '7d']);
		$this->assertSame($this->asJson($report->heat(self::HOME, $filter, TAnalyticsHeatKind::Click, null)), $clicks);
		$this->assertSame(
			['path' => self::HOME, 'kind' => 1, 'total' => 4, 'max' => 2, 'views' => 3, 'cells' => [
				['s' => '#buy', 'x' => 10, 'y' => 20, 'n' => 2], ['s' => '', 'x' => 50, 'y' => 20, 'n' => 1], ['s' => '#buy', 'x' => 50, 'y' => 50, 'n' => 1],
			]],
			\array_merge($clicks, ['cells' => $this->sorted($clicks['cells'])])
		);

		$this->assertSame($clicks, $this->data(['r' => 'heat', 'path' => self::HOME, 'range' => '7d', 'kind' => '1']));
		$scroll = $this->data(['r' => 'heat', 'path' => self::HOME, 'range' => '7d', 'kind' => '3']);
		$this->assertSame($this->asJson($report->heat(self::HOME, $filter, TAnalyticsHeatKind::Scroll, null)), $scroll);
		$this->assertSame([3, 2], [$scroll['kind'], $scroll['total']]);
		$this->assertSame([['s' => '', 'x' => 0, 'y' => 7, 'n' => 1], ['s' => '', 'x' => 0, 'y' => 16, 'n' => 1]], $this->sorted($scroll['cells']));
		$moves = $this->data(['r' => 'heat', 'path' => self::HOME, 'range' => '7d', 'kind' => 2]);
		$this->assertSame([2, 0, []], [$moves['kind'], $moves['total'], $moves['cells']]);

		$narrow = $this->data(['r' => 'heat', 'path' => self::HOME, 'range' => '7d', 'device' => '2']);
		$this->assertSame($this->asJson($report->heat(self::HOME, $filter, TAnalyticsHeatKind::Click, 2)), $narrow);
		$this->assertSame([['s' => '#buy', 'x' => 50, 'y' => 50, 'n' => 1]], $narrow['cells']);
		$wide = $this->data(['r' => 'heat', 'path' => self::HOME, 'range' => '7d', 'device' => 0]);
		$this->assertSame(3, $wide['total']);
		$this->assertSame(0, $this->data(['r' => 'heat', 'path' => self::HOME, 'range' => '7d', 'device' => 1])['total']);

		$today = $this->data(['r' => 'heat', 'path' => self::HOME, 'range' => 'today']);
		$this->assertSame([1, 1], [$today['total'], $today['views']]);
		$this->assertSame(0, $this->data(['r' => 'heat', 'path' => self::PRICING, 'range' => '7d'])['total']);
	}

	/**
	 * @param array<int, array{s: string, x: int, y: int, n: int}> $cells the cells of a heat map
	 * @return array<int, array{s: string, x: int, y: int, n: int}> the cells, the fullest first and then by column, row and selector
	 */
	private function sorted(array $cells): array
	{
		\usort($cells, fn (array $a, array $b): int => [$b['n'], $a['x'], $a['y'], $a['s']] <=> [$a['n'], $b['x'], $b['y'], $b['s']]);
		return $cells;
	}

	/**
	 * @return array<string, array{array<string, mixed>, int, int}> the query beside `r` and the path, then the kind and the total of the answer
	 */
	public static function heatArguments(): array
	{
		return [
			'no kind is clicks' => [[], 1, 4],
			'a kind of text is clicks' => [['kind' => 'scroll'], 1, 4],
			'a kind in a list is clicks' => [['kind' => [3]], 1, 4],
			'a kind below the first is the first' => [['kind' => 0], 1, 4],
			'a kind past the last is the last' => [['kind' => 99], 3, 2],
			'a width class of text is every class' => [['device' => 'phone'], 1, 4],
			'a width class in a list is every class' => [['device' => [2]], 1, 4],
			'a width class below the first is the first' => [['device' => -1], 1, 3],
			'a width class past the last is the last' => [['device' => 9], 1, 1],
			'a filter does not apply' => [['f' => ['device' => 'mobile']], 1, 4],
		];
	}

	/**
	 * @dataProvider heatArguments
	 * @param array<string, mixed> $query
	 * @param int $kind
	 * @param int $total
	 */
	public function testTheKindAndTheWidthClassOfHeatAreHeldToTheirRange(array $query, int $kind, int $total): void
	{
		$this->seed();
		$data = $this->data(['r' => 'heat', 'path' => self::HOME, 'range' => '7d'] + $query);
		$this->assertSame([$kind, $total], [$data['kind'], $data['total']]);
	}

	public function testMetaListsTheDimensionsTheGoalsAndTheFunnels(): void
	{
		$this->seed();
		$this->assertSame([
			'dimensions' => TAnalyticsReport::getDimensions(),
			'goals' => self::GOALS,
			'funnels' => ['Checkout' => self::FUNNEL, 'Short' => [self::HOME]],
			'heatMaps' => true,
			'heatMapKinds' => ['click', 'scroll'],
		], $this->data(['r' => 'meta']));
	}

	public function testMetaOfAPlainModule(): void
	{
		$this->module = $this->createModule(['ViewUsers' => '*', 'HeatMapKinds' => 'move']);
		$data = $this->data(['r' => 'meta']);
		$this->assertSame([[], [], false, ['move']], [$data['goals'], $data['funnels'], $data['heatMaps'], $data['heatMapKinds']]);
		$this->assertContains('path', $data['dimensions']);
		$this->assertContains('device', $data['dimensions']);
		$this->assertContains('event', $data['dimensions']);
	}

	/**
	 * @return array<string, array{mixed, array<string, string>}> `f`, then the filters of the answer
	 */
	public static function filters(): array
	{
		return [
			'none' => [null, []],
			'text is no filter' => ['device=mobile', []],
			'an empty list' => [[], []],
			'one dimension' => [['device' => 'mobile'], ['device' => 'mobile']],
			'two dimensions' => [['device' => 'desktop', 'event' => 'purchase'], ['device' => 'desktop', 'event' => 'purchase']],
			'an empty value is no filter' => [['device' => '', 'browser' => 'Chrome'], ['browser' => 'Chrome']],
			'a value in a list is no filter' => [['device' => ['mobile'], 'browser' => 'Chrome'], ['browser' => 'Chrome']],
			'a value is cut to 255 bytes' => [['source' => \str_repeat('s', 300)], ['source' => \str_repeat('s', 255)]],
		];
	}

	/**
	 * @dataProvider filters
	 * @param array<string, string> $filters
	 * @param mixed $f
	 */
	public function testTheFiltersAreTheDimensionValuesOfF(mixed $f, array $filters): void
	{
		$this->seed();
		$response = $this->report(['r' => 'summary', 'range' => '7d'] + ($f === null ? [] : ['f' => $f]));
		$this->assertSame(200, $response->status, $response->body);
		$this->assertSame($filters, $response->json()['filters']);
		$this->assertSame($this->asJson($this->module->getReport()->compare($this->filter('7d', $filters))), $response->json()['data']);
	}

	public function testAFilterHoldsEveryReportToItsSessions(): void
	{
		$this->seed();
		$all = $this->data(['r' => 'summary', 'range' => '7d'])['current'];
		$mobile = $this->data(['r' => 'summary', 'range' => '7d', 'f' => ['device' => 'mobile']])['current'];
		$buyers = $this->data(['r' => 'summary', 'range' => '7d', 'f' => ['event' => 'purchase']])['current'];
		$both = $this->data(['r' => 'summary', 'range' => '7d', 'f' => ['event' => 'purchase', 'device' => 'mobile']])['current'];
		$this->assertSame([3, 1, 1, 0], [$all['sessions'], $mobile['sessions'], $buyers['sessions'], $both['sessions']]);
		$this->assertSame([5, 1, 3, 0], [$all['pageviews'], $mobile['pageviews'], $buyers['pageviews'], $both['pageviews']]);
		$series = $this->data(['r' => 'series', 'range' => '7d', 'f' => ['device' => 'mobile']]);
		$this->assertSame(1, \array_sum(\array_column($series, 'pageviews')));
		$paths = $this->data(['r' => 'breakdown', 'd' => 'path', 'range' => '7d', 'f' => ['path' => self::THANKS]]);
		$this->assertSame([self::THANKS], \array_column($paths, 'label'));
	}

	/**
	 * @return array<string, array{array<string, mixed>, string}> `f`, then the dimension the error names
	 */
	public static function unknownFilters(): array
	{
		return [
			'an unknown dimension' => [['bogus' => 'x'], 'bogus'],
			'a column' => [['visitor' => \str_repeat('a', 32)], 'visitor'],
			'a statement' => [["device = 'x' OR 1=1 --" => 'x'], "device = 'x' OR 1=1 --"],
			'a list' => [['mobile'], '0'],
			'a hit dimension that is no filter' => [['title' => 'Home'], 'title'],
		];
	}

	/**
	 * @dataProvider unknownFilters
	 * @param array<string, mixed> $f
	 * @param string $named
	 */
	public function testAFilterOfAnUnknownDimensionGets400(array $f, string $named): void
	{
		$this->seed();
		foreach (['overview', 'summary', 'series', 'breakdown', 'page', 'funnel', 'goals', 'retention', 'vitals'] as $report) {
			$error = $this->error(['r' => $report, 'd' => 'path', 'path' => self::HOME, 'name' => 'Checkout', 'f' => $f]);
			$this->assertSame("'" . $named . "' is no analytics dimension.", $error, $report);
		}
	}

	/**
	 * @return array<string, array{mixed, string}> `r`, then the report the error names
	 */
	public static function unknownReports(): array
	{
		return [
			'unknown' => ['bogus', 'bogus'],
			'empty' => ['', ''],
			'another case' => ['Summary', 'Summary'],
			'a method of the report' => ['flow', 'flow'],
			'a list' => [['summary'], ''],
			'markup' => ['<script>alert(1)</script>', '<script>alert(1)</script>'],
			'more than 32 bytes' => [\str_repeat('r', 40), \str_repeat('r', 32)],
			'padded' => [' summary ', null],
		];
	}

	/**
	 * @dataProvider unknownReports
	 * @param mixed $name
	 * @param ?string $named
	 */
	public function testAnUnknownReportGets400(mixed $name, ?string $named): void
	{
		$this->seed();
		if ($named === null) {
			$this->assertSame('summary', $this->report(['r' => $name])->json()['report'], 'the name is trimmed');
			return;
		}
		$this->assertSame("'" . $named . "' is no analytics report.", $this->error(['r' => $name]));
	}

	public function testAnErrorIsJsonThatHoldsNoMarkupUnescapedSlashOrTrace(): void
	{
		$this->seed();
		$response = $this->report(['r' => '</script><b>']);
		$this->assertSame(400, $response->status);
		$this->assertSame('application/json', $response->type);
		$this->assertSame('{"error":"\'</script><b>\' is no analytics report."}', $response->body);
		$this->assertContains('Cache-Control: no-store', $response->headers);
		$this->assertContains('X-Robots-Tag: noindex', $response->headers);
	}

	public function testTextOfTheTablesIsReturnedAsItIs(): void
	{
		$this->seed();
		$hit = $this->pageView($this->module, 'Home');
		$this->collect(['k' => $hit['hit_key'], 'e' => [['n' => 'note', 'l' => 'Größe "L" </script> / ok']]]);
		$response = $this->report(['r' => 'breakdown', 'd' => 'event_label', 'range' => 'today']);
		$this->assertSame(['Größe "L" </script> / ok'], \array_column($response->json()['data'], 'label'));
		$this->assertStringContainsString('Größe \"L\" </script> / ok', $response->body);
	}
}
