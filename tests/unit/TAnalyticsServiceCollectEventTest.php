<?php

namespace belisoful\Analytics\Test\Unit;

use belisoful\Analytics\Data\TAnalyticsSchema;
use belisoful\Analytics\TAnalyticsService;

/**
 * The events (`e`) a report adds to its hit and its session.
 */
class TAnalyticsServiceCollectEventTest extends ServiceTestCase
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
	 * Posts events to the hit and expects the report to be taken.
	 * @param mixed $events the `e` member of the body
	 * @param ?string $key the key of the hit; null for the hit of setUp()
	 */
	private function send(mixed $events, ?string $key = null): void
	{
		$response = $this->collect(['k' => $key ?? $this->hit['hit_key'], 'e' => $events]);
		$this->assertSame(204, $response->status);
		$this->assertSame('', $response->body);
		$this->assertSame([], $this->logged());
	}

	/**
	 * @return array<int, array<string, mixed>> the rows of the event table
	 */
	private function events(): array
	{
		return $this->rows($this->module, TAnalyticsSchema::EVENT);
	}

	/**
	 * @return int[] the events the hit counts and the events its session counts
	 */
	private function counts(): array
	{
		return [
			$this->hitOf($this->module, $this->hit['hit_key'])['client_events'],
			$this->sessionOf($this->module, $this->hit)['events'],
		];
	}

	public function testAnEventIsStoredWithItsHitItsSessionAndItsPage(): void
	{
		$this->clock->setTime(self::NOW + 3725);
		$this->send([['n' => 'sign_up', 'c' => 'newsletter', 'l' => 'footer form', 'v' => 12.5, 'p' => ['plan' => 'pro', 'trial' => true]]]);
		$this->assertSame([[
			'id' => 1,
			'session_id' => $this->hit['session_id'],
			'hit_id' => $this->hit['id'],
			'visitor' => $this->hit['visitor'],
			'at' => self::NOW + 3725,
			'day' => self::TODAY,
			'hour' => 13,
			'name' => 'sign_up',
			'category' => 'newsletter',
			'label' => 'footer form',
			'value' => 12.5,
			'path' => '/index.php?page=Home',
			'params' => '{"plan":"pro","trial":true}',
		]], $this->events());
		$this->assertSame([1, 1], $this->counts());
		$this->assertSame(self::NOW + 3725, $this->sessionOf($this->module, $this->hit)['last_at']);
		$this->assertSame(\array_merge($this->hit, ['client_events' => 1]), $this->hitOf($this->module, $this->hit['hit_key']));
	}

	public function testAnEventOfANameAloneHasNoOtherValue(): void
	{
		$this->send([['n' => 'outbound']]);
		$this->assertSame(
			['name' => 'outbound', 'category' => '', 'label' => '', 'value' => null, 'params' => null],
			$this->pick($this->events()[0], ['name', 'category', 'label', 'value', 'params'])
		);
	}

	public function testTheEventsOfAReportAreStoredInOrder(): void
	{
		$this->send([['n' => 'first'], ['n' => 'second', 'l' => 'b'], ['n' => 'first', 'l' => 'c']]);
		$this->assertSame(['first', 'second', 'first'], \array_column($this->events(), 'name'));
		$this->assertSame(['', 'b', 'c'], \array_column($this->events(), 'label'));
		$this->assertSame([3, 3], $this->counts());
	}

	public function testReportsAddUp(): void
	{
		$this->send([['n' => 'a'], ['n' => 'b']]);
		$this->send([]);
		$this->send([['n' => 'c']]);
		$this->assertSame([3, 3], $this->counts());
		$this->assertCount(3, $this->events());
	}

	public function testTheSessionCountsTheEventsOfAllItsHits(): void
	{
		$second = $this->pageView($this->module, 'Pricing', $this->hit['visitor']);
		$this->send([['n' => 'a'], ['n' => 'b']]);
		$this->send([['n' => 'c']], $second['hit_key']);
		$this->assertSame([2, 3], $this->counts());
		$this->assertSame(1, $this->hitOf($this->module, $second['hit_key'])['client_events']);
		$this->assertSame(
			[[$this->hit['id'], '/index.php?page=Home'], [$this->hit['id'], '/index.php?page=Home'], [$second['id'], '/index.php?page=Pricing']],
			\array_map(fn (array $row): array => [$row['hit_id'], $row['path']], $this->events())
		);
	}

	/**
	 * @return array<string, array{mixed, string}> the name reported, then the one stored
	 */
	public static function validNames(): array
	{
		return [
			'letters' => ['purchase', 'purchase'],
			'every sign a name takes' => ['Shop.cart:add_item-2 now', 'Shop.cart:add_item-2 now'],
			'a leading digit' => ['404', '404'],
			'a number' => [404, '404'],
			'one character' => ['x', 'x'],
			'64 characters' => [\str_repeat('n', 64), \str_repeat('n', 64)],
			'surrounding white space is removed' => ["  sign_up\n", 'sign_up'],
			'a control character is a space' => ["sign\tup", 'sign up'],
		];
	}

	/**
	 * @dataProvider validNames
	 * @param mixed $name
	 * @param string $stored
	 */
	public function testAnEventNameIsStoredCleaned(mixed $name, string $stored): void
	{
		$this->send([['n' => $name]]);
		$this->assertSame([$stored], \array_column($this->events(), 'name'));
		$this->assertSame([1, 1], $this->counts());
	}

	/**
	 * @return array<string, array{mixed}>
	 */
	public static function invalidNames(): array
	{
		return [
			'empty' => [''],
			'65 characters, one more than a name has' => [\str_repeat('n', 65)],
			'white space' => ['   '],
			'a leading underscore' => ['_private'],
			'a leading hyphen' => ['-x'],
			'a leading dot' => ['.x'],
			'a slash' => ['a/b'],
			'markup' => ['<script>'],
			'a quote' => ["sign'up"],
			'a percent sign' => ['50%'],
			'other letters' => ['größe'],
			'a list' => [['sign_up']],
			'an object' => [['n' => 'sign_up']],
			'true' => [true],
			'null' => [null],
		];
	}

	/**
	 * @dataProvider invalidNames
	 * @param mixed $name
	 */
	public function testAnEventWithoutAValidNameIsNotStored(mixed $name): void
	{
		$this->send([['n' => $name, 'l' => 'label', 'v' => 1]]);
		$this->assertSame([], $this->events());
		$this->assertSame([0, 0], $this->counts());
	}

	public function testAnEventWithoutANameIsNotStored(): void
	{
		$this->send([['l' => 'label', 'v' => 1], [], ['name' => 'sign_up'], ['N' => 'sign_up']]);
		$this->assertSame([], $this->events());
		$this->assertSame([0, 0], $this->counts());
	}

	public function testAnEventThatIsNoObjectIsPassedOverAndTheOthersAreStored(): void
	{
		$this->send(['sign_up', 5, null, true, ['n' => 'kept'], [['n' => 'nested']], ['n' => '!'], 'x' => ['n' => 'keyed']]);
		$this->assertSame(['kept', 'keyed'], \array_column($this->events(), 'name'));
		$this->assertSame([2, 2], $this->counts());
	}

	public function testALabelAndACategoryAreCleanedAndCut(): void
	{
		$this->send([
			['n' => 'a', 'l' => \str_repeat('l', 255), 'c' => \str_repeat('c', 64)],
			['n' => 'b', 'l' => \str_repeat('l', 300), 'c' => \str_repeat('c', 65)],
			['n' => 'c', 'l' => \str_repeat('é', 200), 'c' => \str_repeat('é', 40)],
			['n' => 'd', 'l' => "  two\r\nlines\x00 ", 'c' => "\tcat\x7F"],
			['n' => 'e', 'l' => 2026, 'c' => 1.5],
			['n' => 'f', 'l' => "' OR 1=1; --", 'c' => '<img src=x onerror=alert(1)>'],
		]);
		$this->assertSame([
			[\str_repeat('l', 255), \str_repeat('c', 64)],
			[\str_repeat('l', 255), \str_repeat('c', 64)],
			[\str_repeat('é', 127), \str_repeat('é', 32)],
			['two lines', 'cat'],
			['2026', '1.5'],
			["' OR 1=1; --", '<img src=x onerror=alert(1)>'],
		], \array_map(fn (array $row): array => [$row['label'], $row['category']], $this->events()));
	}

	/**
	 * @return array<string, array{mixed}>
	 */
	public static function nonText(): array
	{
		return ['a list' => [['a', 'b']], 'an object' => [['l' => 'x']], 'true' => [true], 'false' => [false], 'null' => [null]];
	}

	/**
	 * @dataProvider nonText
	 * @param mixed $value
	 */
	public function testAFieldThatIsNoTextOrNumberIsEmpty(mixed $value): void
	{
		$this->send([['n' => 'sign_up', 'c' => $value, 'l' => $value, 'v' => $value]]);
		$this->assertSame(
			['name' => 'sign_up', 'category' => '', 'label' => '', 'value' => null, 'params' => null],
			$this->pick($this->events()[0], ['name', 'category', 'label', 'value', 'params'])
		);
	}

	/**
	 * @return array<string, array{mixed}>
	 */
	public static function nonParameters(): array
	{
		return ['text' => ['plan=pro'], 'a number' => [5], 'true' => [true], 'null' => [null], 'an empty object' => [[]], 'values that are no text' => [['a' => null, 'b' => [], 'c' => ['d' => 'e'], 'f' => '']]];
	}

	/**
	 * @dataProvider nonParameters
	 * @param mixed $params
	 */
	public function testParametersThatAreNoObjectOfTextAreNotStored(mixed $params): void
	{
		$this->send([['n' => 'sign_up', 'p' => $params]]);
		$this->assertSame(['name' => 'sign_up', 'params' => null], $this->pick($this->events()[0], ['name', 'params']));
	}

	/**
	 * @return array<string, array{mixed, ?float}> the value reported, then the one stored
	 */
	public static function values(): array
	{
		return [
			'a whole number' => [12, 12.0],
			'a fraction' => [19.99, 19.99],
			'zero' => [0, 0.0],
			'negative' => [-3.5, -3.5],
			'a great number' => [1e30, 1e30],
			'numeric text' => ['12', null],
			'text' => ['twelve', null],
			'true' => [true, null],
			'a list' => [[12], null],
			'null' => [null, null],
		];
	}

	/**
	 * @dataProvider values
	 * @param mixed $value
	 * @param ?float $stored
	 */
	public function testAValueIsAFiniteNumber(mixed $value, ?float $stored): void
	{
		$this->send([['n' => 'purchase', 'v' => $value]]);
		$this->assertSame($stored, $this->events()[0]['value']);
	}

	public function testAValueTooGreatForJsonIsNoValue(): void
	{
		// PHP decodes 1e999 to INF.
		$response = $this->collect('{"k":"' . $this->hit['hit_key'] . '","e":[{"n":"purchase","v":1e999},{"n":"refund","v":-1e999}]}');
		$this->assertSame(204, $response->status);
		$this->assertSame([null, null], \array_column($this->events(), 'value'));
	}

	public function testParametersAreNamesOfTextNumbersAndBooleans(): void
	{
		$this->send([['n' => 'purchase', 'p' => [
			'plan' => 'pro',
			'seats' => 5,
			'price' => 19.5,
			'trial' => true,
			'renewal' => false,
			'note' => "  two\nlines ",
			'empty' => '',
			'nothing' => null,
			'list' => ['a', 'b'],
			'object' => ['a' => 1],
			'' => 'no name',
			"\x01" => 'a name of control characters',
			'quote"\\' => '</script>',
			'ünï' => 'cödé',
		]]]);
		$this->assertSame(
			'{"plan":"pro","seats":"5","price":"19.5","trial":true,"renewal":false,"note":"two lines","quote\"\\\\":"</script>","ünï":"cödé"}',
			$this->events()[0]['params']
		);
	}

	public function testParametersOfAListAreStoredAsAList(): void
	{
		$this->send([['n' => 'purchase', 'p' => ['red', 'green', 7]]]);
		$this->assertSame('["red","green","7"]', $this->events()[0]['params']);
	}

	public function testOnlyTheFirstSixteenParametersAreRead(): void
	{
		$params = [];
		for ($i = 1; $i <= 20; $i++) {
			$params['p' . $i] = $i === 3 ? [] : 'v' . $i;
		}
		$this->send([['n' => 'purchase', 'p' => $params]]);
		$stored = \json_decode($this->events()[0]['params'], true);
		$expected = \array_slice($params, 0, 16, true);
		unset($expected['p3']);
		$this->assertSame($expected, $stored, 'an invalid parameter among the sixteen makes no room for the seventeenth');
	}

	public function testAParameterNameAndTextAreCut(): void
	{
		$this->send([['n' => 'purchase', 'p' => [\str_repeat('k', 70) => \str_repeat('é', 200)]]]);
		$this->assertSame([\str_repeat('k', 64) => \str_repeat('é', 127)], \json_decode($this->events()[0]['params'], true));
	}

	public function testParametersTooLongForTheirColumnAreLeftOut(): void
	{
		$params = [];
		for ($i = 1; $i <= 16; $i++) {
			$params['p' . $i] = \str_repeat('v', 255);
		}
		$this->send([['n' => 'purchase', 'l' => 'kept', 'p' => $params]]);
		$this->assertSame(['name' => 'purchase', 'label' => 'kept', 'params' => null], $this->pick($this->events()[0], ['name', 'label', 'params']));
		$this->assertSame([1, 1], $this->counts());
	}

	public function testAnEventTakesNoOtherMember(): void
	{
		$this->send([['n' => 'sign_up', 'session_id' => 999, 'hit_id' => 999, 'visitor' => 'x', 'at' => 1, 'day' => 1, 'path' => '/forged', 'id' => 50]]);
		$this->assertSame(
			['id' => 1, 'session_id' => $this->hit['session_id'], 'hit_id' => $this->hit['id'], 'visitor' => $this->hit['visitor'], 'at' => self::NOW, 'day' => self::TODAY, 'path' => '/index.php?page=Home'],
			$this->pick($this->events()[0], ['id', 'session_id', 'hit_id', 'visitor', 'at', 'day', 'path'])
		);
	}

	public function testAHitTakesMaxEventsEvents(): void
	{
		$events = [];
		for ($i = 1; $i <= TAnalyticsService::MAX_EVENTS + 50; $i++) {
			$events[] = ['n' => 'e' . $i];
		}
		$this->send($events);
		$stored = \array_column($this->events(), 'name');
		$this->assertCount(TAnalyticsService::MAX_EVENTS, $stored);
		$this->assertSame(['e1', 'e' . TAnalyticsService::MAX_EVENTS], [$stored[0], \end($stored)], 'the first events of the report are the ones kept');
		$this->assertSame([TAnalyticsService::MAX_EVENTS, TAnalyticsService::MAX_EVENTS], $this->counts());

		$this->send([['n' => 'one_more']]);
		$this->assertCount(TAnalyticsService::MAX_EVENTS, $this->events());
		$this->assertSame([TAnalyticsService::MAX_EVENTS, TAnalyticsService::MAX_EVENTS], $this->counts());
	}

	public function testALaterReportFillsOnlyTheRoomLeft(): void
	{
		$batch = fn (string $prefix, int $count): array => \array_map(fn (int $i): array => ['n' => $prefix . $i], \range(1, $count));
		$this->send($batch('a', 150));
		$this->assertSame([150, 150], $this->counts());
		$this->send($batch('b', 100));
		$this->assertSame([TAnalyticsService::MAX_EVENTS, TAnalyticsService::MAX_EVENTS], $this->counts());
		$stored = \array_column($this->events(), 'name');
		$this->assertSame('b50', \end($stored));
	}

	public function testTheLimitIsOfAHitAndAnotherHitHasItsOwn(): void
	{
		$batch = \array_map(fn (int $i): array => ['n' => 'e' . $i], \range(1, TAnalyticsService::MAX_EVENTS));
		$this->send($batch);
		$second = $this->pageView($this->module, 'Pricing', $this->hit['visitor']);
		$this->send([['n' => 'on_second']], $second['hit_key']);
		$this->assertSame(1, $this->hitOf($this->module, $second['hit_key'])['client_events']);
		$this->assertSame([TAnalyticsService::MAX_EVENTS, TAnalyticsService::MAX_EVENTS + 1], $this->counts());
	}

	public function testInvalidEventsCountForNothing(): void
	{
		$events = \array_fill(0, 30, ['n' => '']);
		$events[] = ['n' => 'valid'];
		$this->send($events);
		$this->assertSame([1, 1], $this->counts());
		$this->assertSame(['valid'], \array_column($this->events(), 'name'));
	}

	public function testARequestOfInvalidEventsOnlyChangesNoCount(): void
	{
		$this->send([['n' => ''], 'x', []]);
		$this->assertSame($this->hit, $this->hitOf($this->module, $this->hit['hit_key']));
		$this->assertSame(0, $this->sessionOf($this->module, $this->hit)['events']);
	}
}
