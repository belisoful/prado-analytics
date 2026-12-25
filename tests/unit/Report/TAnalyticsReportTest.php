<?php

namespace belisoful\Analytics\Test\Unit\Report;

use belisoful\Analytics\Data\TAnalyticsSchema;
use belisoful\Analytics\Data\TAnalyticsStore;
use belisoful\Analytics\Report\TAnalyticsFilter;
use belisoful\Analytics\Report\TAnalyticsReport;
use belisoful\Analytics\TAnalyticsHeatKind;
use belisoful\Analytics\Test\Unit\Data\DriverConnection;
use belisoful\Analytics\Test\Unit\TestDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Prado\Data\TDbConnection;
use Prado\Exceptions\TInvalidDataValueException;

/**
 * The expected numbers are computed by hand from the tables in the docblock of ReportData.
 */
class TAnalyticsReportTest extends TestCase
{
	private const T = ReportData::T;

	private TAnalyticsStore $store;

	private TAnalyticsReport $report;

	private ReportData $data;

	protected function setUp(): void
	{
		TAnalyticsSchema::reset();
		TestDatabase::reset();
		$this->store = new TAnalyticsStore(TestDatabase::open());
		$this->report = new TAnalyticsReport($this->store);
		$this->data = new ReportData($this->store);
	}

	public function testAQueryWithoutARowHasNoFirstColumn(): void
	{
		$report = new OpenAnalyticsReport($this->store);
		$table = $this->store->table(TAnalyticsSchema::SESSION);
		$this->assertNull($report->first('SELECT visitor FROM ' . $table . ' WHERE id = :id', [':id' => -1]));
		$this->assertSame(0, (int) $report->first('SELECT COUNT(*) FROM ' . $table));
	}

	/**
	 * @param array<string, mixed> $dimensions
	 */
	private function week(array $dimensions = []): TAnalyticsFilter
	{
		return TAnalyticsFilter::fromRange('7d', self::T, $dimensions);
	}

	// ---- the report itself

	public function testTheReportReadsTheStoreItIsGiven(): void
	{
		$this->assertSame($this->store, $this->report->getStore());
	}

	public function testTheDimensionsAreThoseOfTheThreeTables(): void
	{
		$this->assertSame([
			'source', 'medium', 'campaign', 'term', 'content', 'channel', 'referrer', 'device', 'browser', 'browser_version', 'os',
			'os_version', 'language', 'country', 'screen', 'viewport', 'timezone', 'entry', 'exit', 'host', 'visitor_type', 'hour', 'user',
			'path', 'page', 'title', 'status', 'view_hour', 'target',
			'event', 'event_category', 'event_label', 'event_path',
		], TAnalyticsReport::getDimensions());
		$this->assertSame(TAnalyticsReport::getDimensions(), \array_unique(TAnalyticsReport::getDimensions()));
	}

	public function testEveryDimensionNamesAColumnOfItsTable(): void
	{
		$session = TAnalyticsSchema::getColumns('session', 'sqlite');
		foreach (TAnalyticsReport::SESSION_DIMENSIONS as $dimension => $column) {
			$this->assertArrayHasKey($column, $session, $dimension);
		}
		$hit = TAnalyticsSchema::getColumns('hit', 'sqlite');
		foreach (TAnalyticsReport::HIT_DIMENSIONS as $dimension => [$column, $kinds]) {
			$this->assertArrayHasKey($column, $hit, $dimension);
			$this->assertNotSame([], $kinds, $dimension);
		}
		$event = TAnalyticsSchema::getColumns('event', 'sqlite');
		foreach (TAnalyticsReport::EVENT_DIMENSIONS as $dimension => $column) {
			$this->assertArrayHasKey($column, $event, $dimension);
		}
		foreach (TAnalyticsReport::VITAL_THRESHOLDS as $vital => [$good, $poor]) {
			$this->assertArrayHasKey($vital, $hit);
			$this->assertLessThan($poor, $good, $vital);
		}
	}

	// ---- summary

	public function testSummaryOfARange(): void
	{
		$this->data->insertAll();
		$this->assertSame([
			'visitors' => 5,
			'sessions' => 6,
			'new_visitors' => 4,
			'pageviews' => 9,
			'events' => 4,
			'bounces' => 2,
			'bounce_rate' => 0.3333,
			'engagement_rate' => 0.6667,
			'pages_per_session' => 1.5,
			// (3600 + 0 + 300 + 30 + 5 + 540) / 6 = 745.83
			'avg_duration' => 746,
			// (45000 + 2000 + 20000 + 12000) / 6 = 13166.67
			'avg_engaged' => 13167,
		], $this->report->summary($this->week()));
	}

	public function testSummaryOfTheRangeBefore(): void
	{
		$this->data->insertAll();
		$this->assertSame([
			'visitors' => 2,
			'sessions' => 2,
			'new_visitors' => 2,
			'pageviews' => 3,
			'events' => 0,
			'bounces' => 1,
			'bounce_rate' => 0.5,
			'engagement_rate' => 0.5,
			'pages_per_session' => 1.5,
			'avg_duration' => 60,
			'avg_engaged' => 15500,
		], $this->report->summary(new TAnalyticsFilter(self::T - 13, self::T - 7)));
	}

	public function testSummaryOfOneDay(): void
	{
		$this->data->insertAll();
		$today = $this->report->summary(TAnalyticsFilter::fromRange('today', self::T));
		$this->assertSame(2, $today['sessions']);
		$this->assertSame(2, $today['visitors']);
		$this->assertSame(1, $today['new_visitors']);
		$this->assertSame(4, $today['pageviews']);
		$this->assertSame(2, $today['events']);
		$this->assertSame(1, $today['bounces']);
		$this->assertSame(0.5, $today['bounce_rate']);
		$this->assertSame(2.0, $today['pages_per_session']);
		$this->assertSame(1800, $today['avg_duration']);
		$this->assertSame(23500, $today['avg_engaged']);
	}

	public function testAVisitorOfTwoSessionsCountsOnce(): void
	{
		$this->data->insertAll();
		// Visitor A has a session in each of the two weeks.
		$both = $this->report->summary(new TAnalyticsFilter(self::T - 13, self::T));
		$this->assertSame(8, $both['sessions']);
		$this->assertSame(6, $both['visitors']);
		$this->assertSame(12, $both['pageviews']);
	}

	public function testSummaryOfARangeWithNoTrafficIsZeros(): void
	{
		$this->data->insertAll();
		$expected = [
			'visitors' => 0,
			'sessions' => 0,
			'new_visitors' => 0,
			'pageviews' => 0,
			'events' => 0,
			'bounces' => 0,
			'bounce_rate' => 0.0,
			'engagement_rate' => 0.0,
			'pages_per_session' => 0.0,
			'avg_duration' => 0,
			'avg_engaged' => 0,
		];
		$this->assertSame($expected, $this->report->summary(new TAnalyticsFilter(self::T + 1, self::T + 30)));
		$this->assertSame($expected, $this->report->summary($this->week(['device' => 'tv'])));
	}

	public function testSummaryOfAnEmptyDatabaseIsZeros(): void
	{
		$summary = $this->report->summary($this->week());
		$this->assertSame(0, \array_sum(\array_map('intval', $summary)));
		$this->assertSame(
			['visitors', 'sessions', 'new_visitors', 'pageviews', 'events', 'bounces', 'bounce_rate', 'engagement_rate', 'pages_per_session', 'avg_duration', 'avg_engaged'],
			\array_keys($summary)
		);
		$this->assertSame(0.0, $summary['bounce_rate']);
		$this->assertSame(0.0, $summary['engagement_rate']);
		$this->assertSame(0.0, $summary['pages_per_session']);
	}

	public function testASessionCountsOnTheDayItStartsAndAPageViewOnTheDayItHappens(): void
	{
		$session = $this->data->session(['visitor' => 'N', 'started_at' => ReportData::at(self::T - 1, 23, 59), 'last_at' => ReportData::at(self::T, 0, 2), 'pageviews' => 2, 'events' => 1]);
		$this->data->hit($session, ReportData::at(self::T - 1, 23, 59), '/a');
		$this->data->hit($session, ReportData::at(self::T, 0, 1), '/b');
		$this->data->event($session, ReportData::at(self::T, 0, 2), 'late');

		$yesterday = $this->report->summary(TAnalyticsFilter::fromRange('yesterday', self::T));
		$this->assertSame(1, $yesterday['sessions']);
		$this->assertSame(1, $yesterday['pageviews']);
		$this->assertSame(0, $yesterday['events']);
		$today = $this->report->summary(TAnalyticsFilter::fromRange('today', self::T));
		$this->assertSame(0, $today['sessions']);
		$this->assertSame(1, $today['pageviews']);
		$this->assertSame(1, $today['events']);
	}

	/**
	 * @return array<string, array{int, int, int, bool}> page views, events, engaged time, whether the session bounces
	 */
	public static function provideBounces(): array
	{
		return [
			'one page view and nothing else' => [1, 0, 0, true],
			'no page view' => [0, 0, 0, true],
			'one page view just under the engaged time' => [1, 0, 9999, true],
			'one page view at the engaged time' => [1, 0, 10000, false],
			'one page view over the engaged time' => [1, 0, 60000, false],
			'two page views' => [2, 0, 0, false],
			'one page view and an event' => [1, 1, 0, false],
			'no page view and an event' => [0, 1, 0, false],
		];
	}

	#[DataProvider('provideBounces')]
	public function testASessionBouncesWithOnePageViewOrNoneNoEventAndLittleEngagedTime(int $pageviews, int $events, int $engaged, bool $bounces): void
	{
		$this->assertSame(10000, TAnalyticsReport::ENGAGED_MS);
		$this->data->session(['visitor' => 'N', 'started_at' => ReportData::at(self::T, 8), 'pageviews' => $pageviews, 'events' => $events, 'engaged_ms' => $engaged, 'entry_path' => '/in']);
		$summary = $this->report->summary($this->week());
		$this->assertSame($bounces ? 1 : 0, $summary['bounces']);
		$this->assertSame($bounces ? 1.0 : 0.0, $summary['bounce_rate']);
		$this->assertSame($bounces ? 0.0 : 1.0, $summary['engagement_rate']);
		$this->assertSame($bounces ? 1.0 : 0.0, $this->report->breakdown('entry', $this->week())[0]['bounce_rate']);
	}

	// ---- filters

	public function testSummaryOfSessionsWithADimensionValue(): void
	{
		$this->data->insertAll();
		$this->assertSame([
			'visitors' => 2,
			'sessions' => 3,
			'new_visitors' => 1,
			'pageviews' => 5,
			'events' => 2,
			'bounces' => 1,
			'bounce_rate' => 0.3333,
			'engagement_rate' => 0.6667,
			'pages_per_session' => 1.67,
			'avg_duration' => 1480,
			'avg_engaged' => 21667,
		], $this->report->summary($this->week(['device' => 'desktop'])));
	}

	public function testSummaryOfSessionsWithTwoDimensionValues(): void
	{
		$this->data->insertAll();
		$summary = $this->report->summary($this->week(['device' => 'mobile', 'channel' => 'Organic Search']));
		$this->assertSame(1, $summary['sessions']);
		$this->assertSame(1, $summary['pageviews']);
		$this->assertSame(1, $summary['events']);
		$this->assertSame(0, $summary['bounces']);
		$this->assertSame(5, $summary['avg_duration']);
	}

	public function testSummaryOfSessionsThatViewedAPage(): void
	{
		$this->data->insertAll();
		$this->assertSame([
			'visitors' => 1,
			'sessions' => 2,
			'new_visitors' => 0,
			// The page views of that page, and the events on it.
			'pageviews' => 2,
			'events' => 1,
			'bounces' => 0,
			'bounce_rate' => 0.0,
			'engagement_rate' => 1.0,
			'pages_per_session' => 1.0,
			'avg_duration' => 1950,
			'avg_engaged' => 32500,
		], $this->report->summary($this->week(['path' => '/pricing'])));
	}

	public function testSummaryOfSessionsThatRaisedAnEvent(): void
	{
		$this->data->insertAll();
		$summary = $this->report->summary($this->week(['event' => 'purchase']));
		$this->assertSame(1, $summary['sessions']);
		$this->assertSame(1, $summary['visitors']);
		// Every page view of the session, and the events of that name.
		$this->assertSame(3, $summary['pageviews']);
		$this->assertSame(1, $summary['events']);
		$this->assertSame(3600, $summary['avg_duration']);
		$this->assertSame(45000, $summary['avg_engaged']);

		$signup = $this->report->summary($this->week(['event' => 'signup']));
		$this->assertSame(2, $signup['sessions']);
		$this->assertSame(5, $signup['pageviews']);
		$this->assertSame(2, $signup['events']);
	}

	public function testSummaryOfSessionsByVisitorTypeHourAndUser(): void
	{
		$this->data->insertAll();
		$this->assertSame(4, $this->report->summary($this->week(['visitor_type' => '1']))['sessions']);
		$this->assertSame(2, $this->report->summary($this->week(['visitor_type' => '0']))['sessions']);
		$this->assertSame(2, $this->report->summary($this->week(['hour' => 9]))['sessions']);
		$this->assertSame(2, $this->report->summary($this->week(['user' => 'alice']))['sessions']);
		$this->assertSame(1, $this->report->summary($this->week(['referrer' => 'l.facebook.com']))['sessions']);
		$this->assertSame(3, $this->report->summary($this->week(['entry' => '/', 'exit' => '/']))['sessions']);
	}

	public function testEverySessionDimensionFiltersByItsColumn(): void
	{
		$this->data->insertAll();
		$counted = [];
		$expected = [];
		foreach (TAnalyticsReport::SESSION_DIMENSIONS as $dimension => $column) {
			// The value of the first session, where it has one.
			$value = (string) $this->data->sessions[1][$column];
			if ($value === '') {
				$value = (string) $this->data->sessions[3][$column];
			}
			$this->assertNotSame('', $value, $dimension);
			$expected[$dimension] = 0;
			foreach ($this->data->sessions as $id => $row) {
				if ($id <= 6 && (string) $row[$column] === $value) {
					$expected[$dimension]++;
				}
			}
			$summary = $this->report->summary($this->week([$dimension => $value]));
			$counted[$dimension] = $summary['sessions'];
			// A hit and an event query join the session for the same dimension.
			$this->assertGreaterThan(0, $summary['pageviews'], $dimension);
		}
		$this->assertSame($expected, $counted);
	}

	public function testAFilterValueIsBoundAndNotPartOfTheStatement(): void
	{
		$this->data->insertAll();
		$this->assertSame(0, $this->report->summary($this->week(['device' => "desktop' OR '1'='1"]))['sessions']);
		$this->assertSame(0, $this->report->summary($this->week(['path' => "/' OR ''='"]))['sessions']);
		$this->assertSame(0, $this->report->summary($this->week(['event' => 'purchase"; DROP TABLE analytics_event; --']))['sessions']);
		$this->assertSame(4, $this->store->count('event'));
	}

	/**
	 * @return array<string, array{string}>
	 */
	public static function provideReportsThatTakeAFilter(): array
	{
		return [
			'summary' => ['summary'], 'compare' => ['compare'], 'series' => ['series'], 'hourly series' => ['hourly'],
			'session breakdown' => ['source'], 'hit breakdown' => ['path'], 'event breakdown' => ['event'],
			'page' => ['page'], 'flow' => ['flow'], 'funnel' => ['funnel'], 'event funnel' => ['event funnel'],
			'goals' => ['goals'], 'retention' => ['retention'], 'vitals' => ['vitals'],
		];
	}

	#[DataProvider('provideReportsThatTakeAFilter')]
	public function testAReportRefusesAFilterWithAnUnknownDimension(string $name): void
	{
		$this->data->insertAll();
		foreach (['nope', "device = 'desktop' OR 1 = 1 --", 'source; DROP TABLE analytics_session', 'entry_path', 'view_hour', 'event_label'] as $dimension) {
			try {
				$this->produce($name, $this->week(['device' => 'desktop', $dimension => 'x']));
				$this->fail($name . ' takes the dimension ' . $dimension);
			} catch (TInvalidDataValueException $e) {
				$this->assertSame('analytics_dimension_unknown', $e->getErrorCode());
				$this->assertStringContainsString("'" . $dimension . "' is no analytics dimension.", $e->getMessage());
			}
		}
		$this->assertSame(8, $this->store->count('session'));
	}

	#[DataProvider('provideReportsThatTakeAFilter')]
	public function testAReportTakesEveryKindOfFilterDimension(string $name): void
	{
		$this->data->insertAll();
		// A session dimension, a page and an event, on the session, the hit and the event table.
		$result = $this->produce($name, $this->week(['device' => 'desktop', 'path' => '/pricing', 'event' => 'signup']));
		$this->assertIsArray($result);
		$this->assertSame($result, $this->produce($name, $this->week(['event' => 'signup', 'path' => '/pricing', 'device' => 'desktop'])));
	}

	#[DataProvider('provideReportsThatTakeAFilter')]
	public function testAReportOfAnEmptyDatabaseHasNoTraffic(string $name): void
	{
		$result = $this->produce($name, $this->week());
		$numbers = [];
		\array_walk_recursive($result, function (mixed $value, int|string $key) use (&$numbers): void {
			if ((\is_int($value) || \is_float($value)) && !\in_array($key, ['day', 'hour', 'week'], true)) {
				$numbers[] = $value;
			}
		});
		$this->assertSame(0.0, (float) \array_sum($numbers));
	}

	/**
	 * @param string $name
	 * @param TAnalyticsFilter $filter
	 * @return array<mixed> the result of the named report
	 */
	private function produce(string $name, TAnalyticsFilter $filter): array
	{
		return match ($name) {
			'summary' => $this->report->summary($filter),
			'compare' => $this->report->compare($filter),
			'series' => $this->report->series($filter),
			'hourly' => $this->report->series($filter, true),
			'source', 'path', 'event' => $this->report->breakdown($name, $filter),
			'page' => $this->report->page('/pricing', $filter),
			'flow' => $this->report->flow('/pricing', $filter),
			'funnel' => $this->report->funnel(['/', '/pricing*'], $filter),
			'event funnel' => $this->report->funnel(['event:signup', '/thanks'], $filter),
			'goals' => $this->report->goals(['Pricing' => '/pricing', 'Any' => '/*', 'Signup' => 'event:signup'], $filter),
			'retention' => $this->report->retention($filter),
			'vitals' => $this->report->vitals($filter),
		};
	}

	// ---- compare

	public function testCompareSetsARangeBesideTheRangeBefore(): void
	{
		$this->data->insertAll();
		$compare = $this->report->compare($this->week());
		$this->assertSame(['current', 'previous', 'change'], \array_keys($compare));
		$this->assertSame($this->report->summary($this->week()), $compare['current']);
		$this->assertSame($this->report->summary(new TAnalyticsFilter(self::T - 13, self::T - 7)), $compare['previous']);
		$this->assertSame([
			'visitors' => 1.5,
			'sessions' => 2.0,
			'new_visitors' => 1.0,
			'pageviews' => 2.0,
			// No event in the range before.
			'events' => null,
			'bounces' => 1.0,
			// (0.3333 - 0.5) / 0.5
			'bounce_rate' => -0.3334,
			'engagement_rate' => 0.3334,
			'pages_per_session' => 0.0,
			// (746 - 60) / 60
			'avg_duration' => 11.4333,
			// (13167 - 15500) / 15500
			'avg_engaged' => -0.1505,
		], $compare['change']);
	}

	public function testCompareKeepsTheDimensionValuesForTheRangeBefore(): void
	{
		$this->data->insertAll();
		$compare = $this->report->compare($this->week(['device' => 'mobile']));
		$this->assertSame(2, $compare['current']['sessions']);
		// Of the two sessions of the range before, one is on a phone.
		$this->assertSame(1, $compare['previous']['sessions']);
		$this->assertSame(1.0, $compare['change']['sessions']);
		$this->assertSame(1.0, $compare['previous']['bounce_rate']);
		$this->assertSame(-0.5, $compare['change']['bounce_rate']);
	}

	public function testTheChangeIsNullWhereTheRangeBeforeHasNothing(): void
	{
		$this->data->insertAll();
		$compare = $this->report->compare(new TAnalyticsFilter(self::T - 13, self::T - 7));
		$this->assertSame(0, $compare['previous']['sessions']);
		$this->assertSame(\array_fill_keys(\array_keys($compare['current']), null), $compare['change']);
	}

	public function testTheChangeToNothingIsMinusOne(): void
	{
		$this->data->insertAll();
		$compare = $this->report->compare(new TAnalyticsFilter(self::T + 1, self::T + 14));
		$this->assertSame(0, $compare['current']['sessions']);
		$this->assertSame(8, $compare['previous']['sessions']);
		$this->assertSame(-1.0, $compare['change']['sessions']);
		$this->assertSame(-1.0, $compare['change']['pageviews']);
		$this->assertSame(-1.0, $compare['change']['avg_duration']);
	}

	// ---- series

	public function testSeriesHasARowForEachDayInOrder(): void
	{
		$this->data->insertAll();
		$zero = ['visitors' => 0, 'sessions' => 0, 'pageviews' => 0, 'events' => 0];
		$this->assertSame([
			['day' => 20719, 'date' => '2026-09-23', 'visitors' => 1, 'sessions' => 1, 'pageviews' => 0, 'events' => 0],
			['day' => 20720, 'date' => '2026-09-24'] + $zero,
			['day' => 20721, 'date' => '2026-09-25'] + $zero,
			['day' => 20722, 'date' => '2026-09-26', 'visitors' => 1, 'sessions' => 1, 'pageviews' => 1, 'events' => 1],
			['day' => 20723, 'date' => '2026-09-27'] + $zero,
			['day' => 20724, 'date' => '2026-09-28', 'visitors' => 2, 'sessions' => 2, 'pageviews' => 4, 'events' => 1],
			['day' => 20725, 'date' => '2026-09-29', 'visitors' => 2, 'sessions' => 2, 'pageviews' => 4, 'events' => 2],
		], $this->report->series($this->week()));
	}

	public function testHourlySeriesHasARowForEachHourOfEachDay(): void
	{
		$this->data->insertAll();
		$series = $this->report->series(new TAnalyticsFilter(self::T - 1, self::T), true);
		$this->assertCount(48, $series);
		$this->assertSame(['day', 'date', 'hour', 'visitors', 'sessions', 'pageviews', 'events'], \array_keys($series[0]));
		$this->assertSame(\array_merge(\range(0, 23), \range(0, 23)), \array_column($series, 'hour'));
		$this->assertSame(\array_merge(\array_fill(0, 24, 20724), \array_fill(0, 24, 20725)), \array_column($series, 'day'));
		$this->assertSame(['2026-09-28', '2026-09-29'], \array_values(\array_unique(\array_column($series, 'date'))));
		$traffic = [];
		foreach ($series as $index => $row) {
			if ($row['visitors'] + $row['sessions'] + $row['pageviews'] + $row['events'] > 0) {
				$traffic[$index] = [$row['hour'], $row['visitors'], $row['sessions'], $row['pageviews'], $row['events']];
			}
		}
		$this->assertSame([
			// Yesterday at 14 and at 20.
			14 => [14, 1, 1, 2, 0],
			20 => [20, 1, 1, 2, 1],
			// Today at 9, and at 10 a page view and an event of a session that began at 9.
			33 => [9, 2, 2, 3, 1],
			34 => [10, 0, 0, 1, 1],
		], $traffic);
	}

	public function testSeriesOfOneDayIsOneRow(): void
	{
		$this->data->insertAll();
		$this->assertSame(
			[['day' => 20725, 'date' => '2026-09-29', 'visitors' => 2, 'sessions' => 2, 'pageviews' => 4, 'events' => 2]],
			$this->report->series(TAnalyticsFilter::fromRange('today', self::T))
		);
		$this->assertCount(24, $this->report->series(TAnalyticsFilter::fromRange('today', self::T), true));
	}

	public function testSeriesWithDimensionValues(): void
	{
		$this->data->insertAll();
		$series = $this->report->series($this->week(['device' => 'desktop']));
		$this->assertSame([1, 0, 0, 0, 0, 1, 1], \array_column($series, 'sessions'));
		$this->assertSame([0, 0, 0, 0, 0, 2, 3], \array_column($series, 'pageviews'));
		$this->assertSame([0, 0, 0, 0, 0, 0, 2], \array_column($series, 'events'));

		$series = $this->report->series($this->week(['path' => '/pricing']));
		$this->assertSame([0, 0, 0, 0, 0, 1, 1], \array_column($series, 'sessions'));
		$this->assertSame([0, 0, 0, 0, 0, 1, 1], \array_column($series, 'pageviews'));
		$this->assertSame([0, 0, 0, 0, 0, 0, 1], \array_column($series, 'events'));

		$series = $this->report->series($this->week(['event' => 'signup']));
		$this->assertSame([0, 0, 0, 0, 0, 1, 1], \array_column($series, 'sessions'));
		$this->assertSame([0, 0, 0, 0, 0, 2, 3], \array_column($series, 'pageviews'));
		$this->assertSame([0, 0, 0, 0, 0, 1, 1], \array_column($series, 'events'));
	}

	public function testSeriesOfTheLongestRange(): void
	{
		$this->data->insertAll();
		$series = $this->report->series(TAnalyticsFilter::fromRange('3660d', self::T));
		$this->assertCount(TAnalyticsFilter::MAX_DAYS, $series);
		$this->assertSame(8, \array_sum(\array_column($series, 'sessions')));
		$this->assertSame(12, \array_sum(\array_column($series, 'pageviews')));
		$this->assertSame(self::T, $series[3659]['day']);
	}

	// ---- breakdown: sessions

	public function testBreakdownBySource(): void
	{
		$this->data->insertAll();
		$this->assertSame([
			['label' => '(direct)', 'sessions' => 2, 'visitors' => 2, 'pageviews' => 1, 'events' => 0, 'bounce_rate' => 1.0, 'avg_duration' => 270, 'avg_engaged' => 1000],
			// (3600 + 5) / 2 = 1802.5
			['label' => 'google', 'sessions' => 2, 'visitors' => 2, 'pageviews' => 4, 'events' => 3, 'bounce_rate' => 0.0, 'avg_duration' => 1803, 'avg_engaged' => 22500],
			['label' => 'facebook', 'sessions' => 1, 'visitors' => 1, 'pageviews' => 2, 'events' => 1, 'bounce_rate' => 0.0, 'avg_duration' => 30, 'avg_engaged' => 12000],
			['label' => 'newsletter', 'sessions' => 1, 'visitors' => 1, 'pageviews' => 2, 'events' => 0, 'bounce_rate' => 0.0, 'avg_duration' => 300, 'avg_engaged' => 20000],
		], $this->report->breakdown('source', $this->week()));
	}

	public function testBreakdownByDevice(): void
	{
		$this->data->insertAll();
		$this->assertSame([
			['label' => 'desktop', 'sessions' => 3, 'visitors' => 2, 'pageviews' => 5, 'events' => 2, 'bounce_rate' => 0.3333, 'avg_duration' => 1480, 'avg_engaged' => 21667],
			['label' => 'mobile', 'sessions' => 2, 'visitors' => 2, 'pageviews' => 2, 'events' => 1, 'bounce_rate' => 0.5, 'avg_duration' => 3, 'avg_engaged' => 1000],
			['label' => 'tablet', 'sessions' => 1, 'visitors' => 1, 'pageviews' => 2, 'events' => 1, 'bounce_rate' => 0.0, 'avg_duration' => 30, 'avg_engaged' => 12000],
		], $this->report->breakdown('device', $this->week()));
	}

	public function testBreakdownByVisitorType(): void
	{
		$this->data->insertAll();
		$this->assertSame([
			['label' => '1', 'sessions' => 4, 'visitors' => 4, 'pageviews' => 4, 'events' => 2, 'bounce_rate' => 0.5, 'avg_duration' => 144, 'avg_engaged' => 3500],
			['label' => '0', 'sessions' => 2, 'visitors' => 1, 'pageviews' => 5, 'events' => 2, 'bounce_rate' => 0.0, 'avg_duration' => 1950, 'avg_engaged' => 32500],
		], $this->report->breakdown('visitor_type', $this->week()));
	}

	public function testTextThatDiffersByCaseOrAccentIsADifferentValue(): void
	{
		foreach (['/Pricing' => 'Cafe', '/pricing' => 'cafe', '/pricíng' => 'café'] as $path => $campaign) {
			$this->data->session(['visitor' => $campaign, 'started_at' => ReportData::at(self::T, 8), 'entry_path' => $path, 'campaign' => $campaign]);
		}
		$labels = fn (string $dimension, array $where = []): array => \array_column($this->report->breakdown($dimension, $this->week($where)), 'sessions', 'label');
		$this->assertSame(['/Pricing' => 1, '/pricing' => 1, '/pricíng' => 1], $labels('entry'));
		$this->assertSame(['Cafe' => 1, 'cafe' => 1, 'café' => 1], $labels('campaign'));
		$this->assertSame(['/pricing' => 1], $labels('entry', ['campaign' => 'cafe']));
	}

	/**
	 * @dataProvider labelOrders
	 * @param string $driver
	 * @param string $table
	 * @param string $column
	 * @param string $term
	 */
	public function testALabelOrdersByItsBytesOnEveryDriver(string $driver, string $table, string $column, string $term): void
	{
		$connection = new DriverConnection('sqlite::memory:');
		// The store creates no tables: the statements of another driver do not run on sqlite.
		$report = new OpenAnalyticsReport(new TAnalyticsStore($connection, 'analytics_', false));
		$connection->driver = $driver;
		$this->assertSame($term, $report->order($table, $column));
	}

	/**
	 * @return array<string, array{string, string, string, string}>
	 */
	public static function labelOrders(): array
	{
		return [
			'text on PostgreSQL names the C collation' => ['pgsql', 'session', 's.channel', 's.channel COLLATE "C" ASC'],
			'a column without an alias' => ['pgsql', 'session', 'country', 'country COLLATE "C" ASC'],
			'a fixed-length column' => ['pgsql', 'hit', 'h.visitor', 'h.visitor COLLATE "C" ASC'],
			'a number on PostgreSQL has no collation' => ['pgsql', 'session', 's.hour', 's.hour ASC'],
			'text on MySQL is in the binary collation of its table' => ['mysql', 'hit', 'h.path', 'h.path ASC'],
			'text on sqlite is binary' => ['sqlite', 'event', 'e.name', 'e.name ASC'],
		];
	}

	public function testBreakdownLabelsAndOrder(): void
	{
		$this->data->insertAll();
		$labels = fn (string $dimension): array => \array_column($this->report->breakdown($dimension, $this->week()), 'sessions', 'label');
		// The most sessions first, and equal counts by label.
		$this->assertSame(['Direct' => 2, 'Organic Search' => 2, 'Email' => 1, 'Organic Social' => 1], $labels('channel'));
		$this->assertSame(['(none)' => 2, 'organic' => 2, 'email' => 1, 'social' => 1], $labels('medium'));
		$this->assertSame(['/' => 4, '/guide' => 1, '/pricing' => 1], $labels('entry'));
		$this->assertSame(['/' => 4, '/guide#install' => 1, '/thanks' => 1], $labels('exit'));
		$this->assertSame(['' => 4, 'alice' => 2], $labels('user'));
		$this->assertSame([9 => 2, 0 => 1, 14 => 1, 20 => 1, 23 => 1], $labels('hour'));
		$this->assertSame(['' => 3, 'l.facebook.com' => 1, 'www.google.com' => 1, 'www.google.de' => 1], $labels('referrer'));
		$this->assertSame(['Chrome' => 3, 'Safari' => 2, 'Firefox' => 1], $labels('browser'));
		$this->assertSame(['Windows' => 2, 'Android' => 1, 'Linux' => 1, 'iOS' => 1, 'iPadOS' => 1], $labels('os'));
		$this->assertSame(['US' => 3, 'DE' => 1, 'FR' => 1, 'GB' => 1], $labels('country'));
		$this->assertSame(['' => 5, 'spring' => 1], $labels('campaign'));
	}

	public function testBreakdownByEverySessionDimension(): void
	{
		$this->data->insertAll();
		foreach (TAnalyticsReport::SESSION_DIMENSIONS as $dimension => $column) {
			$expected = [];
			foreach ($this->data->sessions as $id => $row) {
				if ($id <= 6) {
					$label = (string) $row[$column];
					$expected[$label] = ($expected[$label] ?? 0) + 1;
				}
			}
			$rows = $this->report->breakdown($dimension, $this->week());
			$found = \array_column($rows, 'sessions', 'label');
			\ksort($expected);
			\ksort($found);
			$this->assertSame($expected, $found, $dimension);
			$this->assertSame(
				['label', 'sessions', 'visitors', 'pageviews', 'events', 'bounce_rate', 'avg_duration', 'avg_engaged'],
				\array_keys($rows[0]),
				$dimension
			);
			$this->assertSame(9, \array_sum(\array_column($rows, 'pageviews')), $dimension);
			$this->assertSame(4, \array_sum(\array_column($rows, 'events')), $dimension);
		}
	}

	public function testSessionBreakdownWithDimensionValues(): void
	{
		$this->data->insertAll();
		$labels = fn (string $dimension, array $filter): array => \array_column($this->report->breakdown($dimension, $this->week($filter)), 'sessions', 'label');
		$this->assertSame(['google' => 1, 'newsletter' => 1], $labels('source', ['device' => 'desktop', 'user' => 'alice']));
		$this->assertSame(['facebook' => 1, 'google' => 1], $labels('source', ['event' => 'signup']));
		// The sessions that viewed the page.
		$this->assertSame(['desktop' => 2], $labels('device', ['path' => '/pricing']));
		$this->assertSame(['tablet' => 1], $labels('device', ['path' => '/guide#install']));
		$this->assertSame([], $labels('device', ['path' => '/nothing']));
	}

	// ---- breakdown: hits

	public function testBreakdownByPathAddsEntrancesExitsAndTheBounceRate(): void
	{
		$this->data->insertAll();
		$this->assertSame([
			// Engaged (10000 + 2000 + 8000 + 0) / 4; scroll (50 + 25) / 2 = 37.5; server (40 + 50 + 30 + 10) / 4 = 32.5.
			['label' => '/', 'pageviews' => 4, 'visitors' => 3, 'avg_engaged' => 5000, 'avg_scroll' => 38, 'avg_server_ms' => 33, 'entrances' => 4, 'exits' => 4, 'bounce_rate' => 0.5],
			['label' => '/pricing', 'pageviews' => 2, 'visitors' => 1, 'avg_engaged' => 16000, 'avg_scroll' => 88, 'avg_server_ms' => 70, 'entrances' => 1, 'exits' => 0, 'bounce_rate' => 0.0],
			['label' => '/guide', 'pageviews' => 1, 'visitors' => 1, 'avg_engaged' => 12000, 'avg_scroll' => 100, 'avg_server_ms' => 100, 'entrances' => 1, 'exits' => 0, 'bounce_rate' => 0.0],
			['label' => '/guide#install', 'pageviews' => 1, 'visitors' => 1, 'avg_engaged' => 0, 'avg_scroll' => 0, 'avg_server_ms' => 0, 'entrances' => 0, 'exits' => 1, 'bounce_rate' => 0.0],
			['label' => '/thanks', 'pageviews' => 1, 'visitors' => 1, 'avg_engaged' => 15000, 'avg_scroll' => 0, 'avg_server_ms' => 20, 'entrances' => 0, 'exits' => 1, 'bounce_rate' => 0.0],
		], $this->report->breakdown('path', $this->week()));
	}

	public function testBreakdownByPage(): void
	{
		$this->data->insertAll();
		$expected = [
			['label' => 'Home', 'pageviews' => 4, 'visitors' => 3, 'avg_engaged' => 5000, 'avg_scroll' => 38, 'avg_server_ms' => 33],
			// The virtual page view of the guide counts: engaged 12000 / 2, server 100 / 2, and one view that scrolled.
			['label' => 'Guide', 'pageviews' => 2, 'visitors' => 1, 'avg_engaged' => 6000, 'avg_scroll' => 100, 'avg_server_ms' => 50],
			['label' => 'Pricing', 'pageviews' => 2, 'visitors' => 1, 'avg_engaged' => 16000, 'avg_scroll' => 88, 'avg_server_ms' => 70],
			['label' => 'Thanks', 'pageviews' => 1, 'visitors' => 1, 'avg_engaged' => 15000, 'avg_scroll' => 0, 'avg_server_ms' => 20],
		];
		$this->assertSame($expected, $this->report->breakdown('page', $this->week()));
		$this->assertSame($expected, $this->report->breakdown('title', $this->week()));
	}

	public function testBreakdownByStatusCountsPageViewsOnly(): void
	{
		$this->data->insertAll();
		$this->assertSame([
			// Seven page views; the virtual one has no status of its own. Engaged 79000 / 7, scroll 350 / 5, server 380 / 7.
			['label' => '200', 'pageviews' => 7, 'visitors' => 3, 'avg_engaged' => 11286, 'avg_scroll' => 70, 'avg_server_ms' => 54],
			['label' => '404', 'pageviews' => 1, 'visitors' => 1, 'avg_engaged' => 0, 'avg_scroll' => 0, 'avg_server_ms' => 10],
		], $this->report->breakdown('status', $this->week()));
	}

	public function testBreakdownByTheHourOfAView(): void
	{
		$this->data->insertAll();
		$this->assertSame(
			[9 => 3, 14 => 2, 20 => 2, 0 => 1, 10 => 1],
			\array_column($this->report->breakdown('view_hour', $this->week()), 'pageviews', 'label')
		);
	}

	public function testBreakdownByTargetCountsPostbacksAndCallbacks(): void
	{
		$this->data->insertAll();
		$this->assertSame([
			['label' => 'ctl0$buy', 'pageviews' => 2, 'visitors' => 2, 'avg_engaged' => 0, 'avg_scroll' => 80, 'avg_server_ms' => 20],
			['label' => 'ctl0$search', 'pageviews' => 1, 'visitors' => 1, 'avg_engaged' => 0, 'avg_scroll' => 0, 'avg_server_ms' => 5],
		], $this->report->breakdown('target', $this->week()));
	}

	public function testHitBreakdownWithDimensionValues(): void
	{
		$this->data->insertAll();
		$this->assertSame([
			// The entrances and exits are those of the sessions of the filter.
			['label' => '/', 'pageviews' => 2, 'visitors' => 1, 'avg_engaged' => 9000, 'avg_scroll' => 50, 'avg_server_ms' => 35, 'entrances' => 2, 'exits' => 2, 'bounce_rate' => 0.5],
			['label' => '/pricing', 'pageviews' => 2, 'visitors' => 1, 'avg_engaged' => 16000, 'avg_scroll' => 88, 'avg_server_ms' => 70, 'entrances' => 1, 'exits' => 0, 'bounce_rate' => 0.0],
			['label' => '/thanks', 'pageviews' => 1, 'visitors' => 1, 'avg_engaged' => 15000, 'avg_scroll' => 0, 'avg_server_ms' => 20, 'entrances' => 0, 'exits' => 1, 'bounce_rate' => 0.0],
		], $this->report->breakdown('path', $this->week(['device' => 'desktop'])));

		$rows = $this->report->breakdown('path', $this->week(['event' => 'purchase']));
		$this->assertSame(['/' => 1, '/pricing' => 1, '/thanks' => 1], \array_column($rows, 'pageviews', 'label'));
		$this->assertSame(['/' => 1, '/pricing' => 0, '/thanks' => 0], \array_column($rows, 'entrances', 'label'));
		$this->assertSame(['/' => 0, '/pricing' => 0, '/thanks' => 1], \array_column($rows, 'exits', 'label'));

		$rows = $this->report->breakdown('path', $this->week(['path' => '/pricing']));
		$this->assertCount(1, $rows);
		$this->assertSame('/pricing', $rows[0]['label']);
		$this->assertSame(2, $rows[0]['pageviews']);
		$this->assertSame(1, $rows[0]['entrances']);

		$this->assertSame(['Home' => 2], \array_column($this->report->breakdown('page', $this->week(['device' => 'mobile'])), 'pageviews', 'label'));
	}

	// ---- breakdown: events

	public function testBreakdownByEvent(): void
	{
		$this->data->insertAll();
		$this->assertSame([
			['label' => 'signup', 'events' => 2, 'visitors' => 2, 'sessions' => 2, 'value' => 2.0],
			['label' => 'purchase', 'events' => 1, 'visitors' => 1, 'sessions' => 1, 'value' => 49.5],
			['label' => 'search', 'events' => 1, 'visitors' => 1, 'sessions' => 1, 'value' => 0.0],
		], $this->report->breakdown('event', $this->week()));
	}

	public function testBreakdownByTheOtherEventDimensions(): void
	{
		$this->data->insertAll();
		$labels = fn (string $dimension): array => \array_column($this->report->breakdown($dimension, $this->week()), 'events', 'label');
		$this->assertSame(['account' => 2, 'shop' => 1, 'site' => 1], $labels('event_category'));
		$this->assertSame(['' => 2, 'prado' => 1, 'pro' => 1], $labels('event_label'));
		$this->assertSame(['/' => 1, '/guide' => 1, '/pricing' => 1, '/thanks' => 1], $labels('event_path'));
	}

	public function testEventBreakdownCountsAVisitorAndASessionOnce(): void
	{
		$session = $this->data->session(['visitor' => 'N', 'started_at' => ReportData::at(self::T, 8)]);
		$other = $this->data->session(['visitor' => 'N', 'started_at' => ReportData::at(self::T, 20)]);
		$this->data->event($session, ReportData::at(self::T, 8, 1), 'play', ['value' => 0.1]);
		$this->data->event($session, ReportData::at(self::T, 8, 2), 'play', ['value' => 0.2]);
		$this->data->event($other, ReportData::at(self::T, 20, 1), 'play', ['value' => 1.23456]);
		$this->assertSame(
			// 0.1 + 0.2 + 1.23456 to four places.
			[['label' => 'play', 'events' => 3, 'visitors' => 1, 'sessions' => 2, 'value' => 1.5346]],
			$this->report->breakdown('event', $this->week())
		);
	}

	public function testEventBreakdownWithDimensionValues(): void
	{
		$this->data->insertAll();
		$labels = fn (array $filter): array => \array_column($this->report->breakdown('event', $this->week($filter)), 'events', 'label');
		$this->assertSame(['purchase' => 1, 'signup' => 1], $labels(['device' => 'desktop']));
		// The events on the page.
		$this->assertSame(['signup' => 1], $labels(['path' => '/pricing']));
		// The events of that name.
		$this->assertSame(['signup' => 2], $labels(['event' => 'signup']));
		$this->assertSame([], $labels(['device' => 'mobile', 'event' => 'signup']));
	}

	// ---- breakdown: limits

	public function testBreakdownOfAnUnknownDimensionIsRefused(): void
	{
		$this->data->insertAll();
		foreach (['nope', '', 'entry_path', 'name', 'Source', "source; DROP TABLE analytics_session"] as $dimension) {
			try {
				$this->report->breakdown($dimension, $this->week());
				$this->fail('The dimension ' . $dimension . ' is taken.');
			} catch (TInvalidDataValueException $e) {
				$this->assertSame('analytics_dimension_unknown', $e->getErrorCode());
				$this->assertStringContainsString("'" . $dimension . "' is no analytics dimension.", $e->getMessage());
			}
		}
	}

	public function testBreakdownTakesALimitAndAnOffset(): void
	{
		$this->data->insertAll();
		$all = \array_column($this->report->breakdown('path', $this->week()), 'label');
		$this->assertSame(['/', '/pricing', '/guide', '/guide#install', '/thanks'], $all);
		$page = fn (int $limit, int $offset): array => \array_column($this->report->breakdown('path', $this->week(), $limit, $offset), 'label');
		$this->assertSame(['/', '/pricing'], $page(2, 0));
		$this->assertSame(['/guide', '/guide#install'], $page(2, 2));
		$this->assertSame(['/thanks'], $page(2, 4));
		$this->assertSame([], $page(2, 5));
		// A limit under one is one, and an offset under zero is zero.
		$this->assertSame(['/'], $page(0, 0));
		$this->assertSame(['/'], $page(-5, 0));
		$this->assertSame(['/', '/pricing'], $page(2, -3));
		// A row of a later page has its entrances too.
		$this->assertSame(1, $this->report->breakdown('path', $this->week(), 1, 4)[0]['exits']);

		$this->assertSame(['(direct)'], \array_column($this->report->breakdown('source', $this->week(), 1), 'label'));
		$this->assertSame(['google', 'facebook'], \array_column($this->report->breakdown('source', $this->week(), 2, 1), 'label'));
		$this->assertSame(['purchase'], \array_column($this->report->breakdown('event', $this->week(), 1, 1), 'label'));
	}

	public function testBreakdownReturns25RowsUnlessToldAndNeverMoreThanTheLimit(): void
	{
		$this->assertSame(500, TAnalyticsReport::MAX_LIMIT);
		$session = $this->data->session(['visitor' => 'N', 'started_at' => ReportData::at(self::T, 8)]);
		$this->store->transaction(function () use ($session): void {
			for ($index = 0; $index < 510; $index++) {
				$this->data->event($session, ReportData::at(self::T, 8), \sprintf('event-%03d', $index));
			}
		});
		$this->assertCount(25, $this->report->breakdown('event', $this->week()));
		$this->assertCount(500, $this->report->breakdown('event', $this->week(), 500));
		$rows = $this->report->breakdown('event', $this->week(), 100000);
		$this->assertCount(500, $rows);
		$this->assertSame('event-000', $rows[0]['label']);
		$this->assertSame('event-499', $rows[499]['label']);
		$this->assertCount(10, $this->report->breakdown('event', $this->week(), 100000, 500));
	}

	// ---- realtime

	public function testRealtime(): void
	{
		$now = ReportData::at(self::T, 12);
		$a1 = $this->data->session(['visitor' => 'A', 'started_at' => $now - 900, 'last_at' => $now - 10, 'exit_path' => '/a', 'source' => 'google', 'device' => 'desktop']);
		$b = $this->data->session(['visitor' => 'B', 'started_at' => $now - 900, 'last_at' => $now - 300, 'exit_path' => '/b', 'source' => 'google', 'device' => 'mobile']);
		$this->data->session(['visitor' => 'C', 'started_at' => $now - 900, 'last_at' => $now - 301, 'exit_path' => '/c', 'source' => 'bing', 'device' => 'tablet']);
		$this->data->session(['visitor' => 'A', 'started_at' => $now - 200, 'last_at' => $now - 100, 'exit_path' => '/b', 'source' => '(direct)', 'device' => 'desktop']);

		$this->data->hit($a1, $now, '/a');
		$this->data->hit($a1, $now - 59, '/a');
		$this->data->hit($a1, $now - 60, '/a');
		$this->data->hit($a1, $now - 120, '/a#top', ['kind' => 3]);
		$this->data->hit($a1, $now - 299, '/a');
		// At the start of the series, which begins after it.
		$this->data->hit($a1, $now - 300, '/a');
		// Ahead of the clock.
		$this->data->hit($a1, $now + 30, '/a');
		// No page views.
		$this->data->hit($a1, $now - 5, '/a', ['kind' => 1]);
		$this->data->hit($a1, $now - 5, '/a', ['kind' => 2]);

		$this->data->event($a1, $now - 400, 'old');
		$this->data->event($a1, $now - 300, 'edge');
		$this->data->event($a1, $now - 10, 'first', ['label' => 'one', 'path' => '/a']);
		$this->data->event($b, $now - 10, 'second', ['label' => 'two', 'path' => '/b']);
		$this->data->event($a1, $now - 200, 'earlier');

		$this->assertSame([
			'visitors' => 2,
			'pageviews' => 5,
			// The oldest minute first: 299 seconds ago, none, 120 seconds ago, 60 seconds ago, and 59 seconds ago and now.
			'minutes' => [1, 0, 1, 1, 2],
			'pages' => [['label' => '/b', 'visitors' => 2], ['label' => '/a', 'visitors' => 1]],
			'sources' => [['label' => 'google', 'visitors' => 2], ['label' => '(direct)', 'visitors' => 1]],
			'devices' => [['label' => 'desktop', 'visitors' => 1], ['label' => 'mobile', 'visitors' => 1]],
			// The latest first, and of two at the same time the later one.
			'events' => [
				['at' => $now - 10, 'name' => 'second', 'label' => 'two', 'path' => '/b'],
				['at' => $now - 10, 'name' => 'first', 'label' => 'one', 'path' => '/a'],
				['at' => $now - 200, 'name' => 'earlier', 'label' => '', 'path' => '/'],
			],
		], $this->report->realtime($now, 5, 300));
	}

	public function testRealtimeTakes30MinutesAndFiveMinutesOfActivityUnlessTold(): void
	{
		$now = ReportData::at(self::T, 12);
		$session = $this->data->session(['visitor' => 'A', 'started_at' => $now - 3600, 'last_at' => $now - 300]);
		$this->data->session(['visitor' => 'B', 'started_at' => $now - 3600, 'last_at' => $now - 301]);
		$this->data->hit($session, $now - 1799, '/');
		$this->data->hit($session, $now - 1800, '/');
		$this->data->hit($session, $now, '/');
		$realtime = $this->report->realtime($now);
		$this->assertSame(1, $realtime['visitors']);
		$this->assertCount(30, $realtime['minutes']);
		$this->assertSame(1, $realtime['minutes'][0]);
		$this->assertSame(1, $realtime['minutes'][29]);
		$this->assertSame(2, $realtime['pageviews']);
		$this->assertSame(2, \array_sum($realtime['minutes']));
	}

	public function testTheRealtimeSeriesIsOneTo60Minutes(): void
	{
		$now = ReportData::at(self::T, 12);
		$session = $this->data->session(['visitor' => 'A', 'started_at' => $now - 7200, 'last_at' => $now]);
		$this->data->hit($session, $now, '/');
		$this->data->hit($session, $now - 59, '/');
		$this->data->hit($session, $now - 60, '/');
		$this->data->hit($session, $now - 3599, '/');
		$this->data->hit($session, $now - 3600, '/');
		$this->assertSame([2], $this->report->realtime($now, 1)['minutes']);
		$this->assertSame([2], $this->report->realtime($now, 0)['minutes']);
		$this->assertSame([2], $this->report->realtime($now, -10)['minutes']);
		$this->assertCount(60, $this->report->realtime($now, 60)['minutes']);
		$longest = $this->report->realtime($now, 1000);
		$this->assertCount(60, $longest['minutes']);
		$this->assertSame(4, $longest['pageviews']);
		$this->assertSame(1, $longest['minutes'][0]);
		$this->assertSame(1, $longest['minutes'][58]);
		$this->assertSame(2, $longest['minutes'][59]);
	}

	public function testRealtimeListsTenPagesAndTwentyEvents(): void
	{
		$now = ReportData::at(self::T, 12);
		for ($index = 0; $index < 12; $index++) {
			$session = $this->data->session(['visitor' => 'v' . $index, 'started_at' => $now - 60, 'last_at' => $now, 'exit_path' => \sprintf('/page-%02d', $index)]);
		}
		for ($index = 0; $index < 25; $index++) {
			$this->data->event($session, $now - 25 + $index, 'event-' . $index);
		}
		$realtime = $this->report->realtime($now);
		$this->assertSame(12, $realtime['visitors']);
		$this->assertCount(10, $realtime['pages']);
		$this->assertSame('/page-00', $realtime['pages'][0]['label']);
		$this->assertSame('/page-09', $realtime['pages'][9]['label']);
		$this->assertCount(20, $realtime['events']);
		$this->assertSame('event-24', $realtime['events'][0]['name']);
		$this->assertSame('event-5', $realtime['events'][19]['name']);
	}

	public function testRealtimeWithNobodyActive(): void
	{
		$this->data->insertAll();
		$this->assertSame(
			['visitors' => 0, 'pageviews' => 0, 'minutes' => [0, 0, 0], 'pages' => [], 'sources' => [], 'devices' => [], 'events' => []],
			$this->report->realtime(ReportData::at(self::T + 2, 12), 3)
		);
	}

	// ---- page

	public function testThePageReport(): void
	{
		$this->data->insertAll();
		$page = $this->report->page('/pricing', $this->week());
		$this->assertSame(['path', 'totals', 'series', 'sources', 'next', 'previous', 'events', 'scroll'], \array_keys($page));
		$this->assertSame('/pricing', $page['path']);
		$this->assertSame(
			['label' => '/pricing', 'pageviews' => 2, 'visitors' => 1, 'avg_engaged' => 16000, 'avg_scroll' => 88, 'avg_server_ms' => 70, 'entrances' => 1, 'exits' => 0, 'bounce_rate' => 0.0],
			$page['totals']
		);
		$this->assertSame($this->report->breakdown('path', $this->week())[1], $page['totals']);
		$this->assertSame([
			['day' => 20719, 'date' => '2026-09-23', 'pageviews' => 0],
			['day' => 20720, 'date' => '2026-09-24', 'pageviews' => 0],
			['day' => 20721, 'date' => '2026-09-25', 'pageviews' => 0],
			['day' => 20722, 'date' => '2026-09-26', 'pageviews' => 0],
			['day' => 20723, 'date' => '2026-09-27', 'pageviews' => 0],
			['day' => 20724, 'date' => '2026-09-28', 'pageviews' => 1],
			['day' => 20725, 'date' => '2026-09-29', 'pageviews' => 1],
		], $page['series']);
		// The sources of the sessions that enter on the page.
		$this->assertSame(
			[['label' => 'newsletter', 'sessions' => 1, 'visitors' => 1, 'pageviews' => 2, 'events' => 0, 'bounce_rate' => 0.0, 'avg_duration' => 300, 'avg_engaged' => 20000]],
			$page['sources']
		);
		$this->assertSame([['label' => '/', 'pageviews' => 1], ['label' => '/thanks', 'pageviews' => 1]], $page['next']);
		$this->assertSame([['label' => '/', 'pageviews' => 1]], $page['previous']);
		$this->assertSame([['label' => 'signup', 'events' => 1, 'visitors' => 1, 'sessions' => 1, 'value' => 1.0]], $page['events']);
		// Two page views scrolled: one to 100 percent and one to 75. The postback that scrolled to 80 is no page view.
		$this->assertSame(['views' => 2, '25' => 2, '50' => 2, '75' => 2, '100' => 1], $page['scroll']);
	}

	public function testThePageReportNeedsAPath(): void
	{
		$this->data->insertAll();
		$this->expectException(TInvalidDataValueException::class);
		$this->expectExceptionMessage('The page report needs the path of a page.');
		$this->report->page('', $this->week());
	}

	public function testANumberDimensionEqualsNoText(): void
	{
		$this->data->insertAll();
		foreach (['new', '1 OR 1=1', '1.0', '-1', '12345678901', "1\n"] as $text) {
			$this->assertSame(0, $this->report->summary($this->week(['visitor_type' => $text]))['sessions'], $text);
			$this->assertSame(0, $this->report->summary($this->week(['hour' => $text]))['sessions'], $text);
		}
		$this->assertSame(4, $this->report->summary($this->week(['visitor_type' => '01']))['sessions']);
	}

	public function testThePageReportOfTheHomePage(): void
	{
		$this->data->insertAll();
		$page = $this->report->page('/', $this->week());
		$this->assertSame(4, $page['totals']['pageviews']);
		$this->assertSame(4, $page['totals']['entrances']);
		$this->assertSame(0.5, $page['totals']['bounce_rate']);
		$this->assertSame([0, 0, 0, 1, 0, 1, 2], \array_column($page['series'], 'pageviews'));
		$this->assertSame(['(direct)' => 2, 'google' => 2], \array_column($page['sources'], 'sessions', 'label'));
		$this->assertSame([['label' => '/pricing', 'pageviews' => 1]], $page['next']);
		$this->assertSame([['label' => '/pricing', 'pageviews' => 1]], $page['previous']);
		$this->assertSame(['search' => 1], \array_column($page['events'], 'events', 'label'));
		// The page views that scrolled reached 50 and 25 percent.
		$this->assertSame(['views' => 2, '25' => 2, '50' => 1, '75' => 0, '100' => 0], $page['scroll']);
	}

	public function testThePageReportWithDimensionValues(): void
	{
		$this->data->insertAll();
		$page = $this->report->page('/', $this->week(['device' => 'mobile']));
		$this->assertSame(2, $page['totals']['pageviews']);
		$this->assertSame(2, $page['totals']['entrances']);
		$this->assertSame(2, $page['totals']['exits']);
		$this->assertSame(0.5, $page['totals']['bounce_rate']);
		$this->assertSame([0, 0, 0, 1, 0, 0, 1], \array_column($page['series'], 'pageviews'));
		$this->assertSame([], $page['next']);
		$this->assertSame(['views' => 1, '25' => 1, '50' => 0, '75' => 0, '100' => 0], $page['scroll']);
	}

	public function testThePageReportOfAPageNobodyViewed(): void
	{
		$this->data->insertAll();
		$page = $this->report->page('/nothing', $this->week());
		$this->assertSame('/nothing', $page['path']);
		$this->assertSame(
			['label' => '/nothing', 'pageviews' => 0, 'visitors' => 0, 'avg_engaged' => 0, 'avg_scroll' => 0, 'avg_server_ms' => 0, 'entrances' => 0, 'exits' => 0, 'bounce_rate' => 0.0],
			$page['totals']
		);
		$this->assertCount(7, $page['series']);
		$this->assertSame(0, \array_sum(\array_column($page['series'], 'pageviews')));
		$this->assertSame([], $page['sources']);
		$this->assertSame([], $page['next']);
		$this->assertSame([], $page['previous']);
		$this->assertSame([], $page['events']);
		$this->assertSame(['views' => 0, '25' => 0, '50' => 0, '75' => 0, '100' => 0], $page['scroll']);
	}

	public function testTheScrollDepthsCountAtTheirThresholds(): void
	{
		$session = $this->data->session(['visitor' => 'N', 'started_at' => ReportData::at(self::T, 8)]);
		foreach ([0, 1, 24, 25, 49, 50, 74, 75, 99, 100] as $index => $scroll) {
			$this->data->hit($session, ReportData::at(self::T, 8, $index), '/long', ['scroll' => $scroll]);
		}
		$this->assertSame(
			['views' => 9, '25' => 7, '50' => 5, '75' => 3, '100' => 1],
			$this->report->page('/long', $this->week())['scroll']
		);
	}

	// ---- flow

	public function testFlowReturnsThePagesViewedAfterAPageOrBeforeIt(): void
	{
		$this->data->insertAll();
		$this->assertSame([['label' => '/pricing', 'pageviews' => 1]], $this->report->flow('/', $this->week()));
		$this->assertSame([['label' => '/', 'pageviews' => 1], ['label' => '/thanks', 'pageviews' => 1]], $this->report->flow('/pricing', $this->week(), true));
		$this->assertSame([['label' => '/', 'pageviews' => 1]], $this->report->flow('/pricing', $this->week(), false));
		$this->assertSame([['label' => '/pricing', 'pageviews' => 1]], $this->report->flow('/thanks', $this->week(), false));
		// A virtual page view is a page view.
		$this->assertSame([['label' => '/guide#install', 'pageviews' => 1]], $this->report->flow('/guide', $this->week()));
		$this->assertSame([], $this->report->flow('/thanks', $this->week()));
		$this->assertSame([], $this->report->flow('/guide', $this->week(), false));
		$this->assertSame([], $this->report->flow('/nothing', $this->week()));
		// Over both weeks the move from the home page to the pricing page happens twice.
		$this->assertSame([['label' => '/pricing', 'pageviews' => 2]], $this->report->flow('/', new TAnalyticsFilter(self::T - 13, self::T)));
	}

	public function testFlowWithDimensionValues(): void
	{
		$this->data->insertAll();
		$this->assertSame([['label' => '/', 'pageviews' => 1]], $this->report->flow('/pricing', $this->week(['source' => 'newsletter'])));
		$this->assertSame([['label' => '/thanks', 'pageviews' => 1]], $this->report->flow('/pricing', $this->week(['event' => 'purchase'])));
		$this->assertSame([], $this->report->flow('/pricing', $this->week(['device' => 'mobile'])));
		// The moves of the sessions that viewed another page: only session 1 viewed the thanks page.
		$this->assertSame([['label' => '/pricing', 'pageviews' => 1]], $this->report->flow('/', $this->week(['path' => '/thanks'])));
		$this->assertSame([['label' => '/thanks', 'pageviews' => 1]], $this->report->flow('/pricing', $this->week(['path' => '/thanks'])));
		$this->assertSame([['label' => '/pricing', 'pageviews' => 1]], $this->report->flow('/thanks', $this->week(['path' => '/']), false));
		$this->assertSame([], $this->report->flow('/', $this->week(['path' => '/guide'])));
	}

	public function testAReloadOfAPageIsNoMoveToAnotherAndOtherHitsAreNoPageViews(): void
	{
		$session = $this->data->session(['visitor' => 'N', 'started_at' => ReportData::at(self::T, 8)]);
		$this->data->hit($session, ReportData::at(self::T, 8, 0), '/a');
		$this->data->hit($session, ReportData::at(self::T, 8, 1), '/a', ['prev_path' => '/a']);
		$this->data->hit($session, ReportData::at(self::T, 8, 2), '/b', ['prev_path' => '/a']);
		$this->data->hit($session, ReportData::at(self::T, 8, 3), '/c', ['prev_path' => '/a', 'kind' => 1]);
		$this->data->hit($session, ReportData::at(self::T, 8, 4), '/d', ['prev_path' => '/a', 'kind' => 2]);
		$this->data->hit($session, ReportData::at(self::T, 8, 5), '/e', ['prev_path' => '/a', 'kind' => 3]);
		$this->assertSame([['label' => '/b', 'pageviews' => 1], ['label' => '/e', 'pageviews' => 1]], $this->report->flow('/a', $this->week()));
		$this->assertSame([], $this->report->flow('/a', $this->week(), false));
		$this->assertSame([['label' => '/a', 'pageviews' => 1]], $this->report->flow('/b', $this->week(), false));
	}

	public function testFlowListsTheMostViewedFirstUpToItsLimit(): void
	{
		$session = $this->data->session(['visitor' => 'N', 'started_at' => ReportData::at(self::T, 8)]);
		$minute = 0;
		foreach (['/c' => 3, '/a' => 2, '/b' => 2, '/d' => 1] as $path => $views) {
			for ($view = 0; $view < $views; $view++) {
				$this->data->hit($session, ReportData::at(self::T, 8, $minute++), $path, ['prev_path' => '/start']);
			}
		}
		for ($index = 0; $index < 12; $index++) {
			$this->data->hit($session, ReportData::at(self::T, 9, $index), \sprintf('/more-%02d', $index), ['prev_path' => '/other']);
		}
		$this->assertSame(
			[['label' => '/c', 'pageviews' => 3], ['label' => '/a', 'pageviews' => 2], ['label' => '/b', 'pageviews' => 2], ['label' => '/d', 'pageviews' => 1]],
			$this->report->flow('/start', $this->week())
		);
		$this->assertSame(['/c', '/a'], \array_column($this->report->flow('/start', $this->week(), true, 2), 'label'));
		$this->assertSame(['/c'], \array_column($this->report->flow('/start', $this->week(), true, 0), 'label'));
		$this->assertCount(10, $this->report->flow('/other', $this->week()));
		$this->assertCount(12, $this->report->flow('/other', $this->week(), true, 100000));
	}

	// ---- funnel

	public function testFunnelCountsTheSessionsThatReachEachStepInOrder(): void
	{
		$this->data->insertAll();
		$this->assertSame([
			// Sessions 1, 2, 3 and 5 view the home page.
			['step' => '/', 'sessions' => 4, 'rate' => 1.0, 'drop' => 0.0],
			// Session 3 views the pricing page before the home page, so only session 1 goes on.
			['step' => '/pricing', 'sessions' => 1, 'rate' => 0.25, 'drop' => 0.75],
			['step' => '/thanks', 'sessions' => 1, 'rate' => 0.25, 'drop' => 0.0],
		], $this->report->funnel(['/', '/pricing', '/thanks'], $this->week()));
	}

	public function testAStepThatHappensBeforeTheStepBeforeItDoesNotCount(): void
	{
		$this->data->insertAll();
		$this->assertSame([
			['step' => '/pricing', 'sessions' => 2, 'rate' => 1.0, 'drop' => 0.0],
			// Session 1 views the home page two minutes before the pricing page; session 3 five minutes after.
			['step' => '/', 'sessions' => 1, 'rate' => 0.5, 'drop' => 0.5],
		], $this->report->funnel(['/pricing', '/'], $this->week()));
	}

	public function testAStepIsAnEventByItsName(): void
	{
		$this->data->insertAll();
		$this->assertSame([
			['step' => '/', 'sessions' => 4, 'rate' => 1.0, 'drop' => 0.0],
			['step' => 'event:signup', 'sessions' => 1, 'rate' => 0.25, 'drop' => 0.75],
		], $this->report->funnel(['/', 'event:signup'], $this->week()));
		$this->assertSame([
			['step' => 'event:signup', 'sessions' => 2, 'rate' => 1.0, 'drop' => 0.0],
			['step' => '/thanks', 'sessions' => 1, 'rate' => 0.5, 'drop' => 0.5],
			['step' => 'event:purchase', 'sessions' => 1, 'rate' => 0.5, 'drop' => 0.0],
		], $this->report->funnel(['event:signup', '/thanks', 'event:purchase'], $this->week()));
	}

	public function testAStepAtTheSameTimeAsTheStepBeforeCounts(): void
	{
		$this->data->insertAll();
		// The purchase is raised in the second the thanks page is viewed.
		$this->assertSame([1, 1], \array_column($this->report->funnel(['/thanks', 'event:purchase'], $this->week()), 'sessions'));
		$this->assertSame([1, 1], \array_column($this->report->funnel(['event:purchase', '/thanks'], $this->week()), 'sessions'));
		$this->assertSame([4, 4, 4], \array_column($this->report->funnel(['/', '/', '/'], $this->week()), 'sessions'));
	}

	public function testAStepWithAStarMatchesAnyText(): void
	{
		$this->data->insertAll();
		$sessions = fn (array $steps): array => \array_column($this->report->funnel($steps, $this->week()), 'sessions');
		$this->assertSame([1], $sessions(['/guide*']));
		$this->assertSame([5], $sessions(['/*']));
		$this->assertSame([5], $sessions(['*']));
		$this->assertSame([2], $sessions(['*ing']));
		$this->assertSame([2], $sessions(['/p*g']));
		$this->assertSame([1], $sessions(['*#*']));
		$this->assertSame([0], $sessions(['/guide/*']));
		// From the home page on to a page with an i in its path: session 3 views the pricing page before the home page.
		$this->assertSame([4, 1], $sessions(['/', '/*i*']));
	}

	public function testOnlyAStarIsAWildcardInAStep(): void
	{
		foreach (['/a_b/x', '/aXb/x', '/100%/x', '/100x/x', '/a!b', '/a!!b', '/[a]'] as $index => $path) {
			$session = $this->data->session(['visitor' => 'v' . $index, 'started_at' => ReportData::at(self::T, 8)]);
			$this->data->hit($session, ReportData::at(self::T, 8, $index), $path);
		}
		$sessions = fn (string $step): int => $this->report->funnel([$step], $this->week())[0]['sessions'];
		$this->assertSame(1, $sessions('/a_b*'));
		$this->assertSame(2, $sessions('/a*b/x'));
		$this->assertSame(1, $sessions('/100%*'));
		$this->assertSame(2, $sessions('/100*'));
		$this->assertSame(1, $sessions('/a!b*'));
		$this->assertSame(2, $sessions('/a!*'));
		$this->assertSame(1, $sessions('/a!!*'));
		$this->assertSame(1, $sessions('/[a]*'));
		// Without a star a step is the whole path.
		$this->assertSame(1, $sessions('/a_b/x'));
		$this->assertSame(0, $sessions('/a_b'));
		$this->assertSame(0, $sessions('/a%'));
		$this->assertSame(0, $sessions('%'));
		$this->assertSame(0, $sessions('_'));
		$this->assertSame(7, $sessions('*'));
	}

	public function testAFunnelCountsPageViewsAndNoOtherHits(): void
	{
		$this->data->insertAll();
		// Session 6 has a postback on the home page and no page view; session 1 a postback on the pricing page.
		$this->assertSame(4, $this->report->funnel(['/'], $this->week())[0]['sessions']);
		$this->assertSame([2, 1], \array_column($this->report->funnel(['/pricing', '/thanks'], $this->week()), 'sessions'));
	}

	public function testAFunnelWhoseFirstStepNobodyReaches(): void
	{
		$this->data->insertAll();
		$this->assertSame([
			['step' => '/nothing', 'sessions' => 0, 'rate' => 0.0, 'drop' => 0.0],
			['step' => '/', 'sessions' => 0, 'rate' => 0.0, 'drop' => 0.0],
			['step' => 'event:nothing', 'sessions' => 0, 'rate' => 0.0, 'drop' => 0.0],
		], $this->report->funnel(['/nothing', '/', 'event:nothing'], $this->week()));
	}

	public function testAFunnelWithDimensionValues(): void
	{
		$this->data->insertAll();
		$sessions = fn (array $steps, array $filter): array => \array_column($this->report->funnel($steps, $this->week($filter)), 'sessions');
		$this->assertSame([2, 0], $sessions(['/', '/pricing'], ['device' => 'mobile']));
		$this->assertSame([2, 1], $sessions(['/', '/pricing'], ['device' => 'desktop']));
		$this->assertSame([1, 1], $sessions(['/', 'event:purchase'], ['event' => 'purchase']));
	}

	public function testThePathAndEventOfAFilterSelectTheSessionsOfAFunnel(): void
	{
		$this->data->insertAll();
		$sessions = fn (array $steps, array $filter): array => \array_column($this->report->funnel($steps, $this->week($filter)), 'sessions');
		// Of the two sessions that raised a signup, one goes on to a purchase.
		$this->assertSame([2, 1], $sessions(['event:signup', 'event:purchase'], ['event' => 'signup']));
		$this->assertSame([1, 1, 1], $sessions(['/', '/pricing', 'event:purchase'], ['event' => 'signup']));
		// Sessions 1 and 3 viewed the pricing page; both view the home page, and session 1 goes on.
		$this->assertSame([2, 1, 1], $sessions(['/', '/pricing', '/thanks'], ['path' => '/pricing']));
		$this->assertSame([1, 1], $sessions(['/', 'event:purchase'], ['path' => '/thanks']));
		// Session 4 alone viewed the guide and raised a signup.
		$this->assertSame([1, 0], $sessions(['/guide', 'event:purchase'], ['path' => '/guide', 'event' => 'signup']));
		$this->assertSame([0, 0], $sessions(['/', 'event:signup'], ['path' => '/guide', 'event' => 'signup']));
		$this->assertSame([0, 0], $sessions(['/', '/pricing'], ['path' => '/nothing']));
	}

	public function testAFunnelTrimsItsStepsAndLeavesOutThoseThatAreEmptyOrNoText(): void
	{
		$this->data->insertAll();
		$funnel = $this->report->funnel(['first' => '  /  ', '', '   ', null, 7, ['/thanks'], "\t/pricing\n", 'event:purchase'], $this->week());
		$this->assertSame(['/', '/pricing', 'event:purchase'], \array_column($funnel, 'step'));
		$this->assertSame([4, 1, 1], \array_column($funnel, 'sessions'));
		$this->assertSame([0, 1, 2], \array_keys($funnel));
	}

	public function testAFunnelHasOneToTwelveSteps(): void
	{
		$this->assertSame(12, TAnalyticsReport::MAX_STEPS);
		$this->data->insertAll();
		$this->assertCount(1, $this->report->funnel(['/'], $this->week()));
		$this->assertCount(12, $this->report->funnel(\array_fill(0, 12, '/'), $this->week()));
		// Thirteen given, of which one is empty.
		$this->assertCount(12, $this->report->funnel(\array_merge(\array_fill(0, 12, '/'), ['']), $this->week()));
		foreach ([[13, \array_fill(0, 13, '/')], [0, []], [0, ['', '  ', null]]] as [$count, $steps]) {
			try {
				$this->report->funnel($steps, $this->week());
				$this->fail('A funnel of ' . $count . ' steps is taken.');
			} catch (TInvalidDataValueException $e) {
				$this->assertSame('analytics_funnel_invalid', $e->getErrorCode());
				$this->assertStringContainsString('A funnel has 1 to 12 steps; ' . $count . ' were given.', $e->getMessage());
			}
		}
	}

	// ---- goals

	public function testGoalsCountTheSessionsAndVisitorsThatCompleteEach(): void
	{
		$this->data->insertAll();
		$this->assertSame([
			['goal' => 'Purchase', 'match' => 'event:purchase', 'conversions' => 1, 'visitors' => 1, 'rate' => 0.1667],
			// Two sessions of one visitor view the pricing page; the postback on it is no page view.
			['goal' => 'Pricing', 'match' => '/pricing', 'conversions' => 2, 'visitors' => 1, 'rate' => 0.3333],
			['goal' => 'Guide', 'match' => '/guide*', 'conversions' => 1, 'visitors' => 1, 'rate' => 0.1667],
			['goal' => 'Signup', 'match' => 'event:signup', 'conversions' => 2, 'visitors' => 2, 'rate' => 0.3333],
			['goal' => 'Any page', 'match' => '/*', 'conversions' => 5, 'visitors' => 4, 'rate' => 0.8333],
			['goal' => 'Nothing', 'match' => '/nothing', 'conversions' => 0, 'visitors' => 0, 'rate' => 0.0],
			['goal' => '7', 'match' => 'event:nothing', 'conversions' => 0, 'visitors' => 0, 'rate' => 0.0],
		], $this->report->goals([
			'Purchase' => 'event:purchase',
			'Pricing' => '/pricing',
			'Guide' => '  /guide*  ',
			'Blank' => '   ',
			'Empty' => '',
			'Signup' => 'event:signup',
			'Any page' => '/*',
			'Nothing' => '/nothing',
			7 => 'event:nothing',
		], $this->week()));
	}

	public function testGoalsWithDimensionValues(): void
	{
		$this->data->insertAll();
		$goals = ['Pricing' => '/pricing', 'Signup' => 'event:signup', 'Home' => '/'];
		$this->assertSame([
			// Of the three sessions on a desktop.
			['goal' => 'Pricing', 'match' => '/pricing', 'conversions' => 2, 'visitors' => 1, 'rate' => 0.6667],
			['goal' => 'Signup', 'match' => 'event:signup', 'conversions' => 1, 'visitors' => 1, 'rate' => 0.3333],
			['goal' => 'Home', 'match' => '/', 'conversions' => 2, 'visitors' => 1, 'rate' => 0.6667],
		], $this->report->goals($goals, $this->week(['device' => 'desktop'])));
	}

	public function testThePathAndEventOfAFilterSelectTheSessionsOfGoals(): void
	{
		$this->data->insertAll();
		$goals = ['Pricing' => '/pricing', 'Signup' => 'event:signup', 'Home' => '/', 'Purchase' => 'event:purchase'];
		// Sessions 1 and 4 raised a signup.
		$this->assertSame(
			['Pricing' => 0.5, 'Signup' => 1.0, 'Home' => 0.5, 'Purchase' => 0.5],
			\array_column($this->report->goals($goals, $this->week(['event' => 'signup'])), 'rate', 'goal')
		);
		// Sessions 1 and 3 viewed the pricing page.
		$this->assertSame(
			['Pricing' => 2, 'Signup' => 1, 'Home' => 2, 'Purchase' => 1],
			\array_column($this->report->goals($goals, $this->week(['path' => '/pricing'])), 'conversions', 'goal')
		);
		$this->assertSame(
			['Pricing' => 1, 'Signup' => 1, 'Home' => 1, 'Purchase' => 1],
			\array_column($this->report->goals($goals, $this->week(['path' => '/pricing', 'event' => 'purchase', 'device' => 'desktop'])), 'visitors', 'goal')
		);
	}

	public function testGoalsWithNoSessionsAndNoGoals(): void
	{
		$this->data->insertAll();
		$this->assertSame(
			[['goal' => 'Home', 'match' => '/', 'conversions' => 0, 'visitors' => 0, 'rate' => 0.0]],
			$this->report->goals(['Home' => '/'], new TAnalyticsFilter(self::T + 1, self::T + 2))
		);
		$this->assertSame([], $this->report->goals([], $this->week()));
		$this->assertSame([], $this->report->goals(['Blank' => ' '], $this->week()));
	}

	// ---- retention

	public function testRetentionFollowsTheNewVisitorsOfEachWeek(): void
	{
		$first = 20700;
		$session = fn (string $visitor, int $day, int $new, string $device = 'desktop'): int => $this->data->session(
			['visitor' => $visitor, 'started_at' => ReportData::at($day, 12), 'is_new' => $new, 'device' => $device]
		);
		// A is new in the first week and returns in the second and the third.
		$session('A', $first + 1, 1);
		$session('A', $first + 8, 0, 'mobile');
		$session('A', $first + 14, 0);
		// B is new on the last day of the first week, twice that day, and does not return.
		$session('B', $first + 6, 1);
		$session('B', $first + 6, 0);
		// C is new on the first day of the second week and returns in the third.
		$session('C', $first + 7, 1);
		$session('C', $first + 14, 0);
		// D is no new visitor, and E was new before the range.
		$session('D', $first + 3, 0);
		$session('E', $first - 1, 1);
		$session('E', $first + 2, 0);
		// F is new after the range.
		$session('F', $first + 15, 1);

		// Fifteen days are three weeks, the last of one day.
		$filter = new TAnalyticsFilter($first, $first + 14);
		$this->assertSame([
			['week' => 0, 'date' => '2026-09-04', 'visitors' => 2, 'returned' => [2, 1, 1], 'rates' => [1.0, 0.5, 0.5]],
			['week' => 1, 'date' => '2026-09-11', 'visitors' => 1, 'returned' => [1, 1], 'rates' => [1.0, 1.0]],
			['week' => 2, 'date' => '2026-09-18', 'visitors' => 0, 'returned' => [0], 'rates' => [0.0]],
		], $this->report->retention($filter));

		// On a desktop A does not return in the second week.
		$this->assertSame([
			['week' => 0, 'date' => '2026-09-04', 'visitors' => 2, 'returned' => [2, 0, 1], 'rates' => [1.0, 0.0, 0.5]],
			['week' => 1, 'date' => '2026-09-11', 'visitors' => 1, 'returned' => [1, 1], 'rates' => [1.0, 1.0]],
			['week' => 2, 'date' => '2026-09-18', 'visitors' => 0, 'returned' => [0], 'rates' => [0.0]],
		], $this->report->retention($filter->with('device', 'desktop')));
	}

	/**
	 * @return array<string, array{int, int}> the days of the range, its weeks
	 */
	public static function provideWeeks(): array
	{
		return ['one day' => [1, 1], 'seven days' => [7, 1], 'eight days' => [8, 2], '14 days' => [14, 2], '28 days' => [28, 4], '90 days' => [90, 13]];
	}

	#[DataProvider('provideWeeks')]
	public function testAWeekOfRetentionIsSevenDaysCountedFromTheFirstDayOfTheRange(int $days, int $weeks): void
	{
		$this->data->insertAll();
		$filter = TAnalyticsFilter::fromRange($days . 'd', self::T);
		$retention = $this->report->retention($filter);
		$this->assertCount($weeks, $retention);
		foreach ($retention as $week => $row) {
			$this->assertSame($week, $row['week']);
			$this->assertSame(TAnalyticsFilter::dateOf($filter->getFrom() + 7 * $week), $row['date']);
			$this->assertCount($weeks - $week, $row['returned']);
			$this->assertCount($weeks - $week, $row['rates']);
			// Every new visitor of a week has a session in it.
			$this->assertSame($row['visitors'], $row['returned'][0]);
		}
	}

	public function testRetentionOfTheDataSet(): void
	{
		$this->data->insertAll();
		// Two weeks: A and F are new in the first, and A returns in the second, where B, C, D and E are new.
		$this->assertSame([
			['week' => 0, 'date' => '2026-09-16', 'visitors' => 2, 'returned' => [2, 1], 'rates' => [1.0, 0.5]],
			['week' => 1, 'date' => '2026-09-23', 'visitors' => 4, 'returned' => [4], 'rates' => [1.0]],
		], $this->report->retention(new TAnalyticsFilter(self::T - 13, self::T)));
	}

	// ---- vitals

	public function testVitalsArePercentilesByTheNearestRank(): void
	{
		$this->data->insertAll();
		$this->assertSame([
			// 2000, 2500, 3000, 4000, 5000: ranks 3, 4 and 5; two of five are good.
			'lcp' => ['samples' => 5, 'p50' => 3000, 'p75' => 4000, 'p90' => 5000, 'rating' => 'needs-improvement', 'good' => 0.4],
			// 150, 200, 300: ranks 2, 3 and 3.
			'inp' => ['samples' => 3, 'p50' => 200, 'p75' => 300, 'p90' => 300, 'rating' => 'needs-improvement', 'good' => 0.6667],
			'cls' => ['samples' => 3, 'p50' => 100, 'p75' => 120, 'p90' => 120, 'rating' => 'needs-improvement', 'good' => 0.6667],
			'fcp' => ['samples' => 3, 'p50' => 1800, 'p75' => 2000, 'p90' => 2000, 'rating' => 'needs-improvement', 'good' => 0.6667],
			'ttfb' => ['samples' => 3, 'p50' => 800, 'p75' => 900, 'p90' => 900, 'rating' => 'needs-improvement', 'good' => 0.6667],
		], $this->report->vitals($this->week()));
	}

	public function testVitalsOfOnePageAndOfSessionsWithADimensionValue(): void
	{
		$this->data->insertAll();
		$home = $this->report->vitals($this->week(['path' => '/']));
		$this->assertSame(['samples' => 2, 'p50' => 2000, 'p75' => 2500, 'p90' => 2500, 'rating' => 'good', 'good' => 1.0], $home['lcp']);
		$this->assertSame(['samples' => 2, 'p50' => 150, 'p75' => 200, 'p90' => 200, 'rating' => 'good', 'good' => 1.0], $home['inp']);
		$mobile = $this->report->vitals($this->week(['device' => 'mobile']));
		$this->assertSame(['samples' => 1, 'p50' => 2500, 'p75' => 2500, 'p90' => 2500, 'rating' => 'good', 'good' => 1.0], $mobile['lcp']);
		$purchase = $this->report->vitals($this->week(['event' => 'purchase']));
		$this->assertSame(['samples' => 3, 'p50' => 3000, 'p75' => 5000, 'p90' => 5000, 'rating' => 'poor', 'good' => 0.3333], $purchase['lcp']);
		$yesterday = $this->report->vitals(TAnalyticsFilter::fromRange('yesterday', self::T));
		$this->assertSame(['samples' => 1, 'p50' => 4000, 'p75' => 4000, 'p90' => 4000, 'rating' => 'needs-improvement', 'good' => 0.0], $yesterday['lcp']);
	}

	public function testVitalsWithoutValues(): void
	{
		$session = $this->data->session(['visitor' => 'N', 'started_at' => ReportData::at(self::T, 8)]);
		$this->data->hit($session, ReportData::at(self::T, 8), '/');
		$empty = ['samples' => 0, 'p50' => null, 'p75' => null, 'p90' => null, 'rating' => '', 'good' => 0.0];
		$this->assertSame(
			['lcp' => $empty, 'inp' => $empty, 'cls' => $empty, 'fcp' => $empty, 'ttfb' => $empty],
			$this->report->vitals($this->week())
		);
	}

	/**
	 * @return array<string, array{string, int, string, float}> vital, its one value, the rating, the share of good values
	 */
	public static function provideRatings(): array
	{
		$cases = [];
		foreach (['lcp' => [2500, 4000], 'inp' => [200, 500], 'cls' => [100, 250], 'fcp' => [1800, 3000], 'ttfb' => [800, 1800]] as $vital => [$good, $poor]) {
			$cases[$vital . ' of zero'] = [$vital, 0, 'good', 1.0];
			$cases[$vital . ' at the greatest good value'] = [$vital, $good, 'good', 1.0];
			$cases[$vital . ' just over the greatest good value'] = [$vital, $good + 1, 'needs-improvement', 0.0];
			$cases[$vital . ' at the greatest value that needs improvement'] = [$vital, $poor, 'needs-improvement', 0.0];
			$cases[$vital . ' just over it'] = [$vital, $poor + 1, 'poor', 0.0];
		}
		return $cases;
	}

	#[DataProvider('provideRatings')]
	public function testAVitalIsRatedByItsThresholds(string $vital, int $value, string $rating, float $good): void
	{
		$session = $this->data->session(['visitor' => 'N', 'started_at' => ReportData::at(self::T, 8)]);
		$this->data->hit($session, ReportData::at(self::T, 8), '/', [$vital => $value]);
		$vitals = $this->report->vitals($this->week());
		$this->assertSame(['samples' => 1, 'p50' => $value, 'p75' => $value, 'p90' => $value, 'rating' => $rating, 'good' => $good], $vitals[$vital]);
		foreach (\array_diff(\array_keys($vitals), [$vital]) as $other) {
			$this->assertSame(0, $vitals[$other]['samples'], $other);
		}
	}

	/**
	 * @return array<string, array{int, int, int, int}> the count of the values 1 to n, and their 50th, 75th and 90th percentile
	 */
	public static function providePercentiles(): array
	{
		return [
			'one value' => [1, 1, 1, 1],
			'two values' => [2, 1, 2, 2],
			'three values' => [3, 2, 3, 3],
			'four values' => [4, 2, 3, 4],
			'ten values' => [10, 5, 8, 9],
			'eleven values' => [11, 6, 9, 10],
			'twenty values' => [20, 10, 15, 18],
			'a hundred values' => [100, 50, 75, 90],
			'a hundred and one values' => [101, 51, 76, 91],
			'a hundred and ten values' => [110, 55, 83, 99],
		];
	}

	#[DataProvider('providePercentiles')]
	public function testThePercentileOfTheValuesOneToN(int $count, int $p50, int $p75, int $p90): void
	{
		$session = $this->data->session(['visitor' => 'N', 'started_at' => ReportData::at(self::T, 8)]);
		$this->store->transaction(function () use ($session, $count): void {
			// Written in no order: the report sorts them.
			$values = \range(1, $count);
			$even = \array_filter($values, fn (int $value): bool => $value % 2 === 0);
			foreach (\array_merge($even, \array_diff($values, $even)) as $value) {
				$this->data->hit($session, ReportData::at(self::T, 8) + $value, '/', ['inp' => $value]);
			}
		});
		$inp = $this->report->vitals($this->week())['inp'];
		$this->assertSame([$count, $p50, $p75, $p90], [$inp['samples'], $inp['p50'], $inp['p75'], $inp['p90']]);
	}

	public function testVitalsReadTheLatestTenThousandValues(): void
	{
		$session = $this->data->session(['visitor' => 'N', 'started_at' => ReportData::at(self::T, 8)]);
		// The first hit is the oldest, and the only one that is poor.
		$this->data->hit($session, ReportData::at(self::T, 8), '/', ['inp' => 9000]);
		// Ten thousand rows from four lists of the ten digits, which every driver can run.
		$digits = '(SELECT 0 AS d UNION ALL SELECT 1 UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4'
			. ' UNION ALL SELECT 5 UNION ALL SELECT 6 UNION ALL SELECT 7 UNION ALL SELECT 8 UNION ALL SELECT 9)';
		$this->store->getConnection()->createCommand(
			'INSERT INTO analytics_hit (hit_key, session_id, visitor, at, day, hour, kind, path, page, title, prev_path, method, target, parameter, inp)'
			. ' SELECT CAST(100000 + a.d + 10 * b.d + 100 * c.d + 1000 * e.d AS CHAR(32)), ' . $session . ", 'N', " . ReportData::at(self::T, 9) . ', ' . self::T
			. ", 9, 0, '/', '', '', '', 'GET', '', '', 100 FROM " . $digits . ' a, ' . $digits . ' b, ' . $digits . ' c, ' . $digits . ' e'
		)->execute();
		$this->assertSame(10001, $this->store->count('hit'));
		$inp = $this->report->vitals($this->week())['inp'];
		$this->assertSame(['samples' => 10000, 'p50' => 100, 'p75' => 100, 'p90' => 100, 'rating' => 'good', 'good' => 1.0], $inp);
	}

	// ---- heat

	public function testHeatReturnsTheCellsOfAPageTheFullestFirst(): void
	{
		$this->heatCells();
		$this->assertSame([
			'path' => '/',
			'kind' => TAnalyticsHeatKind::Click,
			// Of every width and both days of the range.
			'total' => 15,
			'max' => 12,
			'views' => 2,
			'cells' => [
				['s' => '#buy', 'x' => 3, 'y' => 4, 'n' => 12],
				['s' => '', 'x' => 10, 'y' => 20, 'n' => 3],
			],
		], $this->report->heat('/', $this->week()));
	}

	public function testHeatOfOneKind(): void
	{
		$this->heatCells();
		$this->assertSame($this->report->heat('/', $this->week()), $this->report->heat('/', $this->week(), TAnalyticsHeatKind::Click));
		$move = $this->report->heat('/', $this->week(), TAnalyticsHeatKind::Move);
		$this->assertSame(TAnalyticsHeatKind::Move, $move['kind']);
		$this->assertSame([['s' => '', 'x' => 1, 'y' => 1, 'n' => 9]], $move['cells']);
		$this->assertSame(9, $move['total']);
		$this->assertSame(9, $move['max']);
		$this->assertSame(2, $move['views']);
		$scroll = $this->report->heat('/', $this->week(), TAnalyticsHeatKind::Scroll);
		$this->assertSame([['s' => '', 'x' => 0, 'y' => 5, 'n' => 6], ['s' => '', 'x' => 0, 'y' => 9, 'n' => 2]], $scroll['cells']);
		$this->assertSame(8, $scroll['total']);
		$this->assertSame(6, $scroll['max']);
		$this->assertSame([], $this->report->heat('/', $this->week(), 99)['cells']);
	}

	public function testHeatOfOneWidthOfViewport(): void
	{
		$this->heatCells();
		$wide = $this->report->heat('/', $this->week(), TAnalyticsHeatKind::Click, 0);
		$this->assertSame([['s' => '#buy', 'x' => 3, 'y' => 4, 'n' => 11], ['s' => '', 'x' => 10, 'y' => 20, 'n' => 3]], $wide['cells']);
		$this->assertSame(14, $wide['total']);
		$this->assertSame(11, $wide['max']);
		$narrow = $this->report->heat('/', $this->week(), TAnalyticsHeatKind::Click, 2);
		$this->assertSame([['s' => '#buy', 'x' => 3, 'y' => 4, 'n' => 1]], $narrow['cells']);
		$medium = $this->report->heat('/', $this->week(), TAnalyticsHeatKind::Click, 1);
		$this->assertSame(['path' => '/', 'kind' => 1, 'total' => 0, 'max' => 0, 'views' => 2, 'cells' => []], $medium);
	}

	public function testHeatOfTheDaysOfTheRange(): void
	{
		$this->heatCells();
		$today = $this->report->heat('/', TAnalyticsFilter::fromRange('today', self::T));
		$this->assertSame([['s' => '#buy', 'x' => 3, 'y' => 4, 'n' => 8], ['s' => '', 'x' => 10, 'y' => 20, 'n' => 3]], $today['cells']);
		$this->assertSame(1, $today['views']);
		$yesterday = $this->report->heat('/', TAnalyticsFilter::fromRange('yesterday', self::T));
		$this->assertSame([['s' => '#buy', 'x' => 3, 'y' => 4, 'n' => 4]], $yesterday['cells']);
		$this->assertSame(1, $yesterday['views']);
		$longer = $this->report->heat('/', TAnalyticsFilter::fromRange('28d', self::T));
		$this->assertSame(112, $longer['cells'][0]['n']);
		$this->assertSame(3, $longer['views']);
		$before = $this->report->heat('/', new TAnalyticsFilter(self::T - 30, self::T - 20));
		$this->assertSame(['path' => '/', 'kind' => 1, 'total' => 0, 'max' => 0, 'views' => 0, 'cells' => []], $before);
	}

	public function testHeatOfAnotherPage(): void
	{
		$this->heatCells();
		$other = $this->report->heat('/x', $this->week());
		$this->assertSame(['path' => '/x', 'kind' => 1, 'total' => 50, 'max' => 50, 'views' => 0, 'cells' => [['s' => 'main', 'x' => 3, 'y' => 4, 'n' => 50]]], $other);
		$this->assertSame(['path' => '/nothing', 'kind' => 1, 'total' => 0, 'max' => 0, 'views' => 0, 'cells' => []], $this->report->heat('/nothing', $this->week()));
	}

	public function testHeatTakesALimitOfCells(): void
	{
		$this->heatCells();
		$one = $this->report->heat('/', $this->week(), TAnalyticsHeatKind::Click, null, 1);
		// The sum and the greatest count are those of the cells that are returned.
		$this->assertSame([['s' => '#buy', 'x' => 3, 'y' => 4, 'n' => 12]], $one['cells']);
		$this->assertSame(12, $one['total']);
		$this->assertSame(12, $one['max']);
		$this->assertCount(1, $this->report->heat('/', $this->week(), TAnalyticsHeatKind::Click, null, 0)['cells']);
		$this->assertCount(1, $this->report->heat('/', $this->week(), TAnalyticsHeatKind::Click, null, -4)['cells']);
		$this->assertCount(2, $this->report->heat('/', $this->week(), TAnalyticsHeatKind::Click, null, 2)['cells']);
		$this->assertCount(2, $this->report->heat('/', $this->week(), TAnalyticsHeatKind::Click, null, \PHP_INT_MAX)['cells']);
	}

	public function testTheDimensionValuesOfTheFilterDoNotApplyToHeat(): void
	{
		$this->heatCells();
		$all = $this->report->heat('/', $this->week());
		$this->assertSame($all, $this->report->heat('/', $this->week(['device' => 'tv', 'event' => 'nothing'])));
		// A cell is a count with no session, so even a dimension no report knows is not looked at.
		$this->assertSame($all, $this->report->heat('/', $this->week(['nope' => 'x'])));
	}

	/**
	 * Adds heat-map cells of two pages over three days, and page views of the home page.
	 */
	private function heatCells(): void
	{
		$t = self::T;
		$this->store->addHeat('/', $t, TAnalyticsHeatKind::Click, 0, '#buy', 3, 4, 5);
		$this->store->addHeat('/', $t, TAnalyticsHeatKind::Click, 0, '#buy', 3, 4, 2);
		$this->store->addHeat('/', $t, TAnalyticsHeatKind::Click, 2, '#buy', 3, 4);
		$this->store->addHeat('/', $t, TAnalyticsHeatKind::Click, 0, '', 10, 20, 3);
		$this->store->addHeat('/', $t - 1, TAnalyticsHeatKind::Click, 0, '#buy', 3, 4, 4);
		$this->store->addHeat('/', $t, TAnalyticsHeatKind::Move, 0, '', 1, 1, 9);
		$this->store->addHeat('/', $t, TAnalyticsHeatKind::Scroll, 0, '', 0, 5, 6);
		$this->store->addHeat('/', $t, TAnalyticsHeatKind::Scroll, 1, '', 0, 9, 2);
		// Before the week, and on another page.
		$this->store->addHeat('/', $t - 8, TAnalyticsHeatKind::Click, 0, '#buy', 3, 4, 100);
		$this->store->addHeat('/x', $t, TAnalyticsHeatKind::Click, 0, 'main', 3, 4, 50);

		$session = $this->data->session(['visitor' => 'N', 'started_at' => ReportData::at($t - 8, 8)]);
		$this->data->hit($session, ReportData::at($t, 8), '/');
		$this->data->hit($session, ReportData::at($t - 1, 8), '/#top', ['kind' => 3, 'path' => '/']);
		$this->data->hit($session, ReportData::at($t - 8, 8), '/');
		// No page views of the home page.
		$this->data->hit($session, ReportData::at($t, 9), '/', ['kind' => 1]);
		$this->data->hit($session, ReportData::at($t, 9), '/', ['kind' => 2]);
		$this->data->hit($session, ReportData::at($t, 9), '/other');
	}
}
