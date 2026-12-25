<?php

namespace belisoful\Analytics\Test\Unit;

use belisoful\Analytics\Data\TAnalyticsSchema;
use belisoful\Analytics\TAnalyticsService;

/**
 * What a report sets on its hit and its session: the client (`c`), the progress (`p`) and the
 * web vitals (`v`).
 */
class TAnalyticsServiceCollectProgressTest extends ServiceTestCase
{
	private const VITALS = ['ttfb', 'fcp', 'lcp', 'inp', 'cls', 'load_ms'];

	private ProbeAnalyticsModule $module;

	/** @var array<string, mixed> the row of the hit the tests report to */
	private array $hit;

	protected function setUp(): void
	{
		parent::setUp();
		$this->module = $this->createModule();
		$this->hit = $this->pageView($this->module);
	}

	/**
	 * Posts a report to the hit and expects it to be taken.
	 * @param array<string, mixed> $data the members of the body beside the key
	 * @param ?string $key the key of the hit; null for the hit of setUp()
	 */
	private function send(array $data, ?string $key = null): void
	{
		$response = $this->collect(['k' => $key ?? $this->hit['hit_key']] + $data);
		$this->assertSame(204, $response->status);
		$this->assertSame('', $response->body);
		$this->assertSame([], $this->logged());
	}

	/**
	 * @return array<string, mixed> the row of the hit as it is now
	 */
	private function nowHit(): array
	{
		return $this->hitOf($this->module, $this->hit['hit_key']);
	}

	/**
	 * @return array<string, mixed> the row of the session as it is now
	 */
	private function nowSession(): array
	{
		return $this->sessionOf($this->module, $this->hit);
	}

	public function testTheClientIsStoredOnTheSessionAndTheTitleOnTheHit(): void
	{
		$session = $this->nowSession();
		$this->clock->setTime(self::NOW + 7);
		$this->send(['c' => ['sw' => 1920, 'sh' => 1080, 'vw' => 1280, 'vh' => 720, 'tz' => 'America/Denver', 't' => 'Home page']]);
		$expected = \array_merge($session, ['screen' => '1920x1080', 'viewport' => '1280x720', 'timezone' => 'America/Denver', 'last_at' => self::NOW + 7]);
		$this->assertSame($expected, $this->nowSession(), 'no other column of the session changes');
		$this->assertSame(\array_merge($this->hit, ['title' => 'Home page']), $this->nowHit(), 'only the title of the hit changes');
	}

	public function testEveryReportMarksTheSessionActive(): void
	{
		$this->clock->setTime(self::NOW + 90);
		$this->send([]);
		$this->assertSame(self::NOW + 90, $this->nowSession()['last_at']);
		$this->assertSame($this->hit, $this->nowHit(), 'a report with no members changes no hit');
		$this->assertSame(self::NOW, $this->nowSession()['started_at']);
	}

	/**
	 * @return array<string, array{array<string, mixed>, string, string}> the client, then the screen and viewport stored
	 */
	public static function sizes(): array
	{
		return [
			'whole numbers' => [['sw' => 390, 'sh' => 844, 'vw' => 390, 'vh' => 664], '390x844', '390x664'],
			'numeric text' => [['sw' => '1920', 'sh' => '1080', 'vw' => '1280', 'vh' => '720'], '1920x1080', '1280x720'],
			'fractions are rounded' => [['sw' => 1279.6, 'sh' => 719.4, 'vw' => 0.5, 'vh' => 1.4], '1280x719', '1x1'],
			'a size over 20000 is held to it' => [['sw' => 1000000000, 'sh' => 1e30, 'vw' => 20001, 'vh' => 20000], '20000x20000', '20000x20000'],
			'the screen without the viewport' => [['sw' => 800, 'sh' => 600], '800x600', ''],
			'the viewport without the screen' => [['vw' => 800, 'vh' => 600], '', '800x600'],
			'a width without a height' => [['sw' => 800, 'vw' => 800], '', ''],
			'a height without a width' => [['sh' => 600, 'vh' => 600], '', ''],
			'zero' => [['sw' => 0, 'sh' => 1080, 'vw' => 1280, 'vh' => 0], '', ''],
			'negative' => [['sw' => -1920, 'sh' => 1080, 'vw' => 1280, 'vh' => -720], '', ''],
			'lists' => [['sw' => [1920], 'sh' => [1080], 'vw' => [1280], 'vh' => [720]], '', ''],
			'objects' => [['sw' => ['w' => 1920], 'sh' => 1080, 'vw' => 1280, 'vh' => ['h' => 720]], '', ''],
			'text' => [['sw' => 'wide', 'sh' => '1080px', 'vw' => '1280', 'vh' => ''], '', ''],
			'booleans' => [['sw' => true, 'sh' => true, 'vw' => false, 'vh' => true], '', ''],
			'null' => [['sw' => null, 'sh' => 1080, 'vw' => 1280, 'vh' => null], '', ''],
			'text that would break a statement' => [['sw' => "1'; DROP TABLE analytics_hit; --", 'sh' => 1080], '', ''],
		];
	}

	/**
	 * @dataProvider sizes
	 * @param array<string, mixed> $client
	 * @param string $screen
	 * @param string $viewport
	 */
	public function testAScreenAndAViewportAreTwoPositiveNumbers(array $client, string $screen, string $viewport): void
	{
		$this->send(['c' => $client]);
		$session = $this->nowSession();
		$this->assertSame($screen, $session['screen']);
		$this->assertSame($viewport, $session['viewport']);
	}

	public function testAnInvalidSizeKeepsTheOneStored(): void
	{
		$this->send(['c' => ['sw' => 1920, 'sh' => 1080, 'vw' => 1280, 'vh' => 720]]);
		$this->send(['c' => ['sw' => 'x', 'sh' => 0, 'vw' => [], 'vh' => -1]]);
		$this->assertSame('1920x1080', $this->nowSession()['screen']);
		$this->assertSame('1280x720', $this->nowSession()['viewport']);
		$this->send(['c' => ['vw' => 800, 'vh' => 600]]);
		$this->assertSame('1920x1080', $this->nowSession()['screen']);
		$this->assertSame('800x600', $this->nowSession()['viewport']);
	}

	/**
	 * @return array<string, array{mixed, string}> the time zone reported, then the one stored
	 */
	public static function zones(): array
	{
		return [
			'a region and a city' => ['Europe/Berlin', 'Europe/Berlin'],
			'three parts' => ['America/Argentina/Buenos_Aires', 'America/Argentina/Buenos_Aires'],
			'UTC' => ['UTC', 'UTC'],
			'an offset zone' => ['Etc/GMT+12', 'Etc/GMT+12'],
			'a hyphen' => ['America/Port-au-Prince', 'America/Port-au-Prince'],
			'surrounding white space' => ["  Asia/Tokyo\n", 'Asia/Tokyo'],
			'empty' => ['', ''],
			'a leading digit' => ['9/Zone', ''],
			'a leading slash' => ['/Europe/Berlin', ''],
			'a space' => ['Europe/New Berlin', ''],
			'a control character' => ["Europe/\x00Berlin", ''],
			'markup' => ['<script>alert(1)</script>', ''],
			'a quote' => ["Europe/Berlin'--", ''],
			'other letters' => ['Europe/Zürich', ''],
			'invalid UTF-8' => ["Europe/\xC3\x28", ''],
			'a number' => [120, ''],
			'a list' => [['Europe/Berlin'], ''],
			'true' => [true, ''],
			'null' => [null, ''],
		];
	}

	/**
	 * @dataProvider zones
	 * @param mixed $zone
	 * @param string $stored
	 */
	public function testATimeZoneIsANameOfLettersDigitsAndItsSigns(mixed $zone, string $stored): void
	{
		if (\is_string($zone) && \preg_match('//u', $zone) !== 1) {
			$body = '{"k":"' . $this->hit['hit_key'] . '","c":{"tz":"' . $zone . '"}}';
			// PHP's decoder refuses the whole body, so no part of it is stored.
			$this->assertSame(400, $this->collect($body)->status);
		} else {
			$this->send(['c' => ['tz' => $zone]]);
		}
		$this->assertSame($stored, $this->nowSession()['timezone']);
	}

	public function testATimeZoneIsHeldTo64Bytes(): void
	{
		$this->send(['c' => ['tz' => 'A' . \str_repeat('b', 63)]]);
		$this->assertSame('A' . \str_repeat('b', 63), $this->nowSession()['timezone']);
		$this->send(['c' => ['tz' => 'Z' . \str_repeat('y', 200)]]);
		$this->assertSame('Z' . \str_repeat('y', 63), $this->nowSession()['timezone']);
	}

	public function testAnInvalidTimeZoneKeepsTheOneStored(): void
	{
		$this->send(['c' => ['tz' => 'Europe/Berlin']]);
		$this->send(['c' => ['tz' => 'not a zone']]);
		$this->send(['c' => ['sw' => 1, 'sh' => 1]]);
		$this->assertSame('Europe/Berlin', $this->nowSession()['timezone']);
	}

	/**
	 * @return array<string, array{mixed, string}> the title reported, then the one stored
	 */
	public static function titles(): array
	{
		return [
			'text' => ['Pricing – Shop', 'Pricing – Shop'],
			'markup is stored as text' => ['<b>Sale</b> & more', '<b>Sale</b> & more'],
			'a run of control characters is one space' => ["Line one\r\n\tLine two\x7F!", 'Line one Line two !'],
			'surrounding white space is removed' => ["\n  Padded \x00", 'Padded'],
			'a number' => [404, '404'],
			'a fraction' => [1.5, '1.5'],
			'255 bytes' => [\str_repeat('t', 255), \str_repeat('t', 255)],
			'256 bytes are cut' => [\str_repeat('t', 256), \str_repeat('t', 255)],
			'a cut leaves whole characters' => [\str_repeat('é', 128), \str_repeat('é', 127)],
			'empty' => ['', ''],
			'only control characters' => ["\x00\x01\x02", ''],
			'a list' => [['Title'], ''],
			'an object' => [['t' => 'Title'], ''],
			'true' => [true, ''],
			'null' => [null, ''],
		];
	}

	/**
	 * @dataProvider titles
	 * @param mixed $title
	 * @param string $stored
	 */
	public function testATitleIsCleanedText(mixed $title, string $stored): void
	{
		$this->send(['c' => ['t' => $title]]);
		$this->assertSame($stored, $this->nowHit()['title']);
	}

	public function testAnEmptyTitleKeepsTheOneStored(): void
	{
		$this->send(['c' => ['t' => 'First']]);
		$this->send(['c' => ['t' => '']]);
		$this->send(['c' => ['t' => ['x']]]);
		$this->assertSame('First', $this->nowHit()['title']);
		$this->send(['c' => ['t' => 'Second']]);
		$this->assertSame('Second', $this->nowHit()['title']);
	}

	/**
	 * @return array<string, array{mixed}>
	 */
	public static function nonObjects(): array
	{
		return ['text' => ['1920x1080'], 'a number' => [5000], 'true' => [true], 'null' => [null], 'an empty list' => [[]], 'a list of numbers' => [[5000, 50, 900]]];
	}

	/**
	 * @dataProvider nonObjects
	 * @param mixed $value
	 */
	public function testAMemberThatIsNoObjectIsPassedOver(mixed $value): void
	{
		$session = $this->nowSession();
		$this->send(['c' => $value, 'p' => $value, 'v' => $value, 'e' => $value, 'h' => $value, 'n' => $value]);
		$this->assertSame($this->hit, $this->nowHit());
		$this->assertSame($session, $this->nowSession());
		$this->assertCount(1, $this->rows($this->module, TAnalyticsSchema::HIT));
		$this->assertSame([], $this->rows($this->module, TAnalyticsSchema::EVENT));
		$this->assertSame([], $this->rows($this->module, TAnalyticsSchema::HEAT));
	}

	public function testEngagedTimeOnlyGrowsAndTheSessionCountsEachMillisecondOnce(): void
	{
		$steps = [
			// reported, on the hit, on the session
			[5000, 5000, 5000],
			[5000, 5000, 5000],
			[3000, 5000, 5000],
			[0, 5000, 5000],
			[5001, 5001, 5001],
			[12000, 12000, 12000],
			[11999, 12000, 12000],
		];
		foreach ($steps as [$reported, $onHit, $onSession]) {
			$this->send(['p' => ['e' => $reported]]);
			$this->assertSame([$onHit, $onSession], [$this->nowHit()['engaged_ms'], $this->nowSession()['engaged_ms']], 'after ' . $reported);
		}
	}

	public function testTheSessionAddsUpTheEngagedTimeOfItsHits(): void
	{
		$second = $this->pageView($this->module, 'Pricing', $this->hit['visitor']);
		$this->assertSame($this->hit['session_id'], $second['session_id']);
		$this->send(['p' => ['e' => 4000]]);
		$this->send(['p' => ['e' => 7000]], $second['hit_key']);
		$this->send(['p' => ['e' => 6000]]);
		$this->send(['p' => ['e' => 7000]], $second['hit_key']);
		$this->send(['p' => ['e' => 2000]], $second['hit_key']);
		$this->assertSame(6000, $this->nowHit()['engaged_ms']);
		$this->assertSame(7000, $this->hitOf($this->module, $second['hit_key'])['engaged_ms']);
		$this->assertSame(13000, $this->nowSession()['engaged_ms']);
	}

	/**
	 * @return array<string, array{mixed, int}> the engaged time reported, then the one stored
	 */
	public static function engagedValues(): array
	{
		return [
			'a whole number' => [1500, 1500],
			'numeric text' => ['1500', 1500],
			'a fraction is rounded' => [1500.6, 1501],
			'an exponent' => ['2e3', 2000],
			'the greatest duration' => [TAnalyticsService::MAX_MS, TAnalyticsService::MAX_MS],
			'more is held to the greatest' => [TAnalyticsService::MAX_MS + 1, TAnalyticsService::MAX_MS],
			'a number past an integer' => [1e30, TAnalyticsService::MAX_MS],
			'the greatest integer' => [PHP_INT_MAX, TAnalyticsService::MAX_MS],
			'negative' => [-1500, 0],
			'the least integer' => [PHP_INT_MIN, 0],
			'text' => ['long', 0],
			'a number and a unit' => ['1500ms', 0],
			'a list' => [[1500], 0],
			'an object' => [['e' => 1500], 0],
			'true' => [true, 0],
			'null' => [null, 0],
		];
	}

	/**
	 * @dataProvider engagedValues
	 * @param mixed $reported
	 * @param int $stored
	 */
	public function testEngagedTimeIsANumberOfMillisecondsUpToADay(mixed $reported, int $stored): void
	{
		$this->send(['p' => ['e' => $reported]]);
		$this->assertSame($stored, $this->nowHit()['engaged_ms']);
		$this->assertSame($stored, $this->nowSession()['engaged_ms']);
	}

	public function testANumberTooGreatForJsonIsNoNumber(): void
	{
		// PHP decodes 1e999 to INF.
		$this->collect('{"k":"' . $this->hit['hit_key'] . '","p":{"e":1e999,"s":1e999,"d":1e999},"v":{"lcp":1e999}}');
		$this->assertSame(204, $this->response->status);
		$this->assertSame($this->hit, $this->nowHit());
	}

	public function testScrollPercentOnlyGrows(): void
	{
		$steps = [[40, 40], [20, 40], [40, 40], [0, 40], [90, 90], [89.4, 90], [100, 100], [5, 100]];
		foreach ($steps as [$reported, $stored]) {
			$this->send(['p' => ['s' => $reported]]);
			$this->assertSame($stored, $this->nowHit()['scroll'], 'after ' . $reported);
		}
	}

	/**
	 * @return array<string, array{mixed, int}> the percent reported, then the one stored
	 */
	public static function scrollValues(): array
	{
		return [
			'a whole number' => [55, 55],
			'numeric text' => ['55', 55],
			'a fraction is rounded' => [54.5, 55],
			'more than all of the page is all of it' => [250, 100],
			'negative' => [-20, 0],
			'text' => ['half', 0],
			'a list' => [[55], 0],
			'true' => [true, 0],
			'null' => [null, 0],
		];
	}

	/**
	 * @dataProvider scrollValues
	 * @param mixed $reported
	 * @param int $stored
	 */
	public function testScrollPercentIsANumberUpToAHundred(mixed $reported, int $stored): void
	{
		$this->send(['p' => ['s' => $reported]]);
		$this->assertSame($stored, $this->nowHit()['scroll']);
	}

	public function testProgressLeavesTheOtherColumnsAlone(): void
	{
		$this->send(['p' => ['e' => 2500, 's' => 35, 'd' => 1200, 'x' => 9]]);
		// Without heat maps the depth in pixels is not kept.
		$this->assertSame(\array_merge($this->hit, ['engaged_ms' => 2500, 'scroll' => 35]), $this->nowHit());
		$this->assertSame([], $this->rows($this->module, TAnalyticsSchema::HEAT));
	}

	public function testTheVitalsAreStoredOnTheHit(): void
	{
		$this->send(['v' => ['ttfb' => 120, 'fcp' => 800, 'lcp' => 1900, 'inp' => 150, 'cls' => 45, 'load' => 2400]]);
		$expected = ['ttfb' => 120, 'fcp' => 800, 'lcp' => 1900, 'inp' => 150, 'cls' => 45, 'load_ms' => 2400];
		$this->assertSame($expected, $this->pick($this->nowHit(), self::VITALS));
		$this->assertSame(\array_merge($this->hit, $expected), $this->nowHit(), 'no other column changes');
	}

	public function testAVitalIsReplacedByALaterValueAndKeptWithoutOne(): void
	{
		$this->send(['v' => ['lcp' => 1900, 'cls' => 45]]);
		$this->assertSame(['ttfb' => null, 'fcp' => null, 'lcp' => 1900, 'inp' => null, 'cls' => 45, 'load_ms' => null], $this->pick($this->nowHit(), self::VITALS));
		$this->send(['v' => ['lcp' => 2600, 'inp' => 90]]);
		$this->assertSame(['ttfb' => null, 'fcp' => null, 'lcp' => 2600, 'inp' => 90, 'cls' => 45, 'load_ms' => null], $this->pick($this->nowHit(), self::VITALS));
		$this->send(['v' => ['lcp' => 'slow', 'cls' => null, 'inp' => [1]]]);
		$this->assertSame(['ttfb' => null, 'fcp' => null, 'lcp' => 2600, 'inp' => 90, 'cls' => 45, 'load_ms' => null], $this->pick($this->nowHit(), self::VITALS));
		$this->send(['v' => ['cls' => 0]]);
		$this->assertSame(0, $this->nowHit()['cls'], 'zero is a value');
	}

	/**
	 * @return array<string, array{string, mixed, ?int}> the vital, the value reported, then the one stored
	 */
	public static function vitalValues(): array
	{
		$cases = [];
		foreach (['ttfb' => 600000, 'fcp' => 600000, 'lcp' => 600000, 'inp' => 600000, 'load' => 600000, 'cls' => 100000] as $vital => $max) {
			$cases += [
				$vital . ' zero' => [$vital, 0, 0],
				$vital . ' one' => [$vital, 1, 1],
				$vital . ' at its greatest' => [$vital, $max, $max],
				$vital . ' past its greatest' => [$vital, $max + 1, $max],
				$vital . ' far past its greatest' => [$vital, 1e18, $max],
				$vital . ' negative' => [$vital, -1, 0],
				$vital . ' a fraction' => [$vital, 12.5, 13],
				$vital . ' numeric text' => [$vital, '250', 250],
				$vital . ' text' => [$vital, 'fast', null],
				$vital . ' a list' => [$vital, [250], null],
				$vital . ' an object' => [$vital, ['value' => 250], null],
				$vital . ' true' => [$vital, true, null],
				$vital . ' null' => [$vital, null, null],
			];
		}
		return $cases;
	}

	/**
	 * @dataProvider vitalValues
	 * @param string $vital
	 * @param mixed $reported
	 * @param ?int $stored
	 */
	public function testAVitalIsANumberHeldToItsRange(string $vital, mixed $reported, ?int $stored): void
	{
		$this->send(['v' => [$vital => $reported]]);
		$expected = \array_fill_keys(self::VITALS, null);
		$expected[$vital === 'load' ? 'load_ms' : $vital] = $stored;
		$this->assertSame($expected, $this->pick($this->nowHit(), self::VITALS));
	}

	public function testAnUnknownVitalIsNoColumn(): void
	{
		$this->send(['v' => ['load_ms' => 5, 'engaged_ms' => 99999, 'status' => 500, 'id' => 7, 'path' => '/x', 'LCP' => 5, 0 => 5]]);
		$this->assertSame($this->hit, $this->nowHit());
		$this->assertCount(1, $this->rows($this->module, TAnalyticsSchema::HIT));
	}

	public function testOneReportCarriesEveryMember(): void
	{
		$this->clock->setTime(self::NOW + 30);
		$this->send([
			'c' => ['sw' => 1920, 'sh' => 1080, 'vw' => 1280, 'vh' => 720, 'tz' => 'Europe/Berlin', 't' => 'Home'],
			'p' => ['e' => 8000, 's' => 60],
			'v' => ['ttfb' => 90, 'fcp' => 400, 'lcp' => 1100, 'inp' => 40, 'cls' => 12, 'load' => 1500],
		]);
		$this->assertSame([
			'title' => 'Home', 'engaged_ms' => 8000, 'scroll' => 60,
			'ttfb' => 90, 'fcp' => 400, 'lcp' => 1100, 'inp' => 40, 'cls' => 12, 'load_ms' => 1500,
		], $this->pick($this->nowHit(), ['title', 'engaged_ms', 'scroll', 'ttfb', 'fcp', 'lcp', 'inp', 'cls', 'load_ms']));
		$this->assertSame([
			'last_at' => self::NOW + 30, 'engaged_ms' => 8000, 'screen' => '1920x1080', 'viewport' => '1280x720', 'timezone' => 'Europe/Berlin',
			'pageviews' => 1, 'hits' => 1, 'events' => 0,
		], $this->pick($this->nowSession(), ['last_at', 'engaged_ms', 'screen', 'viewport', 'timezone', 'pageviews', 'hits', 'events']));
	}

	public function testAReportToAPostBackIsTaken(): void
	{
		$page = new FakePage();
		$page->postBack = true;
		$this->module->preRunPage($this->service, $page);
		$this->request->get('page', 'Home');
		$this->request->method = 'POST';
		$postBack = $this->hit($this->module);
		$this->assertNotNull($postBack);
		$this->assertSame(1, $postBack['kind']);
		$this->send(['p' => ['e' => 3000, 's' => 10]], $postBack['hit_key']);
		$this->assertSame(3000, $this->hitOf($this->module, $postBack['hit_key'])['engaged_ms']);
		$this->assertSame(0, $this->nowHit()['engaged_ms']);
	}
}
