<?php

namespace belisoful\Analytics\Test\Unit;

use belisoful\Analytics\TAnalyticsModule;
use Prado\Exceptions\TConfigurationException;
use Prado\Exceptions\TInvalidDataValueException;

class TAnalyticsModulePropertiesTest extends ModuleTestCase
{
	public function testDefaults(): void
	{
		$module = new TAnalyticsModule();
		$defaults = [
			'Enabled' => true,
			'TablePrefix' => 'analytics_',
			'AutoCreateTables' => true,
			'ServiceID' => 'analytics',
			'TrackPageViews' => true,
			'TrackPostBacks' => true,
			'TrackCallbacks' => false,
			'ClientTracking' => true,
			'HeatMaps' => false,
			'HeatMapKinds' => ['click', 'scroll'],
			'HeatMapSampleRate' => 1.0,
			'IdentityMode' => 'Cookie',
			'CookieName' => '_pa',
			'CookieLifetime' => 395 * 86400,
			'SessionTimeout' => 1800,
			'HonorDoNotTrack' => true,
			'ConsentModule' => '',
			'ConsentCategory' => 'analytics',
			'HeatMapConsentCategory' => '',
			'AnonymousWithoutConsent' => false,
			'IpMode' => 'None',
			'UserMode' => 'Hash',
			'TrackBots' => false,
			'ExcludePaths' => [],
			'ExcludeIps' => [],
			'ExcludeRoles' => [],
			'QueryParameters' => [],
			'SearchParameters' => ['q', 's', 'search', 'query'],
			'InternalHosts' => [],
			'CountryHeader' => '',
			'ClientIpHeader' => '',
			'TimeZone' => '',
			'RetentionDays' => 0,
			'ViewRoles' => ['Administrator'],
			'ViewUsers' => [],
			'ShowManager' => true,
			'DashboardUrl' => '',
			'Goals' => [],
			'Funnels' => [],
		];
		foreach ($defaults as $property => $value) {
			$this->assertSame($value, $module->{'get' . $property}(), $property);
		}
		$this->assertSame('_pa_optout', $module->getOptOutCookieName());
		$this->assertFalse($module->getIsTracking());
		$this->assertNull($module->getHitKey());
	}

	public function testConstants(): void
	{
		$this->assertSame('analytics_view', TAnalyticsModule::PERM_ANALYTICS_VIEW);
		$this->assertSame('analytics', TAnalyticsModule::SERVICE_ID);
		$this->assertSame('prado-analytics', TAnalyticsModule::SCRIPT_KEY);
		$this->assertSame('prado-analytics-manager', TAnalyticsModule::MANAGER_KEY);
		$this->assertSame(1, \preg_match(TAnalyticsModule::KEY_PATTERN, \str_repeat('0a', 16)));
		foreach ([\str_repeat('a', 31), \str_repeat('a', 33), \str_repeat('A', 32), \str_repeat('g', 32), \str_repeat('a', 32) . "\n"] as $key) {
			$this->assertSame(0, \preg_match(TAnalyticsModule::KEY_PATTERN, $key), \json_encode($key));
		}
	}

	public static function booleanProperties(): array
	{
		$names = [
			'Enabled', 'AutoCreateTables', 'TrackPageViews', 'TrackPostBacks', 'TrackCallbacks', 'ClientTracking',
			'HeatMaps', 'HonorDoNotTrack', 'AnonymousWithoutConsent', 'TrackBots', 'ShowManager',
		];
		return \array_combine($names, \array_map(fn (string $name): array => [$name], $names));
	}

	/**
	 * @dataProvider booleanProperties
	 * @param string $property
	 */
	public function testABooleanPropertyTakesTextAsConfigurationGivesIt(string $property): void
	{
		$module = new TAnalyticsModule();
		$module->setSubProperty($property, 'false');
		$this->assertFalse($module->{'get' . $property}());
		$module->setSubProperty($property, 'true');
		$this->assertTrue($module->{'get' . $property}());
		$module->{'set' . $property}(false);
		$this->assertFalse($module->{'get' . $property}());
	}

	public static function listProperties(): array
	{
		$names = ['ExcludePaths', 'ExcludeIps', 'ExcludeRoles', 'QueryParameters', 'SearchParameters', 'InternalHosts', 'ViewRoles', 'ViewUsers'];
		return \array_combine($names, \array_map(fn (string $name): array => [$name], $names));
	}

	/**
	 * @dataProvider listProperties
	 * @param string $property
	 */
	public function testAListPropertyTakesAnArrayOrACommaSeparatedList(string $property): void
	{
		$module = new TAnalyticsModule();
		$module->{'set' . $property}(' first , ,second,third ');
		$this->assertSame(['first', 'second', 'third'], $module->{'get' . $property}());
		$module->{'set' . $property}(['x' => ' one ', 'y' => '', 'z' => 'two']);
		$this->assertSame(['one', 'two'], $module->{'get' . $property}());
		$module->{'set' . $property}('');
		$this->assertSame([], $module->{'get' . $property}());
		$module->{'set' . $property}([]);
		$this->assertSame([], $module->{'get' . $property}());
	}

	public static function textProperties(): array
	{
		$names = ['ConsentModule', 'ConsentCategory', 'HeatMapConsentCategory', 'CountryHeader', 'ClientIpHeader', 'DashboardUrl'];
		return \array_combine($names, \array_map(fn (string $name): array => [$name], $names));
	}

	/**
	 * @dataProvider textProperties
	 * @param string $property
	 */
	public function testATextPropertyIsTrimmed(string $property): void
	{
		$module = new TAnalyticsModule();
		$module->{'set' . $property}("  value \n");
		$this->assertSame('value', $module->{'get' . $property}());
		$module->{'set' . $property}('');
		$this->assertSame('', $module->{'get' . $property}());
	}

	public function testNumbersAreHeldToTheirLeast(): void
	{
		$module = new TAnalyticsModule();
		$module->setCookieLifetime('3600');
		$this->assertSame(3600, $module->getCookieLifetime());
		$module->setCookieLifetime(59);
		$this->assertSame(60, $module->getCookieLifetime());
		$module->setCookieLifetime(60);
		$this->assertSame(60, $module->getCookieLifetime());

		$module->setSessionTimeout('900');
		$this->assertSame(900, $module->getSessionTimeout());
		$module->setSessionTimeout(0);
		$this->assertSame(60, $module->getSessionTimeout());

		$module->setRetentionDays('400');
		$this->assertSame(400, $module->getRetentionDays());
		$module->setRetentionDays(-3);
		$this->assertSame(0, $module->getRetentionDays());
		$module->setRetentionDays(0);
		$this->assertSame(0, $module->getRetentionDays());
	}

	public function testTheHeatMapSampleRateIsHeldToZeroThroughOne(): void
	{
		$module = new TAnalyticsModule();
		$module->setHeatMapSampleRate('0.25');
		$this->assertSame(0.25, $module->getHeatMapSampleRate());
		$module->setHeatMapSampleRate(7);
		$this->assertSame(1.0, $module->getHeatMapSampleRate());
		$module->setHeatMapSampleRate(-2);
		$this->assertSame(0.0, $module->getHeatMapSampleRate());
		$module->setHeatMapSampleRate(0);
		$this->assertSame(0.0, $module->getHeatMapSampleRate());
	}

	public function testTheHeatMapKindsAreAListOfTheThreeKinds(): void
	{
		$module = new TAnalyticsModule();
		$module->setHeatMapKinds('click, scroll ,move');
		$this->assertSame(['click', 'scroll', 'move'], $module->getHeatMapKinds());
		$module->setHeatMapKinds(['move']);
		$this->assertSame(['move'], $module->getHeatMapKinds());
		$module->setHeatMapKinds('');
		$this->assertSame([], $module->getHeatMapKinds());
	}

	public function testAnUnknownHeatMapKindIsRefused(): void
	{
		$module = new TAnalyticsModule();
		try {
			$module->setHeatMapKinds('click,hover');
			$this->fail('an unknown kind is refused');
		} catch (TInvalidDataValueException $e) {
			$this->assertSame('analytics_heatkind_invalid', $e->getErrorCode());
			$this->assertStringContainsString("'hover'", $e->getMessage());
		}
		$this->assertSame(['click', 'scroll'], $module->getHeatMapKinds(), 'a refused value changes nothing');
	}

	public function testTheModesAreEnumerationValuesInAnyCase(): void
	{
		$module = new TAnalyticsModule();
		$module->setIdentityMode('Cookieless');
		$this->assertSame('Cookieless', $module->getIdentityMode());
		$module->setIdentityMode('cookie');
		$this->assertSame('Cookie', $module->getIdentityMode());
		foreach (['None', 'Masked', 'Full'] as $mode) {
			$module->setIpMode($mode);
			$this->assertSame($mode, $module->getIpMode());
		}
		$module->setIpMode('masked');
		$this->assertSame('Masked', $module->getIpMode());
		foreach (['None', 'Hash', 'Name'] as $mode) {
			$module->setUserMode($mode);
			$this->assertSame($mode, $module->getUserMode());
		}
		$module->setUserMode('name');
		$this->assertSame('Name', $module->getUserMode());
	}

	public static function invalidModes(): array
	{
		return [
			'identity' => ['IdentityMode', 'Fingerprint', 'Cookie'],
			'address' => ['IpMode', 'Half', 'None'],
			'user' => ['UserMode', 'Email', 'Hash'],
		];
	}

	/**
	 * @dataProvider invalidModes
	 * @param string $property
	 * @param string $value
	 * @param string $kept
	 */
	public function testAnUnknownModeIsRefused(string $property, string $value, string $kept): void
	{
		$module = new TAnalyticsModule();
		try {
			$module->{'set' . $property}($value);
			$this->fail('an unknown mode is refused');
		} catch (TInvalidDataValueException $e) {
			$this->assertSame($kept, $module->{'get' . $property}());
		}
	}

	public function testACookieNameIsAPlainName(): void
	{
		$module = new TAnalyticsModule();
		foreach (['_visitor-1', 'A', 'pa', \str_repeat('n', 32)] as $name) {
			$module->setCookieName($name);
			$this->assertSame($name, $module->getCookieName());
			$this->assertSame($name . '_optout', $module->getOptOutCookieName());
		}
	}

	public static function invalidCookieNames(): array
	{
		return [
			'empty' => [''],
			'digit first' => ['1pa'],
			'hyphen first' => ['-pa'],
			'space' => ['p a'],
			'separator' => ['pa;x'],
			'equals' => ['pa=x'],
			'too long' => [\str_repeat('n', 33)],
			'line end' => ["_pa\n"],
		];
	}

	/**
	 * @dataProvider invalidCookieNames
	 * @param string $name
	 */
	public function testAnInvalidCookieNameIsRefused(string $name): void
	{
		$module = new TAnalyticsModule();
		try {
			$module->setCookieName($name);
			$this->fail('the name is refused');
		} catch (TInvalidDataValueException $e) {
			$this->assertSame('analytics_cookiename_invalid', $e->getErrorCode());
		}
		$this->assertSame('_pa', $module->getCookieName());
	}

	public function testAServiceIdIsAPlainName(): void
	{
		$module = new TAnalyticsModule();
		foreach (['stats', 'S', 'web-stats_2', 'a' . \str_repeat('n', 31)] as $id) {
			$module->setServiceID($id);
			$this->assertSame($id, $module->getServiceID());
		}
	}

	public static function invalidServiceIds(): array
	{
		return [
			'empty' => [''],
			'digit first' => ['1stats'],
			'underscore first' => ['_stats'],
			'dot' => ['web.stats'],
			'space' => ['web stats'],
			'too long' => [\str_repeat('n', 33)],
			'line end' => ["analytics\n"],
		];
	}

	/**
	 * @dataProvider invalidServiceIds
	 * @param string $id
	 */
	public function testAnInvalidServiceIdIsRefused(string $id): void
	{
		$module = new TAnalyticsModule();
		try {
			$module->setServiceID($id);
			$this->fail('the id is refused');
		} catch (TInvalidDataValueException $e) {
			$this->assertSame('analytics_serviceid_invalid', $e->getErrorCode());
		}
		$this->assertSame('analytics', $module->getServiceID());
	}

	public function testATablePrefixIsAPlainIdentifier(): void
	{
		$module = new TAnalyticsModule();
		foreach (['site_stats_', '_a', 'A1', \str_repeat('p', 32)] as $prefix) {
			$module->setTablePrefix($prefix);
			$this->assertSame($prefix, $module->getTablePrefix());
		}
	}

	public static function invalidPrefixes(): array
	{
		return [
			'empty' => [''],
			'digit first' => ['1stats_'],
			'hyphen' => ['site-stats_'],
			'space' => ['site stats_'],
			'statement' => ['x; DROP TABLE y; --'],
			'too long' => [\str_repeat('p', 33)],
		];
	}

	/**
	 * @dataProvider invalidPrefixes
	 * @param string $prefix
	 */
	public function testAnInvalidTablePrefixIsRefused(string $prefix): void
	{
		$module = new TAnalyticsModule();
		try {
			$module->setTablePrefix($prefix);
			$this->fail('the prefix is refused');
		} catch (TConfigurationException $e) {
			$this->assertSame('analytics_db_prefix_invalid', $e->getErrorCode());
		}
		$this->assertSame('analytics_', $module->getTablePrefix());
	}

	public function testATimeZoneIsANameOfOne(): void
	{
		$module = new TAnalyticsModule();
		$module->setTimeZone(' America/Denver ');
		$this->assertSame('America/Denver', $module->getTimeZone());
		$this->assertSame('America/Denver', $module->getDateTimeZone()->getName());
		$module->setTimeZone('UTC');
		$this->assertSame('UTC', $module->getTimeZone());
		$module->setTimeZone('');
		$this->assertSame('', $module->getTimeZone());
	}

	public function testAnUnknownTimeZoneIsRefused(): void
	{
		$module = new TAnalyticsModule();
		$module->setTimeZone('Europe/Paris');
		foreach (['Mars/Olympus', 'Paris', '+02:00'] as $name) {
			try {
				$module->setTimeZone($name);
				$this->fail('the name is refused');
			} catch (TInvalidDataValueException $e) {
				$this->assertSame('analytics_timezone_invalid', $e->getErrorCode());
				$this->assertStringContainsString("'" . $name . "'", $e->getMessage());
			}
		}
		$this->assertSame('Europe/Paris', $module->getTimeZone());
	}

	public function testGoalsAreAnArrayOrAJsonObject(): void
	{
		$module = new TAnalyticsModule();
		$module->setGoals(['Signup' => ' /thanks* ', 'Purchase' => 'event:purchase']);
		$this->assertSame(['Signup' => '/thanks*', 'Purchase' => 'event:purchase'], $module->getGoals());
		$module->setGoals(' {"Contact": "/contact/sent", "Trial": " event:trial_start "} ');
		$this->assertSame(['Contact' => '/contact/sent', 'Trial' => 'event:trial_start'], $module->getGoals());
		$module->setGoals('  ');
		$this->assertSame([], $module->getGoals());
		$module->setGoals(['Signup' => '/thanks']);
		$module->setGoals([]);
		$this->assertSame([], $module->getGoals());
	}

	public static function invalidGoals(): array
	{
		return [
			'no JSON' => ['{Signup: /thanks'],
			'a JSON number' => ['5'],
			'a JSON text' => ['"/thanks"'],
			'a number' => [5],
			'null' => [null],
			'a goal that is a number' => [['Signup' => 5]],
			'a goal that is a list' => [['Signup' => ['/thanks']]],
			'a goal that is blank' => [['Signup' => '  ']],
			'a JSON goal that is null' => ['{"Signup": null}'],
		];
	}

	/**
	 * @dataProvider invalidGoals
	 * @param mixed $value
	 */
	public function testInvalidGoalsAreRefused(mixed $value): void
	{
		$module = new TAnalyticsModule();
		$module->setGoals(['Kept' => '/kept']);
		try {
			$module->setGoals($value);
			$this->fail('the goals are refused');
		} catch (TInvalidDataValueException $e) {
			$this->assertSame('analytics_map_invalid', $e->getErrorCode());
			$this->assertStringContainsString('Goals', $e->getMessage());
		}
		$this->assertSame(['Kept' => '/kept'], $module->getGoals());
	}

	public function testFunnelsAreAnArrayOrAJsonObjectOfLists(): void
	{
		$module = new TAnalyticsModule();
		$module->setFunnels(['Checkout' => [' /cart ', '/checkout', 'event:purchase'], 'Trial' => [3 => '/pricing', 9 => 'event:trial_start']]);
		$this->assertSame(
			['Checkout' => ['/cart', '/checkout', 'event:purchase'], 'Trial' => ['/pricing', 'event:trial_start']],
			$module->getFunnels()
		);
		$module->setFunnels('{"Signup": ["/", " /signup ", "event:sign_up"]}');
		$this->assertSame(['Signup' => ['/', '/signup', 'event:sign_up']], $module->getFunnels());
		$module->setFunnels('');
		$this->assertSame([], $module->getFunnels());
	}

	public static function invalidFunnels(): array
	{
		return [
			'no JSON' => ['{"Checkout": ["/cart"'],
			'a JSON number' => ['7'],
			'a number' => [7],
			'steps that are text' => [['Checkout' => '/cart']],
			'no steps' => [['Checkout' => []]],
			'a step that is a number' => [['Checkout' => ['/cart', 2]]],
			'a step that is blank' => [['Checkout' => ['/cart', ' ']]],
			'a JSON step that is a list' => ['{"Checkout": ["/cart", ["/pay"]]}'],
		];
	}

	/**
	 * @dataProvider invalidFunnels
	 * @param mixed $value
	 */
	public function testInvalidFunnelsAreRefused(mixed $value): void
	{
		$module = new TAnalyticsModule();
		$module->setFunnels(['Kept' => ['/kept']]);
		try {
			$module->setFunnels($value);
			$this->fail('the funnels are refused');
		} catch (TInvalidDataValueException $e) {
			$this->assertSame('analytics_map_invalid', $e->getErrorCode());
			$this->assertStringContainsString('Funnels', $e->getMessage());
		}
		$this->assertSame(['Kept' => ['/kept']], $module->getFunnels());
	}

	public function testThePropertiesOfTheClassDocblockConfigureAModule(): void
	{
		$module = $this->createModule(['HeatMaps' => 'true', 'ViewRoles' => 'Administrator', 'RetentionDays' => '400']);
		$this->assertTrue($module->getHeatMaps());
		$this->assertSame(['Administrator'], $module->getViewRoles());
		$this->assertSame(400, $module->getRetentionDays());
		$this->assertSame('analytics', $module->getID());
	}
}
