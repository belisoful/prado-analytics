<?php

namespace belisoful\Analytics\Test\Unit;

use belisoful\Analytics\Data\TAnalyticsSchema;
use belisoful\Analytics\TAnalyticsModule;
use Prado\Web\THttpCookieSameSite;

class TAnalyticsModuleShouldTrackTest extends ModuleTestCase
{
	private const BOT = 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)';

	private function assertRecorded(TAnalyticsModule $module): void
	{
		$before = \count($this->rows($module, TAnalyticsSchema::HIT));
		$module->beginHit($this->app, null);
		$this->assertTrue($module->getIsTracking(), 'the request is recorded');
		$module->recordHit($this->app, null);
		$this->assertCount($before + 1, $this->rows($module, TAnalyticsSchema::HIT));
	}

	public static function methodsNotRecorded(): array
	{
		return ['HEAD' => ['HEAD'], 'OPTIONS' => ['OPTIONS'], 'head' => ['head'], 'Options' => ['Options']];
	}

	/**
	 * @dataProvider methodsNotRecorded
	 * @param string $method
	 */
	public function testAHeadOrOptionsRequestIsNotRecorded(string $method): void
	{
		$this->request->method = $method;
		$this->assertNotRecorded($this->createModule());
	}

	public static function methodsRecorded(): array
	{
		return ['GET' => ['GET'], 'POST' => ['POST'], 'PUT' => ['PUT']];
	}

	/**
	 * @dataProvider methodsRecorded
	 * @param string $method
	 */
	public function testAnyOtherMethodIsRecorded(string $method): void
	{
		$this->request->method = $method;
		$module = $this->createModule();
		$this->assertRow(['method' => $method], $this->hit($module));
	}

	public static function prefetchHeaders(): array
	{
		return [
			'Sec-Purpose prefetch' => ['Sec-Purpose', 'prefetch'],
			'Sec-Purpose prerender' => ['Sec-Purpose', 'prefetch;prerender'],
			'Purpose prefetch' => ['Purpose', 'prefetch'],
			'Purpose in capitals' => ['Purpose', 'Prefetch'],
			'X-Moz prefetch' => ['X-Moz', 'prefetch'],
			'X-Purpose preview' => ['X-Purpose', 'preview'],
			'X-Purpose prerender' => ['X-Purpose', 'prerender'],
		];
	}

	/**
	 * @dataProvider prefetchHeaders
	 * @param string $header
	 * @param string $value
	 */
	public function testAPrefetchIsNotRecorded(string $header, string $value): void
	{
		$this->request->headers = [$header => $value];
		$this->assertNotRecorded($this->createModule());
	}

	public function testAHeaderThatNamesNoPrefetchIsRecorded(): void
	{
		$this->request->headers = ['Sec-Purpose' => 'navigate', 'Purpose' => '', 'X-Moz' => 'other', 'X-Purpose' => 'previews'];
		$this->assertRecorded($this->createModule());
	}

	public function testAnAutomatedClientIsNotRecorded(): void
	{
		$this->request->agent = self::BOT;
		$this->assertNotRecorded($this->createModule());
	}

	public function testARequestWithoutAUserAgentIsNotRecorded(): void
	{
		$this->request->agent = '';
		$this->assertNotRecorded($this->createModule());
	}

	public function testAnAutomatedClientIsRecordedWithTrackBots(): void
	{
		$this->request->agent = self::BOT;
		$module = $this->createModule(['TrackBots' => 'true']);
		$this->assertRecorded($module);
		$this->assertSame('bot', $this->session($module)['device']);
	}

	public static function doNotTrackHeaders(): array
	{
		return [
			'DNT' => [['DNT' => '1']],
			'DNT with spaces' => [['DNT' => ' 1 ']],
			'Sec-GPC' => [['Sec-GPC' => '1']],
			'both' => [['DNT' => '0', 'Sec-GPC' => '1']],
		];
	}

	/**
	 * @dataProvider doNotTrackHeaders
	 * @param array $headers
	 */
	public function testDoNotTrackIsHonored(array $headers): void
	{
		$this->request->headers = $headers;
		$this->assertNotRecorded($this->createModule());
	}

	/**
	 * @dataProvider doNotTrackHeaders
	 * @param array $headers
	 */
	public function testDoNotTrackIsNotHonoredWithHonorDoNotTrackOff(array $headers): void
	{
		$this->request->headers = $headers;
		$this->assertRecorded($this->createModule(['HonorDoNotTrack' => 'false']));
	}

	public function testAHeaderThatDoesNotAskIsRecorded(): void
	{
		$this->request->headers = ['DNT' => '0', 'Sec-GPC' => '0'];
		$this->assertRecorded($this->createModule());
	}

	public function testTheOptOutCookieStopsRecording(): void
	{
		$module = $this->createModule();
		$this->assertFalse($module->getIsOptedOut());
		$this->request->addCookie('_pa_optout', '1');
		$this->assertTrue($module->getIsOptedOut());
		$this->assertNotRecorded($module);
	}

	public function testAnOptOutCookieOfAnotherValueDoesNotStopRecording(): void
	{
		$module = $this->createModule();
		$this->request->addCookie('_pa_optout', '0');
		$this->assertFalse($module->getIsOptedOut());
		$this->assertRecorded($module);
	}

	public function testTheOptOutCookieIsNamedAfterTheVisitorCookie(): void
	{
		$module = $this->createModule(['CookieName' => 'visitor']);
		$this->assertSame('visitor_optout', $module->getOptOutCookieName());
		$this->request->addCookie('_pa_optout', '1');
		$this->assertFalse($module->getIsOptedOut());
		$this->request->addCookie('visitor_optout', '1');
		$this->assertTrue($module->getIsOptedOut());
		$this->assertNotRecorded($module);
	}

	public function testOptingOutSetsTheOptOutCookie(): void
	{
		$module = $this->createModule(['CookieLifetime' => '86400']);
		$module->setOptedOut(true);
		$this->assertCount(1, $this->response->sent);
		$this->assertSame([], $this->response->removed);
		$cookie = $this->response->lastSent();
		$this->assertSame('_pa_optout', $cookie->getName());
		$this->assertSame('1', $cookie->getValue());
		$this->assertTrue($cookie->getHttpOnly());
		$this->assertSame(THttpCookieSameSite::Lax, $cookie->getSameSite());
		$this->assertFalse($cookie->getSecure());
		$this->assertSame('/', $cookie->getPath());
		$this->assertSame(self::NOW + 86400, $cookie->getExpire());

		$this->returnCookie();
		$this->response->sent = [];
		$this->assertTrue($module->getIsOptedOut());
		$this->assertNotRecorded($module);
	}

	public function testTheOptOutCookieOfASecureConnectionIsSecure(): void
	{
		$module = $this->createModule();
		$this->request->secure = true;
		$module->setOptedOut(true);
		$this->assertTrue($this->response->lastSent()->getSecure());
		$this->assertSame(self::NOW + 395 * 86400, $this->response->lastSent()->getExpire());
	}

	public function testOptingInRemovesTheOptOutCookie(): void
	{
		$module = $this->createModule(['CookieName' => 'visitor']);
		$module->setOptedOut(false);
		$this->assertSame([], $this->response->sent);
		$this->assertCount(1, $this->response->removed);
		$cookie = $this->response->removed[0];
		$this->assertSame('visitor_optout', $cookie->getName());
		$this->assertSame('', $cookie->getValue());
		$this->assertSame('/', $cookie->getPath());
		$this->assertTrue($cookie->getHttpOnly());
		$this->assertSame(THttpCookieSameSite::Lax, $cookie->getSameSite());
	}

	public static function excludedPaths(): array
	{
		return [
			'the URL path' => ['/admin/*', '/admin/users', ['page' => 'Home']],
			'the whole URL path' => ['/admin/users', '/admin/users?sort=name', ['sort' => 'name']],
			'the recorded path' => ['/index.php?page=Admin.*', '/index.php?page=Admin.Users', ['page' => 'Admin.Users']],
			'any text inside' => ['*/private/*', '/a/private/b', []],
			'the second pattern' => ['/none, /health', '/health', []],
		];
	}

	/**
	 * @dataProvider excludedPaths
	 * @param string $patterns
	 * @param string $uri
	 * @param array $query
	 */
	public function testAPathOfExcludePathsIsNotRecorded(string $patterns, string $uri, array $query): void
	{
		$this->request->uri = $uri;
		$this->request->query = $query;
		$this->assertNotRecorded($this->createModule(['ExcludePaths' => $patterns]));
	}

	public static function pathsNotExcluded(): array
	{
		return [
			'a longer path' => ['/admin', '/admin/users', []],
			'a shorter path' => ['/admin/*', '/admin', []],
			'a sign of a pattern language' => ['/a.c', '/abc', []],
			'another page' => ['/index.php?page=Admin.*', '/index.php?page=Home', ['page' => 'Home']],
			'the query alone' => ['*sort=name*', '/list?sort=name', ['sort' => 'name']],
		];
	}

	/**
	 * @dataProvider pathsNotExcluded
	 * @param string $patterns
	 * @param string $uri
	 * @param array $query
	 */
	public function testAnyOtherPathIsRecorded(string $patterns, string $uri, array $query): void
	{
		$this->request->uri = $uri;
		$this->request->query = $query;
		$this->assertRecorded($this->createModule(['ExcludePaths' => $patterns]));
	}

	public function testAnAddressOfExcludeIpsIsNotRecorded(): void
	{
		$this->assertNotRecorded($this->createModule(['ExcludeIps' => '10.0.*, 203.0.113.*']));
	}

	public function testAnExactAddressOfExcludeIpsIsNotRecorded(): void
	{
		$this->request->ip = '2001:db8::1';
		$this->assertNotRecorded($this->createModule(['ExcludeIps' => ['2001:db8::1']]));
	}

	public function testAnyOtherAddressIsRecorded(): void
	{
		$this->assertRecorded($this->createModule(['ExcludeIps' => '10.0.*, 203.0.113.70, 03.0.113.7']));
	}

	public function testExcludeIpsMatchesTheAddressOfClientIpHeader(): void
	{
		$this->request->ip = '10.0.0.5';
		$this->request->headers = ['X-Forwarded-For' => '198.51.100.9'];
		$module = $this->createModule(['ExcludeIps' => '10.0.*', 'ClientIpHeader' => 'X-Forwarded-For']);
		$this->assertRecorded($module);
		$this->request->headers = ['X-Forwarded-For' => '10.0.0.77, 198.51.100.9'];
		$this->hit($module);
		$this->assertCount(1, $this->rows($module, TAnalyticsSchema::HIT));
	}

	public function testAUserInARoleOfExcludeRolesIsNotRecorded(): void
	{
		$this->login('ada', ['Editor', 'Staff']);
		$this->assertNotRecorded($this->createModule(['ExcludeRoles' => 'Administrator, Staff']));
	}

	public function testAUserInNoneOfExcludeRolesIsRecorded(): void
	{
		$this->login('ada', ['Editor']);
		$module = $this->createModule(['ExcludeRoles' => 'Administrator, Staff']);
		$this->assertRecorded($module);
		$this->app->setUser(new FakeUser());
		$this->assertRecorded($module);
	}

	public function testABehaviorCanRefuseARequest(): void
	{
		$module = $this->createModule();
		$hooks = new ModuleHooks();
		$hooks->track = false;
		$module->attachBehavior('hooks', $hooks);
		$this->assertNotRecorded($module);
		$this->assertContains(['dyShouldTrack', true], $hooks->raised);

		$hooks->track = null;
		$this->assertRecorded($module);
		$hooks->track = true;
		$this->assertRecorded($module);
		$module->detachBehavior('hooks');
		$this->assertRecorded($module);
	}

	public function testAClassBehaviorCanRefuseARequest(): void
	{
		TAnalyticsModule::attachClassBehavior('veto', ModuleVetoClassBehavior::class);
		try {
			$this->assertNotRecorded($this->createModule());
		} finally {
			TAnalyticsModule::detachClassBehavior('veto');
		}
	}

	public function testABehaviorIsNotAskedAboutARequestThatIsRefusedBefore(): void
	{
		$this->request->agent = self::BOT;
		$module = $this->createModule();
		$hooks = new ModuleHooks();
		$hooks->track = true;
		$module->attachBehavior('hooks', $hooks);
		$this->assertNotRecorded($module);
		$this->assertNotContains(['dyShouldTrack', true], $hooks->raised);
	}

	public function testAClassBehaviorIsDetached(): void
	{
		$this->assertRecorded($this->createModule());
	}
}
