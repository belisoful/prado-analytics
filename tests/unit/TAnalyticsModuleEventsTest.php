<?php

namespace belisoful\Analytics\Test\Unit;

use belisoful\Analytics\Data\TAnalyticsSchema;
use Prado\Exceptions\TInvalidDataValueException;

class TAnalyticsModuleEventsTest extends ModuleTestCase
{
	public function testAnEventRaisedBeforeTheHitIsWrittenWithIt(): void
	{
		$module = $this->createModule();
		$module->beginHit($this->app, null);
		$this->assertTrue($module->trackEvent('sign_up', 'newsletter'));
		$this->assertTrue($module->trackEvent('purchase', 'order 7', 49.5, ['items' => 3, 'url' => 'https://shop.example/a', 'name' => 'Zoë'], 'shop'));
		$this->assertSame([], $this->rows($module, TAnalyticsSchema::EVENT));

		$module->recordHit($this->app, null);
		$events = $this->rows($module, TAnalyticsSchema::EVENT);
		$this->assertCount(2, $events);
		$this->assertRow([
			'id' => 1,
			'session_id' => 1,
			'hit_id' => 1,
			'visitor' => ProbeAnalyticsModule::key(2),
			'at' => self::NOW,
			'day' => self::TODAY,
			'hour' => 12,
			'name' => 'sign_up',
			'category' => '',
			'label' => 'newsletter',
			'value' => null,
			'path' => '/index.php?page=Home',
			'params' => null,
		], $events[0]);
		$this->assertRow([
			'id' => 2,
			'session_id' => 1,
			'hit_id' => 1,
			'name' => 'purchase',
			'category' => 'shop',
			'label' => 'order 7',
			'value' => 49.5,
			'path' => '/index.php?page=Home',
			'params' => '{"items":3,"url":"https://shop.example/a","name":"Zoë"}',
		], $events[1]);
		$this->assertRow(['events' => 2, 'hits' => 1, 'pageviews' => 1], $this->session($module));

		$module->recordHit($this->app, null);
		$this->assertCount(2, $this->rows($module, TAnalyticsSchema::EVENT), 'the events are written once');
	}

	public function testAnEventRaisedAfterTheHitIsWrittenAtOnce(): void
	{
		$module = $this->createModule();
		$this->hit($module);
		$this->clock->setTime(self::NOW + 3605);
		$this->assertTrue($module->trackEvent('download', 'catalog.pdf', 0.0));
		$this->assertRow([
			'session_id' => 1,
			'hit_id' => 1,
			'visitor' => ProbeAnalyticsModule::key(2),
			'at' => self::NOW + 3605,
			'day' => self::TODAY,
			'hour' => 13,
			'name' => 'download',
			'label' => 'catalog.pdf',
			'value' => 0.0,
			'path' => '/index.php?page=Home',
		], $this->rows($module, TAnalyticsSchema::EVENT)[0]);
		$this->assertRow(['events' => 1, 'last_at' => self::NOW + 3605, 'hits' => 1], $this->session($module));
	}

	public function testAnEventOfARequestThatIsNotRecordedIsNotRecorded(): void
	{
		$module = $this->createModule();
		$this->assertFalse($module->trackEvent('sign_up'));

		$this->request->headers = ['DNT' => '1'];
		$module->beginHit($this->app, null);
		$this->assertFalse($module->trackEvent('sign_up'));
		$module->recordHit($this->app, null);
		$this->assertFalse($module->trackEvent('sign_up'));
		$this->assertSame([], $this->rows($module, TAnalyticsSchema::EVENT));
		$this->assertSame([], $this->rows($module, TAnalyticsSchema::SESSION));
	}

	public function testAnEventOfARequestWhoseKindIsNotRecordedIsNotRecorded(): void
	{
		$module = $this->createModule();
		$page = $this->runPage($module, new FakePage());
		$page->callback = true;
		$module->beginHit($this->app, null);
		$this->assertFalse($module->trackEvent('add_to_cart'), 'callbacks are not recorded by default');
		$module->recordHit($this->app, null);
		$this->assertFalse($module->trackEvent('add_to_cart'));
		$this->assertSame([], $this->rows($module, TAnalyticsSchema::EVENT));
		$this->assertSame([], $this->rows($module, TAnalyticsSchema::SESSION));
	}

	public function testAnEventOfARecordedPostBackIsRecordedWithIt(): void
	{
		$module = $this->createModule();
		$page = $this->runPage($module, new FakePage());
		$page->postBack = true;
		$module->beginHit($this->app, null);
		$this->assertTrue($module->trackEvent('sign_up', 'newsletter'));
		$module->recordHit($this->app, null);
		$this->assertRow(['name' => 'sign_up', 'hit_id' => 1, 'session_id' => 1], $this->rows($module, TAnalyticsSchema::EVENT)[0]);
		$this->assertRow(['events' => 1, 'pageviews' => 0, 'hits' => 1], $this->session($module));
	}

	public static function validNames(): array
	{
		return [
			'a letter' => ['a'],
			'a digit first' => ['404 page'],
			'every sign' => ['Sign Up: v1.0-beta_2'],
			'64 characters' => [\str_repeat('e', 64)],
		];
	}

	/**
	 * @dataProvider validNames
	 * @param string $name
	 */
	public function testAnEventNameIsRecordedAsGiven(string $name): void
	{
		$module = $this->createModule();
		$this->hit($module);
		$this->assertTrue($module->trackEvent($name));
		$this->assertSame($name, $this->rows($module, TAnalyticsSchema::EVENT)[0]['name']);
	}

	public static function invalidNames(): array
	{
		return [
			'empty' => [''],
			'a space first' => [' sign_up'],
			'an underscore first' => ['_sign_up'],
			'a hyphen first' => ['-sign_up'],
			'another sign' => ['sign/up'],
			'markup' => ['<b>'],
			'a letter beyond ASCII' => ['café'],
			'65 characters' => [\str_repeat('e', 65)],
			'a line end' => ["sign_up\n"],
			'a line end inside' => ["sign\nup"],
		];
	}

	/**
	 * @dataProvider invalidNames
	 * @param string $name
	 */
	public function testAnInvalidEventNameIsRefused(string $name): void
	{
		$module = $this->createModule();
		$this->hit($module);
		try {
			$module->trackEvent($name, 'label');
			$this->fail('the name is refused');
		} catch (TInvalidDataValueException $e) {
			$this->assertSame('analytics_event_invalid', $e->getErrorCode());
		}
		$this->assertSame([], $this->rows($module, TAnalyticsSchema::EVENT));
		$this->assertSame(0, $this->session($module)['events']);
	}

	public function testAnInvalidNameIsRefusedAlsoWhenTheRequestIsNotRecorded(): void
	{
		$module = $this->createModule(['Enabled' => 'false']);
		$this->expectException(TInvalidDataValueException::class);
		$module->trackEvent('');
	}

	public function testTheValuesOfAnEventAreHeldToTheirColumns(): void
	{
		$module = $this->createModule();
		$this->hit($module);
		$module->trackEvent('long', "  a\tlabel\x00" . \str_repeat('l', 300), NAN, [], '  ' . \str_repeat('c', 70));
		$module->trackEvent('infinite', '', INF);
		$module->trackEvent('negative', '', -2.5);
		$events = $this->rows($module, TAnalyticsSchema::EVENT);
		$this->assertRow([
			'label' => \substr('a label ' . \str_repeat('l', 300), 0, 255),
			'category' => \str_repeat('c', 64),
			'value' => null,
			'params' => null,
		], $events[0]);
		$this->assertNull($events[1]['value']);
		$this->assertSame(-2.5, $events[2]['value']);
	}

	public function testTheParametersOfAnEventAreStoredAsJsonUpTo4096Bytes(): void
	{
		$module = $this->createModule();
		$this->hit($module);
		$fits = ['text' => \str_repeat('x', 4096 - 11)];
		$this->assertSame(4096, \strlen((string) \json_encode($fits)));
		$module->trackEvent('fits', '', null, $fits);
		$module->trackEvent('too long', '', null, ['text' => \str_repeat('x', 4096 - 10)]);
		$module->trackEvent('nested', '', null, ['cart' => ['ids' => [1, 2], 'total' => 9.5], 'path' => '/a/b']);
		$events = $this->rows($module, TAnalyticsSchema::EVENT);
		$this->assertSame(\json_encode($fits), $events[0]['params']);
		$this->assertNull($events[1]['params']);
		$this->assertSame('{"cart":{"ids":[1,2],"total":9.5},"path":"/a/b"}', $events[2]['params']);
		$this->assertSame(3, $this->session($module)['events']);
	}

	public function testAnEventThatCannotBeWrittenIsLoggedAndNotThrown(): void
	{
		$module = $this->createModule();
		$this->hit($module);
		$store = $module->getStore();
		$store->getConnection()->createCommand('DROP TABLE ' . $store->table(TAnalyticsSchema::EVENT))->execute();
		$this->assertFalse($module->trackEvent('sign_up'));
		$this->assertLogged('The event could not be recorded: ');
		$this->assertSame(0, $this->session($module)['events']);
	}

	public function testInsertEventWritesAnEventOfAnySession(): void
	{
		$module = $this->createModule();
		$this->hit($module);
		$this->clock->setTime(self::NOW + 30);
		$id = $module->insertEvent(1, null, ProbeAnalyticsModule::key(2), '/virtual', ['name' => 'outbound']);
		$this->assertSame(1, $id);
		$this->assertRow([
			'session_id' => 1,
			'hit_id' => null,
			'visitor' => ProbeAnalyticsModule::key(2),
			'at' => self::NOW + 30,
			'name' => 'outbound',
			'category' => '',
			'label' => '',
			'value' => null,
			'path' => '/virtual',
			'params' => null,
		], $this->rows($module, TAnalyticsSchema::EVENT)[0]);
		$this->assertSame(2, $module->insertEvent(1, 1, ProbeAnalyticsModule::key(2), '/virtual', [
			'name' => 'outbound',
			'category' => 'links',
			'label' => 'example.org',
			'value' => 2.0,
			'params' => 'no array',
		]));
		$this->assertRow(['hit_id' => 1, 'category' => 'links', 'label' => 'example.org', 'value' => 2.0, 'params' => null], $this->rows($module, TAnalyticsSchema::EVENT)[1]);
		$this->assertRow(['events' => 2, 'last_at' => self::NOW + 30], $this->session($module));
	}

	public function testWriteEventWritesAnEventOfTheWrittenHitOnly(): void
	{
		$module = $this->createProbe();
		$event = ['name' => 'seen', 'category' => 'c', 'label' => 'l', 'value' => 1.5, 'params' => ['a' => 1]];
		$module->write($event);
		$module->beginHit($this->app, null);
		$module->write($event);
		$this->assertSame([], $this->rows($module, TAnalyticsSchema::EVENT), 'no hit is written yet');
		$this->assertSame([], $this->rows($module, TAnalyticsSchema::SESSION));

		$module->recordHit($this->app, null);
		$module->write($event);
		$this->assertRow([
			'session_id' => 1,
			'hit_id' => 1,
			'visitor' => ProbeAnalyticsModule::key(2),
			'name' => 'seen',
			'category' => 'c',
			'label' => 'l',
			'value' => 1.5,
			'path' => '/index.php?page=Home',
			'params' => '{"a":1}',
		], $this->rows($module, TAnalyticsSchema::EVENT)[0]);
		$this->assertSame(1, $this->session($module)['events']);
	}

	public function testAPageViewWithASearchPhraseRecordsASearchEvent(): void
	{
		$module = $this->createModule();
		$this->visit($module, 'Search', ['q' => "  red\tshoes "]);
		$events = $this->rows($module, TAnalyticsSchema::EVENT);
		$this->assertCount(1, $events);
		$this->assertRow([
			'session_id' => 1,
			'hit_id' => 1,
			'name' => 'search',
			'category' => 'site',
			'label' => 'red shoes',
			'value' => null,
			'path' => '/index.php?page=Search',
			'params' => null,
		], $events[0]);
		$this->assertSame(1, $this->session($module)['events']);
	}

	public static function searchParameters(): array
	{
		return ['q' => ['q'], 's' => ['s'], 'search' => ['search'], 'query' => ['query']];
	}

	/**
	 * @dataProvider searchParameters
	 * @param string $name
	 */
	public function testEachDefaultSearchParameterHoldsAPhrase(string $name): void
	{
		$module = $this->createModule();
		$this->visit($module, 'Search', [$name => 'boots']);
		$this->assertRow(['name' => 'search', 'label' => 'boots'], $this->rows($module, TAnalyticsSchema::EVENT)[0]);
	}

	public function testTheFirstSearchParameterWithAPhraseGivesTheOneEvent(): void
	{
		$module = $this->createModule(['SearchParameters' => 'term, keywords']);
		$this->visit($module, 'Search', ['q' => 'ignored', 'keywords' => 'second', 'term' => 'first']);
		$this->returnCookie();
		$this->visit($module, 'Search', ['term' => '   ', 'keywords' => 'sandals']);
		$this->visit($module, 'Search', ['term' => ['an', 'array'], 'q' => 'ignored']);
		$events = $this->rows($module, TAnalyticsSchema::EVENT);
		$this->assertSame(['first', 'sandals'], \array_column($events, 'label'));
		$this->assertSame([1, 2], \array_column($events, 'hit_id'));
	}

	public function testNoSearchParametersRecordNoSearch(): void
	{
		$module = $this->createModule(['SearchParameters' => '']);
		$this->visit($module, 'Search', ['q' => 'boots']);
		$this->assertSame([], $this->rows($module, TAnalyticsSchema::EVENT));
	}

	public function testOnlyAPageViewRecordsASearch(): void
	{
		$module = $this->createModule();
		$page = $this->runPage($module, new FakePage());
		$page->postBack = true;
		$this->assertNotNull($this->visit($module, 'Search', ['q' => 'boots']));
		$this->assertSame([], $this->rows($module, TAnalyticsSchema::EVENT));
	}

	public function testTheSearchEventFollowsTheEventsRaisedBeforeTheHit(): void
	{
		$module = $this->createModule();
		$this->request->query = ['page' => 'Search', 'q' => 'boots'];
		$module->beginHit($this->app, null);
		$module->trackEvent('filter', 'size 9');
		$module->recordHit($this->app, null);
		$this->assertSame(['filter', 'search'], \array_column($this->rows($module, TAnalyticsSchema::EVENT), 'name'));
		$this->assertSame(2, $this->session($module)['events']);
	}
}
