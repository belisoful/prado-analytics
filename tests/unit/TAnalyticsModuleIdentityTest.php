<?php

namespace belisoful\Analytics\Test\Unit;

use belisoful\Analytics\Data\TAnalyticsSchema;
use belisoful\Analytics\TAnalyticsModule;
use Prado\Util\Log\TLogger;
use Prado\Web\THttpCookieSameSite;

class TAnalyticsModuleIdentityTest extends ModuleTestCase
{
	/** The validation key AnalyticsTestCase gives the security manager. */
	private const KEY = 'prado-analytics-test-key';

	/**
	 * @param int $day the day
	 * @param string $host the server name
	 * @param string $address the address of the visitor
	 * @param string $agent the user agent
	 * @return string the cookieless id the class docblock describes
	 */
	private function cookieless(int $day, string $host, string $address, string $agent): string
	{
		return \substr(\hash_hmac('sha256', "visitor\n" . $day . "\n" . $host . "\n" . $address . "\n" . $agent, self::KEY), 0, 32);
	}

	private function consent(array $granted = [], string $region = ''): ModuleConsent
	{
		$consent = new ModuleConsent();
		$consent->granted = $granted;
		$consent->region = $region;
		$this->addModule('consent', $consent);
		return $consent;
	}

	public function testCreateKeyGivesThirtyTwoRandomHexadecimalDigits(): void
	{
		$module = new TAnalyticsModule();
		$first = $module->createKey();
		$second = $module->createKey();
		$this->assertMatchesRegularExpression('/^[a-f0-9]{32}$/D', $first);
		$this->assertMatchesRegularExpression(TAnalyticsModule::KEY_PATTERN, $second);
		$this->assertNotSame($first, $second);
	}

	public function testANewVisitorGetsTheVisitorCookie(): void
	{
		$module = $this->createModule();
		$module->beginHit($this->app, null);
		$this->assertCount(1, $this->response->sent, 'the cookie is set when the hit begins, before any output');
		$cookie = $this->response->lastSent();
		$this->assertSame('_pa', $cookie->getName());
		$this->assertSame(ProbeAnalyticsModule::key(2), $cookie->getValue());
		$this->assertTrue($cookie->getHttpOnly());
		$this->assertSame(THttpCookieSameSite::Lax, $cookie->getSameSite());
		$this->assertFalse($cookie->getSecure());
		$this->assertSame('/', $cookie->getPath());
		$this->assertSame('', $cookie->getDomain(), 'the cookie is first-party');
		$this->assertSame(self::NOW + 34128000, $cookie->getExpire());

		$module->recordHit($this->app, null);
		$this->assertCount(1, $this->response->sent);
		$this->assertSame(ProbeAnalyticsModule::key(2), $this->session($module)['visitor']);
		$this->assertSame(ProbeAnalyticsModule::key(2), $this->rows($module, TAnalyticsSchema::HIT)[0]['visitor']);
	}

	public function testTheVisitorCookieHasTheConfiguredNameAndLifetimeAndIsSecureOnASecureConnection(): void
	{
		$module = $this->createModule(['CookieName' => 'visitor', 'CookieLifetime' => '3600']);
		$this->request->secure = true;
		$this->hit($module);
		$cookie = $this->response->lastSent();
		$this->assertSame('visitor', $cookie->getName());
		$this->assertTrue($cookie->getSecure());
		$this->assertSame(self::NOW + 3600, $cookie->getExpire());
	}

	public function testAValidVisitorCookieIsReused(): void
	{
		$module = $this->createModule();
		$id = \str_repeat('0123456789abcdef', 2);
		$this->request->addCookie('_pa', $id);
		$this->hit($module);
		$this->assertSame([], $this->response->sent, 'no cookie is set again');
		$this->assertSame($id, $this->session($module)['visitor']);
		$this->assertSame($id, $this->rows($module, TAnalyticsSchema::HIT)[0]['visitor']);
	}

	public static function invalidCookieValues(): array
	{
		return [
			'empty' => [''],
			'too short' => [\str_repeat('a', 31)],
			'too long' => [\str_repeat('a', 33)],
			'capitals' => [\str_repeat('A', 32)],
			'no hexadecimal digits' => [\str_repeat('z', 32)],
			'a statement' => ["' OR 1=1 --"],
			'a line end' => [\str_repeat('a', 32) . "\n"],
		];
	}

	/**
	 * @dataProvider invalidCookieValues
	 * @param string $value
	 */
	public function testAnInvalidVisitorCookieIsReplaced(string $value): void
	{
		$module = $this->createModule();
		$this->request->addCookie('_pa', $value);
		$this->hit($module);
		$this->assertCount(1, $this->response->sent);
		$this->assertSame('_pa', $this->response->lastSent()->getName());
		$this->assertSame(ProbeAnalyticsModule::key(2), $this->response->lastSent()->getValue());
		$this->assertSame(ProbeAnalyticsModule::key(2), $this->session($module)['visitor']);
	}

	public function testACookieOfAnotherNameIsNotTheVisitor(): void
	{
		$module = $this->createModule(['CookieName' => 'visitor']);
		$this->request->addCookie('_pa', \str_repeat('a', 32));
		$this->hit($module);
		$this->assertSame(ProbeAnalyticsModule::key(2), $this->session($module)['visitor']);
		$this->assertSame('visitor', $this->response->lastSent()->getName());
	}

	public function testCookielessModeDerivesTheVisitorAndStoresNothingInTheBrowser(): void
	{
		$module = $this->createModule(['IdentityMode' => 'Cookieless']);
		$this->request->addCookie('_pa', \str_repeat('a', 32));
		$this->hit($module);
		$expected = $this->cookieless(self::TODAY, 'shop.example', '203.0.113.7', $this->request->agent);
		$this->assertSame($expected, $this->session($module)['visitor']);
		$this->assertMatchesRegularExpression(TAnalyticsModule::KEY_PATTERN, $expected);
		$this->assertSame([], $this->response->sent);
		$this->assertSame([], $this->response->removed);
		$this->assertNull($this->session($module)['ip']);
	}

	public function testTheCookielessVisitorIsTheSameForOneAddressAndAgentOnOneDay(): void
	{
		$module = $this->createModule(['IdentityMode' => 'Cookieless']);
		$this->visit($module, 'Home');
		$this->clock->setTime(self::NOW + 600);
		$this->visit($module, 'Shop');
		// The last second of the day.
		$this->clock->setTime((self::TODAY + 1) * 86400 - 1);
		$this->visit($module, 'Cart');
		$hits = $this->rows($module, TAnalyticsSchema::HIT);
		$this->assertCount(3, $hits);
		$this->assertCount(1, \array_unique(\array_column($hits, 'visitor')));
		$sessions = $this->rows($module, TAnalyticsSchema::SESSION);
		$this->assertCount(2, $sessions, 'the second session is that of the visitor who returns');
		$this->assertSame([1, 0], \array_column($sessions, 'is_new'));
		$this->assertSame(2, $sessions[0]['hits']);
	}

	public function testTheCookielessVisitorChangesWithTheDay(): void
	{
		$module = $this->createModule(['IdentityMode' => 'Cookieless']);
		$this->visit($module, 'Home');
		$this->clock->setTime((self::TODAY + 1) * 86400);
		$this->visit($module, 'Home');
		$sessions = $this->rows($module, TAnalyticsSchema::SESSION);
		$this->assertSame($this->cookieless(self::TODAY, 'shop.example', '203.0.113.7', $this->request->agent), $sessions[0]['visitor']);
		$this->assertSame($this->cookieless(self::TODAY + 1, 'shop.example', '203.0.113.7', $this->request->agent), $sessions[1]['visitor']);
		$this->assertNotSame($sessions[0]['visitor'], $sessions[1]['visitor']);
		$this->assertSame([1, 1], \array_column($sessions, 'is_new'));
	}

	public function testTheCookielessDayIsThatOfTheTimeZoneOfTheSite(): void
	{
		$module = $this->createModule(['IdentityMode' => 'Cookieless', 'TimeZone' => 'Pacific/Auckland']);
		$this->visit($module, 'Home');
		$this->assertSame(
			$this->cookieless(self::TODAY + 1, 'shop.example', '203.0.113.7', $this->request->agent),
			$this->session($module)['visitor']
		);
	}

	public function testTheCookielessVisitorChangesWithTheAddressTheAgentAndTheHost(): void
	{
		$module = $this->createModule(['IdentityMode' => 'Cookieless']);
		$agent = $this->request->agent;
		$this->visit($module, 'Home');
		$this->request->ip = '203.0.113.8';
		$this->visit($module, 'Home');
		$this->request->ip = '203.0.113.7';
		$this->request->agent = 'Mozilla/5.0 (X11; Linux x86_64; rv:133.0) Gecko/20100101 Firefox/133.0';
		$this->visit($module, 'Home');
		$this->request->agent = $agent;
		$this->request->host = 'blog.example';
		$this->visit($module, 'Home');
		$visitors = \array_column($this->rows($module, TAnalyticsSchema::SESSION), 'visitor');
		$this->assertSame([
			$this->cookieless(self::TODAY, 'shop.example', '203.0.113.7', $agent),
			$this->cookieless(self::TODAY, 'shop.example', '203.0.113.8', $agent),
			$this->cookieless(self::TODAY, 'shop.example', '203.0.113.7', 'Mozilla/5.0 (X11; Linux x86_64; rv:133.0) Gecko/20100101 Firefox/133.0'),
			$this->cookieless(self::TODAY, 'blog.example', '203.0.113.7', $agent),
		], $visitors);
		$this->assertCount(4, \array_unique($visitors));
	}

	public function testTheCookielessVisitorIsThatOfTheAddressOfClientIpHeader(): void
	{
		$module = $this->createModule(['IdentityMode' => 'Cookieless', 'ClientIpHeader' => 'X-Forwarded-For']);
		$this->request->ip = '10.0.0.5';
		$this->request->headers = ['X-Forwarded-For' => '198.51.100.9'];
		$this->visit($module, 'Home');
		$this->assertSame($this->cookieless(self::TODAY, 'shop.example', '198.51.100.9', $this->request->agent), $this->session($module)['visitor']);
	}

	public function testWithoutAConsentModuleConsentIsGiven(): void
	{
		$module = $this->createModule(['HeatMaps' => 'true', 'ConsentCategory' => 'statistics', 'HeatMapConsentCategory' => 'heat']);
		$module->beginHit($this->app, null);
		$this->assertTrue($module->getIsTracking());
		$this->assertCount(1, $this->response->sent);
		$this->assertSame(['click', 'scroll'], $module->getTrackerConfig()['heat']);
		$this->assertSame([], $this->logged());
	}

	public function testConsentIsAskedOfTheConsentModuleForTheConsentCategory(): void
	{
		$consent = $this->consent(['statistics' => true]);
		$module = $this->createModule(['ConsentModule' => 'consent', 'ConsentCategory' => 'statistics']);
		$this->assertNotNull($this->hit($module));
		$this->assertSame(['statistics'], $consent->asked);
		$this->assertSame(ProbeAnalyticsModule::key(2), $this->response->lastSent()->getValue());
		$this->assertSame(ProbeAnalyticsModule::key(2), $this->session($module)['visitor']);
	}

	public function testARequestTheConsentModuleDeniesIsNotRecorded(): void
	{
		$consent = $this->consent(['analytics' => false, 'statistics' => true]);
		$module = $this->createModule(['ConsentModule' => 'consent']);
		$this->assertNotRecorded($module);
		$this->assertSame(['analytics'], $consent->asked);
		$this->assertSame([], $this->logged());
	}

	public function testWithAnonymousWithoutConsentADeniedRequestIsRecordedWithNoCookie(): void
	{
		$this->consent(['analytics' => false]);
		$module = $this->createModule(['ConsentModule' => 'consent', 'AnonymousWithoutConsent' => 'true']);
		$this->request->addCookie('_pa', \str_repeat('a', 32));
		$this->assertNotNull($this->hit($module));
		$this->assertSame([], $this->response->sent);
		$this->assertSame(
			$this->cookieless(self::TODAY, 'shop.example', '203.0.113.7', $this->request->agent),
			$this->session($module)['visitor'],
			'the cookie of the request is not read either'
		);
	}

	public function testWithAnonymousWithoutConsentAGrantedRequestStillGetsTheCookie(): void
	{
		$this->consent(['analytics' => true]);
		$module = $this->createModule(['ConsentModule' => 'consent', 'AnonymousWithoutConsent' => 'true']);
		$this->hit($module);
		$this->assertCount(1, $this->response->sent);
		$this->assertSame(ProbeAnalyticsModule::key(2), $this->session($module)['visitor']);
	}

	public function testAConsentModuleThatIsMissingRecordsNothingAndIsWarnedOf(): void
	{
		$module = $this->createModule(['ConsentModule' => 'consent']);
		$this->assertNotRecorded($module);
		$this->assertLogged('ConsentModule "consent" has no isGranted()', TLogger::WARNING);
	}

	public function testAModuleWithoutIsGrantedRecordsNothingAndIsWarnedOf(): void
	{
		$this->addModule('consent', new ModulePlain());
		$module = $this->createModule(['ConsentModule' => 'consent', 'CountryHeader' => 'CF-IPCountry']);
		$this->assertNotRecorded($module);
		$this->assertLogged('ConsentModule "consent" has no isGranted()', TLogger::WARNING);
	}

	public function testHeatMapsNeedTheConsentOfTheirCategory(): void
	{
		$consent = $this->consent(['analytics' => true, 'heat' => false]);
		$module = $this->createModule(['ConsentModule' => 'consent', 'HeatMaps' => 'true', 'HeatMapConsentCategory' => 'heat']);
		$module->beginHit($this->app, null);
		$this->assertSame(['analytics', 'heat'], $consent->asked);
		$this->assertSame([], $module->getTrackerConfig()['heat']);

		$consent->granted['heat'] = true;
		$module->beginHit($this->app, null);
		$this->assertSame(['click', 'scroll'], $module->getTrackerConfig()['heat']);
	}

	public function testWithoutACategoryOfTheirOwnHeatMapsNeedThatOfAnalytics(): void
	{
		$consent = $this->consent(['analytics' => true]);
		$module = $this->createModule(['ConsentModule' => 'consent', 'HeatMaps' => 'true']);
		$module->beginHit($this->app, null);
		$this->assertSame(['analytics', 'analytics'], $consent->asked);
		$this->assertSame(['click', 'scroll'], $module->getTrackerConfig()['heat']);
	}

	public function testARequestRecordedWithoutConsentCollectsNoHeatMapOfTheAnalyticsCategory(): void
	{
		$this->consent(['analytics' => false]);
		$module = $this->createModule(['ConsentModule' => 'consent', 'HeatMaps' => 'true', 'AnonymousWithoutConsent' => 'true']);
		$module->beginHit($this->app, null);
		$this->assertTrue($module->getIsTracking());
		$this->assertSame([], $module->getTrackerConfig()['heat']);
	}

	public function testHeatMapConsentIsNotAskedWithHeatMapsOff(): void
	{
		$consent = $this->consent(['analytics' => true, 'heat' => true]);
		$module = $this->createModule(['ConsentModule' => 'consent', 'HeatMapConsentCategory' => 'heat']);
		$module->beginHit($this->app, null);
		$this->assertSame(['analytics'], $consent->asked);
		$this->assertSame([], $module->getTrackerConfig()['heat']);
	}

	public function testTheAddressIsNotStoredByDefault(): void
	{
		$this->assertNull($this->sessionOf()['ip']);
	}

	public static function addresses(): array
	{
		return [
			'IPv4 in full' => ['Full', '203.0.113.7', '203.0.113.7'],
			'IPv4 masked' => ['Masked', '203.0.113.7', '203.0.113.0'],
			'IPv4 not stored' => ['None', '203.0.113.7', null],
			'IPv6 in full' => ['Full', '2001:db8:85a3:8d3:1319:8a2e:370:7348', '2001:db8:85a3:8d3:1319:8a2e:370:7348'],
			'IPv6 masked' => ['Masked', '2001:db8:85a3:8d3:1319:8a2e:370:7348', '2001:db8:85a3::'],
			'IPv6 not stored' => ['None', '2001:db8:85a3:8d3:1319:8a2e:370:7348', null],
			'no address in full' => ['Full', 'unknown', null],
			'no address masked' => ['Masked', 'unknown', null],
			'an empty address masked' => ['Masked', '', null],
		];
	}

	/**
	 * @dataProvider addresses
	 * @param string $mode
	 * @param string $address
	 * @param ?string $stored
	 */
	public function testTheAddressIsStoredAsIpModeSays(string $mode, string $address, ?string $stored): void
	{
		$this->request->ip = $address;
		$module = $this->createModule(['IpMode' => $mode]);
		$this->assertSame($stored, $module->maskAddress($address));
		$this->hit($module);
		$this->assertSame($stored, $this->session($module)['ip']);
	}

	public function testTheAddressIsThatOfTheConnectionWithoutAClientIpHeader(): void
	{
		$module = $this->createModule(['IpMode' => 'Full']);
		$this->request->headers = ['X-Forwarded-For' => '198.51.100.9'];
		$this->assertSame('203.0.113.7', $module->resolveAddress($this->request));
		$this->hit($module);
		$this->assertSame('203.0.113.7', $this->session($module)['ip']);
	}

	public static function forwardedAddresses(): array
	{
		return [
			'one address' => ['198.51.100.9', '198.51.100.9'],
			'the first of a list' => [' 198.51.100.9 , 10.0.0.1, 10.0.0.2', '198.51.100.9'],
			'IPv6' => ['2001:db8::9', '2001:db8::9'],
			'no address' => ['unknown, 198.51.100.9', '203.0.113.7'],
			'empty' => ['', '203.0.113.7'],
		];
	}

	/**
	 * @dataProvider forwardedAddresses
	 * @param string $header
	 * @param string $address
	 */
	public function testTheAddressIsThatOfClientIpHeaderWhenItHoldsOne(string $header, string $address): void
	{
		$module = $this->createModule(['IpMode' => 'Full', 'ClientIpHeader' => 'X-Forwarded-For']);
		$this->request->headers = ['X-Forwarded-For' => $header];
		$this->assertSame($address, $module->resolveAddress($this->request));
		$this->hit($module);
		$this->assertSame($address, $this->session($module)['ip']);
	}

	public function testTheAddressIsEmptyWhenNeitherIsAnAddress(): void
	{
		$module = $this->createModule(['ClientIpHeader' => 'X-Real-IP']);
		$this->request->ip = 'unix:';
		$this->assertSame('', $module->resolveAddress($this->request));
		$this->request->headers = ['X-Real-IP' => 'none'];
		$this->assertSame('', $module->resolveAddress($this->request));
	}

	public function testAGuestIsNoUser(): void
	{
		foreach (['Hash', 'Name', 'None'] as $mode) {
			$module = new TAnalyticsModule();
			$module->setUserMode($mode);
			$this->assertNull($module->resolveUserId(null));
			$this->assertNull($module->resolveUserId(new FakeUser('guest', true)));
		}
		$this->assertNull($this->sessionOf()['user_id']);
	}

	public function testAUserIsRecordedAsADigestByDefault(): void
	{
		$this->login('Ada.Lovelace');
		$module = $this->createModule();
		$expected = \hash_hmac('sha256', "user\nada.lovelace", self::KEY);
		$this->assertSame(64, \strlen($expected));
		$this->assertSame($expected, $module->resolveUserId($this->app->getUser()));
		$this->assertSame($expected, $module->resolveUserId(new FakeUser('ADA.LOVELACE', false)), 'the digest is that of the name in any case');
		$this->assertNotSame($expected, $module->resolveUserId(new FakeUser('ada', false)));
		$this->hit($module);
		$this->assertSame($expected, $this->session($module)['user_id']);
		$this->assertStringNotContainsStringIgnoringCase('ada', $expected);
	}

	public function testTheDigestOfAUserIsNotThatOfAVisitor(): void
	{
		$module = $this->createModule();
		$this->assertNotSame(
			\hash_hmac('sha256', "visitor\nada", self::KEY),
			$module->resolveUserId(new FakeUser('ada', false))
		);
	}

	public function testAUserIsRecordedByNameWithUserModeName(): void
	{
		$this->login(" Ada\tLovelace ");
		$module = $this->createModule(['UserMode' => 'Name']);
		$this->hit($module);
		$this->assertSame('Ada Lovelace', $this->session($module)['user_id']);
		$this->assertSame(\str_repeat('n', 64), $module->resolveUserId(new FakeUser(\str_repeat('n', 80), false)));
	}

	public function testAUserIsNotRecordedWithUserModeNone(): void
	{
		$this->login('ada');
		$module = $this->createModule(['UserMode' => 'None']);
		$this->assertNull($module->resolveUserId($this->app->getUser()));
		$this->hit($module);
		$this->assertNull($this->session($module)['user_id']);
	}

	public function testTheCountryIsUnknownWithoutAHeader(): void
	{
		$this->request->headers = ['CF-IPCountry' => 'DE'];
		$this->assertSame('', $this->sessionOf()['country']);
	}

	public static function countries(): array
	{
		return [
			'two capitals' => ['DE', 'DE'],
			'small letters' => ['de', 'DE'],
			'spaces' => [' us ', 'US'],
			'three letters' => ['DEU', ''],
			'one letter' => ['D', ''],
			'digits' => ['12', ''],
			'the unknown of a proxy' => ['T1', ''],
			'empty' => ['', ''],
		];
	}

	/**
	 * @dataProvider countries
	 * @param string $header
	 * @param string $country
	 */
	public function testTheCountryIsTwoCapitalsOfCountryHeader(string $header, string $country): void
	{
		$this->request->headers = ['CF-IPCountry' => $header];
		$this->assertSame($country, $this->sessionOf(['CountryHeader' => 'CF-IPCountry'])['country']);
	}

	public function testTheCountryIsThatOfTheRegionOfTheConsentModuleWithoutAHeader(): void
	{
		$this->consent(['analytics' => true], 'us-ca');
		$this->assertSame('US', $this->sessionOf(['ConsentModule' => 'consent'])['country']);
	}

	public function testTheHeaderDecidesBeforeTheRegionOfTheConsentModule(): void
	{
		$this->consent(['analytics' => true], 'US-CA');
		$module = $this->createModule(['ConsentModule' => 'consent', 'CountryHeader' => 'X-Country']);
		$this->request->headers = ['X-Country' => 'FR'];
		$this->visit($module, 'Home');
		$this->request->headers = [];
		$this->visit($module, 'Home');
		$this->assertSame(['FR', 'US'], \array_column($this->rows($module, TAnalyticsSchema::SESSION), 'country'));
	}

	public function testAConsentModuleWithoutARegionGivesNoCountry(): void
	{
		$this->consent(['analytics' => true], '');
		$this->assertSame('', $this->sessionOf(['ConsentModule' => 'consent'])['country']);
	}

	public function testABehaviorCanResolveTheCountry(): void
	{
		$module = $this->createModule(['CountryHeader' => 'CF-IPCountry']);
		$hooks = new ModuleHooks();
		$hooks->country = ' nz ';
		$module->attachBehavior('hooks', $hooks);
		$this->request->headers = ['CF-IPCountry' => 'de'];
		$this->visit($module, 'Home');
		$this->assertContains(['dyResolveCountry', 'de'], $hooks->raised);

		$hooks->country = null;
		$this->visit($module, 'Home');
		$hooks->country = 'Aotearoa';
		$this->visit($module, 'Home');
		$this->assertSame(['NZ', 'DE', ''], \array_column($this->rows($module, TAnalyticsSchema::SESSION), 'country'));
	}

	public function testABehaviorResolvesTheCountryWithoutAHeader(): void
	{
		$module = $this->createModule();
		$hooks = new ModuleHooks();
		$hooks->country = 'IS';
		$module->attachBehavior('hooks', $hooks);
		$this->visit($module, 'Home');
		$this->assertContains(['dyResolveCountry', ''], $hooks->raised);
		$this->assertSame('IS', $this->session($module)['country']);
	}
}
