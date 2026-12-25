<?php

namespace belisoful\Analytics\Test\Unit;

use belisoful\Analytics\Data\TAnalyticsSchema;
use belisoful\Analytics\TAnalyticsHitKind;

/**
 * The virtual page view (`n`) a report starts.
 */
class TAnalyticsServiceCollectVirtualTest extends ServiceTestCase
{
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
	 * @return array<int, array<string, mixed>> the rows of the hit table
	 */
	private function hits(): array
	{
		return $this->rows($this->module, TAnalyticsSchema::HIT);
	}

	public function testAVirtualPageViewIsANewHitOfTheSessionAndItsKeyIsReturned(): void
	{
		$this->clock->setTime(self::NOW + 3700);
		$response = $this->collect(['k' => $this->hit['hit_key'], 'n' => ['p' => '/app/settings', 't' => 'Settings']]);
		$key = ProbeAnalyticsModule::key(3);
		$this->assertSame(200, $response->status);
		$this->assertSame('application/json', $response->type);
		$this->assertSame('{"k":"' . $key . '"}', $response->body);
		$this->assertContains('Cache-Control: no-store', $response->headers);

		$this->assertSame([$this->hit, [
			'id' => 2,
			'hit_key' => $key,
			'session_id' => $this->hit['session_id'],
			'visitor' => $this->hit['visitor'],
			'at' => self::NOW + 3700,
			'day' => self::TODAY,
			'hour' => 13,
			'kind' => TAnalyticsHitKind::Virtual,
			'path' => '/app/settings',
			'page' => '',
			'title' => 'Settings',
			'prev_path' => '/index.php?page=Home',
			'method' => 'GET',
			'status' => 200,
			'duration_ms' => 0,
			'target' => '',
			'parameter' => '',
			'engaged_ms' => 0,
			'scroll' => 0,
			'scroll_px' => 0,
			'scroll_device' => null,
			'ttfb' => null,
			'fcp' => null,
			'lcp' => null,
			'inp' => null,
			'cls' => null,
			'load_ms' => null,
			'client_events' => 0,
			'heat_points' => 0,
		]], $this->hits());

		$session = $this->sessionOf($this->module, $this->hit);
		$this->assertSame(
			['last_at' => self::NOW + 3700, 'pageviews' => 2, 'hits' => 2, 'entry_path' => '/index.php?page=Home', 'exit_path' => '/app/settings'],
			$this->pick($session, ['last_at', 'pageviews', 'hits', 'entry_path', 'exit_path'])
		);
		$this->assertCount(1, $this->rows($this->module, TAnalyticsSchema::SESSION));
	}

	public function testTheRestOfTheReportGoesToTheHitItNames(): void
	{
		$response = $this->collect([
			'k' => $this->hit['hit_key'],
			'p' => ['e' => 9000, 's' => 80],
			'e' => [['n' => 'navigate']],
			'n' => ['p' => '/app/inbox'],
		]);
		$this->assertSame(200, $response->status);
		[$first, $second] = $this->hits();
		$this->assertSame([9000, 80, 1], [$first['engaged_ms'], $first['scroll'], $first['client_events']]);
		$this->assertSame([0, 0, 0, ''], [$second['engaged_ms'], $second['scroll'], $second['client_events'], $second['title']]);
		$events = $this->rows($this->module, TAnalyticsSchema::EVENT);
		$this->assertSame([[$first['id'], '/index.php?page=Home']], \array_map(fn (array $row): array => [$row['hit_id'], $row['path']], $events));
		$this->assertSame([9000, 1], [$this->sessionOf($this->module, $this->hit)['engaged_ms'], $this->sessionOf($this->module, $this->hit)['events']]);
	}

	public function testTheNewKeyTakesReportsAndStartsTheNextPageView(): void
	{
		$key = $this->collect(['k' => $this->hit['hit_key'], 'n' => ['p' => '/app/a', 't' => 'A']])->json()['k'];
		$this->assertSame(204, $this->collect(['k' => $key, 'p' => ['e' => 2500], 'e' => [['n' => 'open']]])->status);
		$next = $this->collect(['k' => $key, 'n' => ['p' => '/app/b', 't' => 'B']])->json()['k'];
		$this->assertSame(ProbeAnalyticsModule::key(4), $next);
		$this->assertNotSame($key, $next);

		$hits = $this->hits();
		$this->assertSame(
			[['/index.php?page=Home', '', 0, 0], ['/app/a', '/index.php?page=Home', 3, 2500], ['/app/b', '/app/a', 3, 0]],
			\array_map(fn (array $row): array => [$row['path'], $row['prev_path'], $row['kind'], $row['engaged_ms']], $hits)
		);
		$this->assertSame([$this->hit['session_id']], \array_values(\array_unique(\array_column($hits, 'session_id'))));
		$this->assertSame('/app/a', $this->rows($this->module, TAnalyticsSchema::EVENT)[0]['path']);
		$session = $this->sessionOf($this->module, $this->hit);
		$this->assertSame([3, 3, '/app/b', 2500, 1], [$session['pageviews'], $session['hits'], $session['exit_path'], $session['engaged_ms'], $session['events']]);
	}

	/**
	 * @return array<string, array{mixed, string}> the path reported, then the one stored
	 */
	public static function paths(): array
	{
		return [
			'a path' => ['/app/settings', '/app/settings'],
			'the root' => ['/', '/'],
			'a query and a fragment' => ['/search?q=shoes&page=2#results', '/search?q=shoes&page=2#results'],
			'surrounding white space is removed' => ["  /padded\n", '/padded'],
			'a control character is a space' => ["/a\x00b", '/a b'],
			'255 bytes' => ['/' . \str_repeat('p', 254), '/' . \str_repeat('p', 254)],
			'more is cut' => ['/' . \str_repeat('p', 400), '/' . \str_repeat('p', 254)],
			'a cut leaves whole characters' => ['/' . \str_repeat('ß', 200), '/' . \str_repeat('ß', 127)],
			'markup is stored as text' => ['/<script>alert(1)</script>', '/<script>alert(1)</script>'],
			'text that would break a statement' => ["/'; DROP TABLE analytics_hit; --", "/'; DROP TABLE analytics_hit; --"],
		];
	}

	/**
	 * @dataProvider paths
	 * @param mixed $path
	 * @param string $stored
	 */
	public function testAPathIsCleanedText(mixed $path, string $stored): void
	{
		$response = $this->collect(['k' => $this->hit['hit_key'], 'n' => ['p' => $path]]);
		$this->assertSame(200, $response->status);
		$this->assertSame(['k' => ProbeAnalyticsModule::key(3)], $response->json());
		$hits = $this->hits();
		$this->assertCount(2, $hits);
		$this->assertSame($stored, $hits[1]['path']);
		$this->assertSame($stored, $this->sessionOf($this->module, $this->hit)['exit_path']);
	}

	/**
	 * @return array<string, array{mixed}>
	 */
	public static function invalidViews(): array
	{
		return [
			'no path' => [['t' => 'Title']],
			'an empty path' => [['p' => '']],
			'a relative path' => [['p' => 'app/settings']],
			'a URL' => [['p' => 'https://evil.example/']],
			'a script URL' => [['p' => 'javascript:alert(1)']],
			'a query alone' => [['p' => '?page=Home']],
			'a number' => [['p' => 5]],
			'a path in a list' => [['p' => ['/app']]],
			'a path in an object' => [['p' => ['p' => '/app']]],
			'a true path' => [['p' => true]],
			'a null path' => [['p' => null]],
			'only control characters' => [['p' => "\n\t"]],
			'text' => ['/app/settings'],
			'a list of the path' => [['/app/settings']],
			'true' => [true],
			'null' => [null],
			'an empty object' => [[]],
		];
	}

	/**
	 * @dataProvider invalidViews
	 * @param mixed $view
	 */
	public function testWithoutAPathFromTheRootNoPageViewStarts(mixed $view): void
	{
		$this->clock->setTime(self::NOW + 60);
		$response = $this->collect(['k' => $this->hit['hit_key'], 'p' => ['e' => 1200], 'n' => $view]);
		$this->assertSame(204, $response->status);
		$this->assertSame('', $response->body);
		$this->assertSame('', $response->type);
		$hits = $this->hits();
		$this->assertCount(1, $hits);
		$this->assertSame(1200, $hits[0]['engaged_ms'], 'the rest of the report is stored');
		$session = $this->sessionOf($this->module, $this->hit);
		$this->assertSame([1, 1, '/index.php?page=Home'], [$session['pageviews'], $session['hits'], $session['exit_path']]);
		$this->assertSame(0, $this->module->keys - 2, 'no key is made');
	}

	/**
	 * @return array<string, array{mixed, string}> the title reported, then the one stored
	 */
	public static function titles(): array
	{
		return [
			'text' => ['Inbox (3)', 'Inbox (3)'],
			'cleaned' => ["  Two\nlines ", 'Two lines'],
			'cut' => [\str_repeat('t', 300), \str_repeat('t', 255)],
			'a number' => [12, '12'],
			'none' => [null, ''],
			'a list' => [['Inbox'], ''],
			'true' => [true, ''],
		];
	}

	/**
	 * @dataProvider titles
	 * @param mixed $title
	 * @param string $stored
	 */
	public function testTheTitleOfAVirtualPageViewIsCleanedText(mixed $title, string $stored): void
	{
		$this->assertSame(200, $this->collect(['k' => $this->hit['hit_key'], 'n' => ['p' => '/app', 't' => $title]])->status);
		$this->assertSame($stored, $this->hits()[1]['title']);
	}

	public function testAVirtualPageViewTakesNoOtherMember(): void
	{
		$this->collect(['k' => $this->hit['hit_key'], 'n' => [
			'p' => '/app', 'k' => 'ffffffffffffffffffffffffffffffff', 'hit_key' => 'x', 'session_id' => 99, 'visitor' => 'x', 'kind' => 0, 'status' => 500, 'at' => 1, 'method' => 'POST', 'page' => 'Admin',
		]]);
		$this->assertSame(
			['hit_key' => ProbeAnalyticsModule::key(3), 'session_id' => $this->hit['session_id'], 'visitor' => $this->hit['visitor'], 'at' => self::NOW, 'kind' => 3, 'page' => '', 'method' => 'GET', 'status' => 200],
			$this->pick($this->hits()[1], ['hit_key', 'session_id', 'visitor', 'at', 'kind', 'page', 'method', 'status'])
		);
	}

	public function testTheClientTitleOfTheSameReportIsOfTheOldHit(): void
	{
		$this->collect(['k' => $this->hit['hit_key'], 'c' => ['t' => 'Old page'], 'n' => ['p' => '/app', 't' => 'New page']]);
		$this->assertSame(['Old page', 'New page'], \array_column($this->hits(), 'title'));
	}

	public function testAVirtualPageViewOfAnotherSessionLeavesTheFirstAlone(): void
	{
		$other = $this->pageView($this->module, 'Pricing');
		$this->assertNotSame($this->hit['session_id'], $other['session_id']);
		$before = $this->sessionOf($this->module, $this->hit);
		$this->clock->setTime(self::NOW + 10);
		$this->assertSame(200, $this->collect(['k' => $other['hit_key'], 'n' => ['p' => '/app']])->status);
		$this->assertSame($before, $this->sessionOf($this->module, $this->hit));
		$this->assertSame([2, '/app'], [$this->sessionOf($this->module, $other)['pageviews'], $this->sessionOf($this->module, $other)['exit_path']]);
		$this->assertSame($other['session_id'], $this->hits()[2]['session_id']);
		$this->assertSame('/index.php?page=Pricing', $this->hits()[2]['prev_path']);
	}
}
