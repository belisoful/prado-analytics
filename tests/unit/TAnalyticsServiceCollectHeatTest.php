<?php

namespace belisoful\Analytics\Test\Unit;

use belisoful\Analytics\Data\TAnalyticsSchema;
use belisoful\Analytics\TAnalyticsHeatKind;
use belisoful\Analytics\TAnalyticsService;

/**
 * The heat-map points (`h`) and the scroll depth (`p.d`) a report adds to the heat-map cells.
 * A cell reads `kind device [selector] column row` in these tests.
 */
class TAnalyticsServiceCollectHeatTest extends ServiceTestCase
{
	private ProbeAnalyticsModule $module;

	/** @var array<string, mixed> the row of the hit the tests report to */
	private array $hit;

	/**
	 * Creates the module and the hit the test reports to.
	 * @param array<string, mixed> $properties the properties of the module
	 */
	private function start(array $properties = ['HeatMaps' => true]): void
	{
		$this->module = $this->createModule($properties);
		$this->hit = $this->pageView($this->module);
	}

	/**
	 * Posts a report to the hit and expects it to be taken.
	 * @param array<string, mixed> $data the members of the body beside the key
	 * @param ?string $key the key of the hit; null for the hit of start()
	 */
	private function send(array $data, ?string $key = null): void
	{
		$response = $this->collect(['k' => $key ?? $this->hit['hit_key']] + $data);
		$this->assertSame(204, $response->status);
		$this->assertSame('', $response->body);
		$this->assertSame([], $this->logged());
	}

	/**
	 * Posts points of a page 1000 pixels wide in a viewport 1280 pixels wide.
	 * @param array<mixed> $points the points
	 */
	private function points(array $points): void
	{
		$this->send(['h' => ['w' => 1000, 'vw' => 1280, 'pts' => $points]]);
	}

	/**
	 * @return int the points the hit counts
	 */
	private function counted(): int
	{
		return $this->hitOf($this->module, $this->hit['hit_key'])['heat_points'];
	}

	public function testAClickOnAnElementIsACellOfItsSelector(): void
	{
		$this->start();
		$this->points([[TAnalyticsHeatKind::Click, 310, 1420, 'main > a.buy', 40, 75]]);
		$this->assertSame([[
			'id' => 1,
			'bin' => \md5("/index.php?page=Home\n" . self::TODAY . "\n1\n0\nmain > a.buy\n40\n75"),
			'path' => '/index.php?page=Home',
			'day' => self::TODAY,
			'kind' => TAnalyticsHeatKind::Click,
			'device' => 0,
			'selector' => 'main > a.buy',
			'gx' => 40,
			'gy' => 75,
			'n' => 1,
		]], $this->rows($this->module, TAnalyticsSchema::HEAT));
		$this->assertSame(\array_merge($this->hit, ['heat_points' => 1]), $this->hitOf($this->module, $this->hit['hit_key']));
	}

	public function testAClickWithoutASelectorIsACellOfThePage(): void
	{
		$this->start();
		$this->points([[1, 250, 430], [1, 0, 0], [1, 999, 19], [1, 1000, 20], [1, 509.6, 39.4]]);
		$this->assertSame([
			'1 0 [] 0 0' => 1,
			'1 0 [] 25 21' => 1,
			'1 0 [] 51 1' => 1,
			'1 0 [] 99 0' => 1,
			'1 0 [] 99 1' => 1,
		], $this->cells($this->module));
		$this->assertSame(5, $this->counted());
	}

	public function testTheColumnOfAPagePointIsAPercentOfThePageWidth(): void
	{
		$this->start();
		$this->send(['h' => ['w' => 400, 'vw' => 400, 'pts' => [[1, 100, 0], [1, 399, 0], [1, 400, 0]]]]);
		$this->send(['h' => ['w' => '2000', 'vw' => 400, 'pts' => [[1, 100, 0]]]]);
		$this->assertSame(['1 2 [] 25 0' => 1, '1 2 [] 5 0' => 1, '1 2 [] 99 0' => 2], $this->cells($this->module));
	}

	public function testPointsOfOneCellAddUpInAReportAndAcrossReports(): void
	{
		$this->start();
		$this->points([[1, 10, 10, '#buy', 50, 50], [1, 12, 11, '#buy', 50, 50], [1, 500, 500], [1, 504, 510]]);
		$this->assertSame(['1 0 [#buy] 50 50' => 2, '1 0 [] 50 25' => 2], $this->cells($this->module));
		$this->points([[1, 10, 10, '#buy', 50, 50], [1, 10, 10, '#buy', 50, 51]]);
		$this->assertSame(['1 0 [#buy] 50 50' => 3, '1 0 [#buy] 50 51' => 1, '1 0 [] 50 25' => 2], $this->cells($this->module));
		$this->assertSame(6, $this->counted());
		$this->assertCount(3, $this->rows($this->module, TAnalyticsSchema::HEAT), 'a cell is one row');
	}

	public function testTwoHitsOfAPageShareItsCells(): void
	{
		$this->start();
		$second = $this->pageView($this->module);
		$other = $this->pageView($this->module, 'Pricing');
		$this->points([[1, 0, 0, '#buy', 1, 2]]);
		$this->send(['h' => ['w' => 1000, 'vw' => 1280, 'pts' => [[1, 0, 0, '#buy', 1, 2]]]], $second['hit_key']);
		$this->send(['h' => ['w' => 1000, 'vw' => 1280, 'pts' => [[1, 0, 0, '#buy', 1, 2]]]], $other['hit_key']);
		$this->assertSame(
			[['/index.php?page=Home', 2], ['/index.php?page=Pricing', 1]],
			\array_map(fn (array $row): array => [$row['path'], $row['n']], $this->rows($this->module, TAnalyticsSchema::HEAT))
		);
		$this->assertSame([1, 1, 1], [$this->counted(), $this->hitOf($this->module, $second['hit_key'])['heat_points'], $this->hitOf($this->module, $other['hit_key'])['heat_points']]);
	}

	public function testACellIsOfTheDayOfItsHit(): void
	{
		$this->start();
		$this->clock->setTime(self::NOW + 43200 + 60);
		$this->points([[1, 0, 0, '#buy', 1, 2]]);
		$this->assertSame([self::TODAY], \array_column($this->rows($this->module, TAnalyticsSchema::HEAT), 'day'));
	}

	public function testWithoutHeatMapsNoPointIsTaken(): void
	{
		$this->start([]);
		$this->points([[1, 10, 10, '#buy', 50, 50], [2, 10, 10], [1, 10, 10]]);
		$this->send(['p' => ['d' => 900], 'h' => ['w' => 1000, 'vw' => 1280, 'pts' => []]]);
		$this->assertSame([], $this->rows($this->module, TAnalyticsSchema::HEAT));
		$this->assertSame($this->hit, $this->hitOf($this->module, $this->hit['hit_key']));
	}

	/**
	 * @return array<string, array{string, array<string, int>, int, int}> HeatMapKinds, then the cells, the points counted and the depth kept
	 */
	public static function kinds(): array
	{
		return [
			'the default kinds' => ['click,scroll', ['1 0 [#buy] 50 50' => 1, '1 0 [] 10 5' => 1, '3 0 [] 0 9' => 1], 2, 900],
			'click' => ['click', ['1 0 [#buy] 50 50' => 1, '1 0 [] 10 5' => 1], 2, 0],
			'scroll' => ['scroll', ['3 0 [] 0 9' => 1], 0, 900],
			'move' => ['move', ['2 0 [] 20 10' => 1, '2 0 [] 30 15' => 1], 2, 0],
			'every kind' => ['click,scroll,move', ['1 0 [#buy] 50 50' => 1, '1 0 [] 10 5' => 1, '2 0 [] 20 10' => 1, '2 0 [] 30 15' => 1, '3 0 [] 0 9' => 1], 4, 900],
		];
	}

	/**
	 * @dataProvider kinds
	 * @param array<string, int> $cells
	 * @param string $kinds
	 * @param int $points
	 * @param int $depth
	 */
	public function testOnlyTheKindsOfHeatMapKindsAreTaken(string $kinds, array $cells, int $points, int $depth): void
	{
		$this->start(['HeatMaps' => true, 'HeatMapKinds' => $kinds]);
		$this->send([
			'p' => ['d' => 900],
			'h' => ['w' => 1000, 'vw' => 1280, 'pts' => [
				[TAnalyticsHeatKind::Click, 0, 0, '#buy', 50, 50],
				[TAnalyticsHeatKind::Click, 100, 100],
				[TAnalyticsHeatKind::Move, 200, 200],
				[TAnalyticsHeatKind::Move, 300, 300, '#buy', 50, 50],
				[TAnalyticsHeatKind::Scroll, 400, 400],
			]],
		]);
		$this->assertSame($cells, $this->cells($this->module));
		$hit = $this->hitOf($this->module, $this->hit['hit_key']);
		$this->assertSame([$points, $depth], [$hit['heat_points'], $hit['scroll_px']]);
	}

	public function testAMovePointIsACellOfThePageWhateverSelectorItNames(): void
	{
		$this->start(['HeatMaps' => true, 'HeatMapKinds' => 'move']);
		$this->points([[2, 500, 1000, 'body > main', 3, 4], [2, 500, 1019]]);
		$this->assertSame(['2 0 [] 50 50' => 2], $this->cells($this->module));
	}

	/**
	 * @return array<string, array{mixed}> things that are no point of a kind that is collected
	 */
	public static function invalidPoints(): array
	{
		return [
			'text' => ['1,10,10'],
			'a number' => [1],
			'true' => [true],
			'null' => [null],
			'an empty list' => [[]],
			'a kind alone' => [[1]],
			'no row' => [[1, 10]],
			'no kind' => [[null, 10, 10]],
			'kind zero' => [[0, 10, 10]],
			'kind four' => [[4, 10, 10]],
			'a negative kind' => [[-1, 10, 10]],
			'the scroll kind' => [[3, 10, 10]],
			'a kind in a list' => [[[1], 10, 10]],
			'a kind in an object' => [[['kind' => 1], 10, 10]],
			'a kind between two kinds' => [[1.5, 10, 10]],
			'a kind as text' => [['1', 10, 10]],
			'a kind by name' => [['click', 10, 10]],
			'a true kind' => [[true, 10, 10]],
			'a column of text' => [[1, 'left', 10]],
			'a row of text' => [[1, 10, 'top']],
			'a column in a list' => [[1, [10], 10]],
			'a row in a list' => [[1, 10, [10]]],
			'a null column' => [[1, null, 10]],
			'a true row' => [[1, 10, true]],
			'a point by name' => [['kind' => 1, 'x' => 10, 'y' => 10]],
			'a selector without its cell' => [[1, 10, 10, '#buy']],
			'a selector with half its cell' => [[1, 10, 10, '#buy', 50]],
			'a selector with a cell of text' => [[1, 10, 10, '#buy', 'a', 'b']],
			'a selector with a cell in lists' => [[1, 10, 10, '#buy', [50], [50]]],
		];
	}

	/**
	 * @dataProvider invalidPoints
	 * @param mixed $point
	 */
	public function testAnInvalidPointIsPassedOverAndTheOthersAreTaken(mixed $point): void
	{
		$this->start();
		$this->points([$point, [1, 0, 0, '#valid', 1, 2]]);
		$this->assertSame(['1 0 [#valid] 1 2' => 1], $this->cells($this->module));
		$this->assertSame(1, $this->counted());
	}

	public function testACoordinatePastItsRangeIsHeldToIt(): void
	{
		$this->start();
		$this->points([
			[1, 5000, 100],
			[1, -40, -40],
			[1, 100, 3000000],
			[1, 1e30, 1e30],
			[1, 0, 0, '#a', 150, 100],
			[1, 0, 0, '#a', -1, -100],
			[1, 0, 0, '#a', 98.6, 0.4],
		]);
		$this->assertSame([
			'1 0 [#a] 0 0' => 1,
			'1 0 [#a] 99 0' => 1,
			'1 0 [#a] 99 99' => 1,
			'1 0 [] 0 0' => 1,
			'1 0 [] 10 100000' => 1,
			'1 0 [] 99 100000' => 1,
			'1 0 [] 99 5' => 1,
		], $this->cells($this->module));
		$this->assertSame(7, $this->counted());
	}

	/**
	 * @return array<string, array{mixed, string}> the selector reported, then the one stored
	 */
	public static function selectors(): array
	{
		return [
			'a selector' => ['#checkout form > button.primary:nth-child(2)', '#checkout form > button.primary:nth-child(2)'],
			'an attribute selector' => ['a[href="/buy?x=1&y=2"]', 'a[href="/buy?x=1&y=2"]'],
			'control characters are spaces' => ["div\n>\tp\x00", 'div > p'],
			'surrounding white space is removed' => ['  main  ', 'main'],
			'255 bytes' => [\str_repeat('s', 255), \str_repeat('s', 255)],
			'more is cut' => [\str_repeat('s', 400), \str_repeat('s', 255)],
			'a cut leaves whole characters' => [\str_repeat('ü', 200), \str_repeat('ü', 127)],
			'a number' => [7, '7'],
			'text that would break a statement' => ["'; DELETE FROM analytics_heat; --", "'; DELETE FROM analytics_heat; --"],
		];
	}

	/**
	 * @dataProvider selectors
	 * @param mixed $selector
	 * @param string $stored
	 */
	public function testASelectorIsCleanedText(mixed $selector, string $stored): void
	{
		$this->start();
		$this->points([[1, 990, 990, $selector, 10, 20]]);
		$this->assertSame(['1 0 [' . $stored . '] 10 20' => 1], $this->cells($this->module));
	}

	/**
	 * @return array<string, array{mixed}>
	 */
	public static function noSelectors(): array
	{
		return ['empty' => [''], 'white space' => ["  \n"], 'a list' => [['#buy']], 'an object' => [['s' => '#buy']], 'true' => [true], 'null' => [null]];
	}

	/**
	 * @dataProvider noSelectors
	 * @param mixed $selector
	 */
	public function testAClickWithNoSelectorTextIsACellOfThePage(mixed $selector): void
	{
		$this->start();
		$this->points([[1, 500, 100, $selector, 10, 20]]);
		$this->assertSame(['1 0 [] 50 5' => 1], $this->cells($this->module));
	}

	/**
	 * @return array<string, array{mixed, int}> the viewport width reported, then the width class
	 */
	public static function widths(): array
	{
		return [
			'1024 is wide' => [1024, 0],
			'1023 is medium' => [1023, 1],
			'640 is medium' => [640, 1],
			'639 is narrow' => [639, 2],
			'a phone' => [390, 2],
			'one pixel' => [1, 2],
			'a wide screen' => [3840, 0],
			'numeric text' => ['800', 1],
			'a fraction is rounded' => [1023.5, 0],
			'none' => [null, 0],
			'text' => ['wide', 0],
			'a list' => [[390], 0],
			'true' => [true, 0],
		];
	}

	/**
	 * @dataProvider widths
	 * @param mixed $width
	 * @param int $device
	 */
	public function testTheWidthClassIsOfTheViewportWidth(mixed $width, int $device): void
	{
		$this->start();
		$this->send(['p' => ['d' => 150], 'h' => ['w' => 1000, 'vw' => $width, 'pts' => [[1, 0, 0, '#a', 1, 1]]]]);
		$this->assertSame(['1 ' . $device . ' [#a] 1 1' => 1, '3 ' . $device . ' [] 0 1' => 1], $this->cells($this->module));
	}

	/**
	 * @return array<string, array{mixed}>
	 */
	public static function invalidHeat(): array
	{
		$points = [[1, 0, 0, '#a', 1, 1]];
		return [
			'no page width' => [['vw' => 1280, 'pts' => $points]],
			'a page width of text' => [['w' => 'wide', 'vw' => 1280, 'pts' => $points]],
			'a page width in a list' => [['w' => [1000], 'vw' => 1280, 'pts' => $points]],
			'a true page width' => [['w' => true, 'vw' => 1280, 'pts' => $points]],
			'no points' => [['w' => 1000, 'vw' => 1280]],
			'points of text' => [['w' => 1000, 'vw' => 1280, 'pts' => '1,0,0']],
			'null points' => [['w' => 1000, 'vw' => 1280, 'pts' => null]],
			'an empty list of points' => [['w' => 1000, 'vw' => 1280, 'pts' => []]],
			'a point in place of the list' => [['w' => 1000, 'vw' => 1280, 'pts' => [1, 0, 0, '#a', 1, 1]]],
			'the points as the member' => [$points],
		];
	}

	/**
	 * @dataProvider invalidHeat
	 * @param mixed $heat
	 */
	public function testHeatWithoutAPageWidthAndPointsAddsNothing(mixed $heat): void
	{
		$this->start();
		$this->send(['h' => $heat]);
		$this->assertSame([], $this->rows($this->module, TAnalyticsSchema::HEAT));
		$this->assertSame($this->hit, $this->hitOf($this->module, $this->hit['hit_key']));
	}

	public function testAReportAddsMaxBatchPoints(): void
	{
		$this->start();
		$points = \array_fill(0, TAnalyticsService::MAX_BATCH, [1, 0, 0, '#first', 1, 1]);
		$points[] = [1, 0, 0, '#past', 1, 1];
		$points[] = [1, 0, 0, '#past', 1, 1];
		$this->points($points);
		$this->assertSame(['1 0 [#first] 1 1' => TAnalyticsService::MAX_BATCH], $this->cells($this->module));
		$this->assertSame(TAnalyticsService::MAX_BATCH, $this->counted());
	}

	public function testInvalidPointsAmongTheFirstOfAReportMakeNoRoomForLaterOnes(): void
	{
		$this->start();
		$points = \array_fill(0, TAnalyticsService::MAX_BATCH - 1, 'no point');
		$points[] = [1, 0, 0, '#last', 1, 1];
		$points[] = [1, 0, 0, '#past', 1, 1];
		$this->points($points);
		$this->assertSame(['1 0 [#last] 1 1' => 1], $this->cells($this->module));
		$this->assertSame(1, $this->counted());
	}

	public function testAHitTakesMaxHeatPoints(): void
	{
		$this->start();
		$batch = \array_fill(0, TAnalyticsService::MAX_BATCH, [1, 0, 0, '#a', 1, 1]);
		$reports = \intdiv(TAnalyticsService::MAX_HEAT, TAnalyticsService::MAX_BATCH);
		for ($i = 1; $i <= $reports; $i++) {
			$this->points($batch);
		}
		$this->assertSame(TAnalyticsService::MAX_HEAT, $this->counted());
		$this->assertSame(['1 0 [#a] 1 1' => TAnalyticsService::MAX_HEAT], $this->cells($this->module));

		$this->points([[1, 0, 0, '#a', 1, 1], [1, 0, 0, '#b', 1, 1]]);
		$this->assertSame(TAnalyticsService::MAX_HEAT, $this->counted());
		$this->assertSame(['1 0 [#a] 1 1' => TAnalyticsService::MAX_HEAT], $this->cells($this->module));
	}

	public function testALaterReportFillsOnlyTheRoomLeft(): void
	{
		$this->start();
		$batch = \array_fill(0, TAnalyticsService::MAX_BATCH, [1, 0, 0, '#a', 1, 1]);
		$reports = \intdiv(TAnalyticsService::MAX_HEAT, TAnalyticsService::MAX_BATCH);
		for ($i = 1; $i < $reports; $i++) {
			$this->points($batch);
		}
		$this->points(\array_fill(0, TAnalyticsService::MAX_BATCH - 3, [1, 0, 0, '#a', 1, 1]));
		$this->assertSame(TAnalyticsService::MAX_HEAT - 3, $this->counted());
		$this->points(\array_fill(0, 10, [1, 0, 0, '#rest', 1, 1]));
		$this->assertSame(TAnalyticsService::MAX_HEAT, $this->counted());
		$this->assertSame(['1 0 [#a] 1 1' => TAnalyticsService::MAX_HEAT - 3, '1 0 [#rest] 1 1' => 3], $this->cells($this->module));
	}

	public function testAnotherHitHasItsOwnRoom(): void
	{
		$this->start();
		$batch = \array_fill(0, TAnalyticsService::MAX_BATCH, [1, 0, 0, '#a', 1, 1]);
		for ($i = 1; $i <= \intdiv(TAnalyticsService::MAX_HEAT, TAnalyticsService::MAX_BATCH); $i++) {
			$this->points($batch);
		}
		$second = $this->pageView($this->module);
		$this->send(['h' => ['w' => 1000, 'vw' => 1280, 'pts' => [[1, 0, 0, '#a', 1, 1]]]], $second['hit_key']);
		$this->assertSame(1, $this->hitOf($this->module, $second['hit_key'])['heat_points']);
		$this->assertSame(['1 0 [#a] 1 1' => TAnalyticsService::MAX_HEAT + 1], $this->cells($this->module));
	}

	public function testTheScrollCellMovesWithTheDepthAndCountsThePageViewOnce(): void
	{
		$this->start();
		$steps = [
			// the depth reported, the depth kept, the cells
			[250, 250, ['3 2 [] 0 2' => 1]],
			[250, 250, ['3 2 [] 0 2' => 1]],
			[120, 250, ['3 2 [] 0 2' => 1]],
			[299, 299, ['3 2 [] 0 2' => 1]],
			[300, 300, ['3 2 [] 0 2' => 0, '3 2 [] 0 3' => 1]],
			[950, 950, ['3 2 [] 0 2' => 0, '3 2 [] 0 3' => 0, '3 2 [] 0 9' => 1]],
			[0, 950, ['3 2 [] 0 2' => 0, '3 2 [] 0 3' => 0, '3 2 [] 0 9' => 1]],
			[251, 950, ['3 2 [] 0 2' => 0, '3 2 [] 0 3' => 0, '3 2 [] 0 9' => 1]],
		];
		foreach ($steps as [$reported, $kept, $cells]) {
			$this->send(['p' => ['d' => $reported], 'h' => ['w' => 390, 'vw' => 390, 'pts' => []]]);
			$this->assertSame($cells, $this->cells($this->module), 'after ' . $reported);
			$this->assertSame($kept, $this->hitOf($this->module, $this->hit['hit_key'])['scroll_px'], 'after ' . $reported);
			$this->assertSame(1, \array_sum($this->cells($this->module)), 'the page view is in one cell');
		}
		$this->assertSame(0, $this->counted(), 'a scroll cell is no point of the hit');
	}

	public function testTheScrollCellFollowsAViewportThatChangesItsClass(): void
	{
		$this->start();
		// A tablet held upright is of the medium class.
		$this->send(['p' => ['d' => 250], 'h' => ['w' => 768, 'vw' => 768, 'pts' => []]]);
		$this->assertSame(['3 1 [] 0 2' => 1], $this->cells($this->module));
		$this->assertSame(1, $this->hitOf($this->module, $this->hit['hit_key'])['scroll_device']);
		// Turned, it is of the wide class, and its one cell goes there.
		$this->send(['p' => ['d' => 950], 'h' => ['w' => 1024, 'vw' => 1024, 'pts' => []]]);
		$this->assertEquals(['3 1 [] 0 2' => 0, '3 0 [] 0 9' => 1], $this->cells($this->module));
		$this->assertSame(0, $this->hitOf($this->module, $this->hit['hit_key'])['scroll_device']);
		// A report that names no width leaves the cell in its class, whatever class no width alone would be.
		$this->send(['p' => ['d' => 400], 'h' => ['w' => 390, 'vw' => 390, 'pts' => []]]);
		$this->send(['p' => ['d' => 1200]]);
		$this->assertEquals(['3 1 [] 0 2' => 0, '3 0 [] 0 9' => 0, '3 0 [] 0 12' => 1], $this->cells($this->module));
		$this->assertSame(1, \array_sum($this->cells($this->module)));
	}

	public function testTwoPageViewsAreTwoInTheirScrollCells(): void
	{
		$this->start();
		$second = $this->pageView($this->module);
		$this->send(['p' => ['d' => 450], 'h' => ['w' => 1000, 'vw' => 1280, 'pts' => []]]);
		$this->send(['p' => ['d' => 480], 'h' => ['w' => 1000, 'vw' => 1280, 'pts' => []]], $second['hit_key']);
		$this->assertSame(['3 0 [] 0 4' => 2], $this->cells($this->module));
		$this->send(['p' => ['d' => 1300], 'h' => ['w' => 1000, 'vw' => 1280, 'pts' => []]], $second['hit_key']);
		$this->assertSame(['3 0 [] 0 13' => 1, '3 0 [] 0 4' => 1], $this->cells($this->module));
		$this->send(['p' => ['d' => 1399], 'h' => ['w' => 1000, 'vw' => 1280, 'pts' => []]]);
		$this->assertSame(['3 0 [] 0 13' => 2, '3 0 [] 0 4' => 0], $this->cells($this->module));
	}

	public function testTheScrollCellTakesTheWidthClassOfTheClientWithoutHeat(): void
	{
		$this->start();
		$this->send(['c' => ['vw' => 800, 'vh' => 600], 'p' => ['d' => 100]]);
		$this->assertSame(['3 1 [] 0 1' => 1], $this->cells($this->module));
	}

	public function testTheScrollCellIsWideWithoutAViewportWidth(): void
	{
		$this->start();
		$this->send(['p' => ['d' => 100]]);
		$this->assertSame(['3 0 [] 0 1' => 1], $this->cells($this->module));
	}

	/**
	 * @return array<string, array{mixed, int, array<string, int>}> the depth reported, the depth kept, then the cells
	 */
	public static function depths(): array
	{
		return [
			'the first pixels' => [99, 99, ['3 0 [] 0 0' => 1]],
			'numeric text' => ['640', 640, ['3 0 [] 0 6' => 1]],
			'a fraction is rounded' => [199.5, 200, ['3 0 [] 0 2' => 1]],
			'the greatest depth' => [2000000, 2000000, ['3 0 [] 0 20000' => 1]],
			'more is held to the greatest' => [1e30, 2000000, ['3 0 [] 0 20000' => 1]],
			'zero' => [0, 0, []],
			'negative' => [-500, 0, []],
			'text' => ['deep', 0, []],
			'a list' => [[500], 0, []],
			'true' => [true, 0, []],
			'null' => [null, 0, []],
		];
	}

	/**
	 * @dataProvider depths
	 * @param array<string, int> $cells
	 * @param mixed $reported
	 * @param int $kept
	 */
	public function testADepthIsANumberOfPixels(mixed $reported, int $kept, array $cells): void
	{
		$this->start();
		$this->send(['p' => ['d' => $reported]]);
		$this->assertSame($kept, $this->hitOf($this->module, $this->hit['hit_key'])['scroll_px']);
		$this->assertSame($cells, $this->cells($this->module));
	}

	public function testOneReportCarriesProgressPointsAndDepth(): void
	{
		$this->start(['HeatMaps' => true, 'HeatMapKinds' => 'click,scroll,move']);
		$this->send([
			'p' => ['e' => 6000, 's' => 45, 'd' => 1850],
			'h' => ['w' => 800, 'vw' => 800, 'pts' => [[1, 0, 0, 'nav a', 10, 90], [2, 400, 500], [2, 404, 505], [1, 799, 39]]],
		]);
		$this->assertSame(['1 1 [] 99 1' => 1, '1 1 [nav a] 10 90' => 1, '2 1 [] 50 25' => 2, '3 1 [] 0 18' => 1], $this->cells($this->module));
		$this->assertSame(
			['engaged_ms' => 6000, 'scroll' => 45, 'scroll_px' => 1850, 'heat_points' => 4],
			$this->pick($this->hitOf($this->module, $this->hit['hit_key']), ['engaged_ms', 'scroll', 'scroll_px', 'heat_points'])
		);
	}
}
