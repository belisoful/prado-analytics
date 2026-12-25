<?php

namespace belisoful\Analytics\Test\Unit;

use belisoful\Analytics\Data\TAnalyticsSchema;
use belisoful\Analytics\TAnalyticsModule;

class TAnalyticsModuleScriptsTest extends ModuleTestCase
{
	private const TRACKER = 'PradoAnalyticsConfig';

	private const MANAGER = 'PradoAnalyticsManagerConfig';

	/**
	 * Runs a page request up to the registration of its scripts.
	 * @param TAnalyticsModule $module the module
	 * @param FakePage $page the page
	 * @return FakePage the page, after OnPreRenderComplete
	 */
	private function prerender(TAnalyticsModule $module, FakePage $page): FakePage
	{
		$module->beginHit($this->app, null);
		$this->runPage($module, $page);
		$page->onPreRenderComplete(null);
		return $page;
	}

	private function assetPath(string $file): string
	{
		return \dirname((string) (new \ReflectionClass(TAnalyticsModule::class))->getFileName())
			. DIRECTORY_SEPARATOR . 'Controls' . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . $file;
	}

	private function admin(): void
	{
		$this->login('ada', ['Administrator']);
	}

	public function testThePageOfThePageServiceGetsTheScriptRegistration(): void
	{
		$module = $this->createModule();
		$module->attachPageServiceHandler($this->app, null);
		$page = new FakePage();
		$this->assertSame(0, $page->getEventHandlers('OnPreRenderComplete')->getCount());
		$this->service->onPreRunPage($page);
		$this->assertSame([[$module, 'registerPageScripts']], $page->getEventHandlers('OnPreRenderComplete')->toArray());
	}

	public function testWhatIsNoPageGetsNoScripts(): void
	{
		$module = $this->createModule();
		$module->beginHit($this->app, null);
		$module->preRunPage($this->service, 'no page');
		$module->preRunPage($this->service, null);
		$module->registerPageScripts(null, null);
		$this->assertSame([], $this->assets->published);
		$this->assertSame([], $this->logged());
	}

	public function testTheTrackerIsRegisteredInTheHeadOfAPageThatHasOne(): void
	{
		$module = $this->createModule();
		$page = $this->prerender($module, new FakePage([], true));
		$scripts = $page->getClientScript();
		$this->assertTrue($scripts->isHeadScriptRegistered('prado-analytics'));
		$this->assertTrue($scripts->isHeadScriptFileRegistered('prado-analytics'));
		$this->assertFalse($scripts->isBeginScriptRegistered('prado-analytics'));
		$this->assertFalse($scripts->isScriptFileRegistered('prado-analytics'));
		$this->assertSame([
			'url' => '/index.php?analytics=collect',
			'key' => ProbeAnalyticsModule::key(1),
			'path' => '/index.php?page=Home',
			'heat' => [],
		], $this->configOf($this->rendered($page, 'HeadScripts'), self::TRACKER));
		$this->assertMatchesRegularExpression('#<script src="/assets/analytics\.js"[^>]*\sasync\b#', $this->rendered($page, 'HeadScriptFiles'));
		$this->assertSame([$this->assetPath('analytics.js')], $this->assets->published);
		$this->assertFileExists($this->assets->published[0]);

		$this->assertFalse($scripts->isHeadScriptRegistered('prado-analytics-manager'), 'a guest gets no manager');
		$this->assertFalse($scripts->isHeadScriptFileRegistered('prado-analytics-manager'));
		$this->assertSame([], $this->logged());
	}

	public function testTheTrackerIsRegisteredInTheFormOfAPageWithoutAHead(): void
	{
		$module = $this->createModule();
		$page = $this->prerender($module, new FakePage());
		$scripts = $page->getClientScript();
		$this->assertTrue($scripts->isBeginScriptRegistered('prado-analytics'));
		$this->assertTrue($scripts->isScriptFileRegistered('prado-analytics'));
		$this->assertFalse($scripts->isHeadScriptRegistered('prado-analytics'));
		$this->assertFalse($scripts->isHeadScriptFileRegistered('prado-analytics'));
		$this->assertSame([
			'url' => '/index.php?analytics=collect',
			'key' => ProbeAnalyticsModule::key(1),
			'path' => '/index.php?page=Home',
			'heat' => [],
		], $this->configOf($this->rendered($page, 'BeginScripts'), self::TRACKER));
		$this->assertStringContainsString('<script src="/assets/analytics.js"', $this->rendered($page, 'ScriptFilesBegin'));
		$this->assertFalse($scripts->isBeginScriptRegistered('prado-analytics-manager'));
	}

	public function testTheKeyOfTheTrackerIsThatOfTheHitThatIsThenWritten(): void
	{
		$module = $this->createModule(['QueryParameters' => 'id']);
		$this->request->query = ['page' => 'Shop.Item', 'id' => '7'];
		$this->request->uri = '/index.php?page=Shop.Item&id=7';
		$page = $this->prerender($module, new FakePage());
		$config = $this->configOf($this->rendered($page, 'BeginScripts'), self::TRACKER);
		$module->recordHit($this->app, null);
		$hits = $this->rows($module, TAnalyticsSchema::HIT);
		$this->assertCount(1, $hits);
		$this->assertSame($hits[0]['hit_key'], $config['key']);
		$this->assertSame($hits[0]['path'], $config['path']);
		$this->assertSame('/index.php?page=Shop.Item&id=7', $config['path']);
	}

	public function testTheTrackerReportsToTheServiceOfServiceID(): void
	{
		$module = $this->createModule(['ServiceID' => 'stats']);
		$page = $this->prerender($module, new FakePage());
		$this->assertSame('/index.php?stats=collect', $this->configOf($this->rendered($page, 'BeginScripts'), self::TRACKER)['url']);
	}

	public function testClientTrackingOffRegistersNoTracker(): void
	{
		$module = $this->createModule(['ClientTracking' => 'false']);
		$page = $this->prerender($module, new FakePage([], true));
		$this->assertFalse($page->getClientScript()->isHeadScriptRegistered('prado-analytics'));
		$this->assertFalse($page->getClientScript()->isHeadScriptFileRegistered('prado-analytics'));
		$this->assertSame([], $this->assets->published);
		$module->recordHit($this->app, null);
		$this->assertCount(1, $this->rows($module, TAnalyticsSchema::HIT), 'the request is still recorded on the server');
	}

	public function testARequestThatIsNotRecordedGetsNoTracker(): void
	{
		$this->request->headers = ['DNT' => '1'];
		$module = $this->createModule();
		$page = $this->prerender($module, new FakePage());
		$this->assertFalse($page->getClientScript()->isBeginScriptRegistered('prado-analytics'));
		$this->assertFalse($page->getClientScript()->isScriptFileRegistered('prado-analytics'));
		$this->assertSame([], $this->assets->published);
	}

	public function testAPostBackGetsTheTrackerWhenPostBacksAreRecorded(): void
	{
		$module = $this->createModule();
		$page = new FakePage();
		$page->postBack = true;
		$this->prerender($module, $page);
		$this->assertSame(ProbeAnalyticsModule::key(1), $this->configOf($this->rendered($page, 'BeginScripts'), self::TRACKER)['key']);
	}

	public function testAPostBackGetsNoTrackerWhenPostBacksAreNotRecorded(): void
	{
		$module = $this->createModule(['TrackPostBacks' => 'false']);
		$page = new FakePage();
		$page->postBack = true;
		$this->prerender($module, $page);
		$this->assertFalse($page->getClientScript()->isBeginScriptRegistered('prado-analytics'));
		$this->assertSame([], $this->assets->published);
	}

	public function testACallbackRegistersNothing(): void
	{
		$this->admin();
		$module = $this->createModule(['TrackCallbacks' => 'true']);
		$page = new FakePage([], true);
		$page->callback = true;
		$this->prerender($module, $page);
		$scripts = $page->getClientScript();
		foreach (['prado-analytics', 'prado-analytics-manager'] as $key) {
			$this->assertFalse($scripts->isHeadScriptRegistered($key));
			$this->assertFalse($scripts->isHeadScriptFileRegistered($key));
			$this->assertFalse($scripts->isBeginScriptRegistered($key));
			$this->assertFalse($scripts->isScriptFileRegistered($key));
		}
		$this->assertSame([], $this->assets->published);
		$module->recordHit($this->app, null);
		$this->assertCount(1, $this->rows($module, TAnalyticsSchema::HIT));
	}

	public function testTheManagerIsRegisteredForAUserWhoViewsTheReports(): void
	{
		$this->admin();
		$module = $this->createModule(['DashboardUrl' => ' /index.php?page=Admin.Analytics ', 'HeatMaps' => 'true']);
		$page = $this->prerender($module, new FakePage([], true));
		$scripts = $page->getClientScript();
		$this->assertTrue($scripts->isHeadScriptRegistered('prado-analytics-manager'));
		$this->assertTrue($scripts->isHeadScriptFileRegistered('prado-analytics-manager'));
		$head = $this->rendered($page, 'HeadScripts');
		$this->assertSame([
			'url' => '/index.php?analytics=report',
			'optOutUrl' => '/index.php?analytics=optout',
			'path' => '/index.php?page=Home',
			'dashboard' => '/index.php?page=Admin.Analytics',
			'tracking' => true,
			'optedOut' => false,
			'heatMaps' => true,
			'token' => FakeRequest::TOKEN,
		], $this->configOf($head, self::MANAGER));
		$this->assertSame(ProbeAnalyticsModule::key(1), $this->configOf($head, self::TRACKER)['key']);
		$this->assertMatchesRegularExpression('#<script src="/assets/analytics-manager\.js"[^>]*\sasync\b#', $this->rendered($page, 'HeadScriptFiles'));
		$this->assertSame([$this->assetPath('analytics.js'), $this->assetPath('analytics-manager.js')], $this->assets->published);
		$this->assertFileExists($this->assets->published[1]);
	}

	public function testTheManagerIsRegisteredInTheFormOfAPageWithoutAHead(): void
	{
		$this->admin();
		$module = $this->createModule();
		$page = $this->prerender($module, new FakePage());
		$scripts = $page->getClientScript();
		$this->assertTrue($scripts->isBeginScriptRegistered('prado-analytics-manager'));
		$this->assertTrue($scripts->isScriptFileRegistered('prado-analytics-manager'));
		$this->assertFalse($scripts->isHeadScriptRegistered('prado-analytics-manager'));
		$config = $this->configOf($this->rendered($page, 'BeginScripts'), self::MANAGER);
		$this->assertSame('', $config['dashboard']);
		$this->assertFalse($config['heatMaps']);
		$files = $this->rendered($page, 'ScriptFilesBegin');
		$this->assertStringContainsString('<script src="/assets/analytics.js"', $files);
		$this->assertStringContainsString('<script src="/assets/analytics-manager.js"', $files);
	}

	public function testShowManagerOffRegistersNoManager(): void
	{
		$this->admin();
		$module = $this->createModule(['ShowManager' => 'false']);
		$page = $this->prerender($module, new FakePage());
		$this->assertFalse($page->getClientScript()->isBeginScriptRegistered('prado-analytics-manager'));
		$this->assertFalse($page->getClientScript()->isScriptFileRegistered('prado-analytics-manager'));
		$this->assertTrue($page->getClientScript()->isBeginScriptRegistered('prado-analytics'));
		$this->assertSame([$this->assetPath('analytics.js')], $this->assets->published);
	}

	public function testAUserWhoDoesNotViewTheReportsGetsNoManager(): void
	{
		$this->login('grace', ['Editor']);
		$module = $this->createModule();
		$page = $this->prerender($module, new FakePage());
		$this->assertFalse($page->getClientScript()->isBeginScriptRegistered('prado-analytics-manager'));
		$this->assertTrue($page->getClientScript()->isBeginScriptRegistered('prado-analytics'));
	}

	public function testTheManagerOfARequestThatIsNotRecordedSaysSo(): void
	{
		$this->admin();
		$this->request->addCookie('_pa_optout', '1');
		$this->request->uri = '/index.php?page=Shop&ref=home';
		$this->request->query = ['page' => 'Shop', 'ref' => 'home'];
		$module = $this->createModule(['ClientTracking' => 'false']);
		$page = $this->prerender($module, new FakePage());
		$this->assertFalse($page->getClientScript()->isBeginScriptRegistered('prado-analytics'));
		$this->assertSame([
			'url' => '/index.php?analytics=report',
			'optOutUrl' => '/index.php?analytics=optout',
			'path' => '/index.php?page=Shop',
			'dashboard' => '',
			'tracking' => false,
			'optedOut' => true,
			'heatMaps' => false,
			'token' => FakeRequest::TOKEN,
		], $this->configOf($this->rendered($page, 'BeginScripts'), self::MANAGER));
		$this->assertSame([$this->assetPath('analytics-manager.js')], $this->assets->published);
	}

	public function testTheManagerIsRegisteredOnAPostBack(): void
	{
		$this->admin();
		$module = $this->createModule();
		$page = new FakePage();
		$page->postBack = true;
		$this->prerender($module, $page);
		$this->assertTrue($page->getClientScript()->isBeginScriptRegistered('prado-analytics-manager'));
		$this->assertTrue($this->configOf($this->rendered($page, 'BeginScripts'), self::MANAGER)['tracking']);
	}

	public function testTheManagerOfAPostBackThatIsNotRecordedSaysSo(): void
	{
		$this->admin();
		$module = $this->createModule(['TrackPostBacks' => 'false']);
		$page = new FakePage();
		$page->postBack = true;
		$this->prerender($module, $page);
		$config = $this->configOf($this->rendered($page, 'BeginScripts'), self::MANAGER);
		$this->assertFalse($config['tracking']);
		$this->assertSame('/index.php?page=Home', $config['path']);
		$this->assertFalse($page->getClientScript()->isBeginScriptRegistered('prado-analytics'));
	}

	public function testHeatMapsOffCollectNoCells(): void
	{
		$module = $this->createModule(['HeatMapKinds' => 'click,scroll,move']);
		$module->sampled = true;
		$page = $this->prerender($module, new FakePage());
		$this->assertSame([], $this->configOf($this->rendered($page, 'BeginScripts'), self::TRACKER)['heat']);
	}

	public function testHeatMapsCollectTheKindsOfHeatMapKinds(): void
	{
		$module = $this->createModule(['HeatMaps' => 'true']);
		$page = $this->prerender($module, new FakePage());
		$this->assertSame(['click', 'scroll'], $this->configOf($this->rendered($page, 'BeginScripts'), self::TRACKER)['heat']);
	}

	public function testHeatMapKindsNameTheKindsCollected(): void
	{
		$module = $this->createModule(['HeatMaps' => 'true', 'HeatMapKinds' => 'click,scroll,move']);
		$page = $this->prerender($module, new FakePage());
		$this->assertSame(['click', 'scroll', 'move'], $this->configOf($this->rendered($page, 'BeginScripts'), self::TRACKER)['heat']);
	}

	public function testAPageViewOutsideTheSampleCollectsNoCells(): void
	{
		$module = $this->createModule(['HeatMaps' => 'true', 'HeatMapSampleRate' => '0.5']);
		$module->sampled = false;
		$page = $this->prerender($module, new FakePage());
		$this->assertSame([], $this->configOf($this->rendered($page, 'BeginScripts'), self::TRACKER)['heat']);
		$this->assertTrue($module->getHeatMaps());
	}

	public function testAPageViewInsideTheSampleCollectsCells(): void
	{
		$module = $this->createModule(['HeatMaps' => 'true', 'HeatMapSampleRate' => '0.5', 'HeatMapKinds' => 'move']);
		$module->sampled = true;
		$page = $this->prerender($module, new FakePage());
		$this->assertSame(['move'], $this->configOf($this->rendered($page, 'BeginScripts'), self::TRACKER)['heat']);
	}

	public function testASampleRateOfZeroCollectsNoCellsAndOfOneAll(): void
	{
		$module = $this->createModule(['HeatMaps' => 'true', 'HeatMapSampleRate' => '0']);
		$module->beginHit($this->app, null);
		$this->assertSame([], $module->getTrackerConfig()['heat']);
		$module->setHeatMapSampleRate(1);
		$this->assertSame(['click', 'scroll'], $module->getTrackerConfig()['heat']);
	}

	public function testTheSampleIsDrawnByTheRate(): void
	{
		$module = $this->createProbe();
		$this->assertTrue($module->draw(1.0));
		$this->assertTrue($module->draw(2.0));
		$this->assertFalse($module->draw(0.0));
		$this->assertFalse($module->draw(-1.0));
		// Every draw is one of a million numbers below a million.
		$this->assertTrue($module->draw(0.9999995));
		$module->sampled = false;
		$this->assertFalse($module->draw(1.0));
	}

	public function testAFailureToRegisterIsLoggedAndNotThrown(): void
	{
		$this->admin();
		$module = $this->createModule();
		$this->assets->fail = true;
		$page = $this->prerender($module, new FakePage([], true));
		$this->assertLogged('The analytics scripts could not be registered: the assets cannot be published');
		$this->assertFalse($page->getClientScript()->isHeadScriptFileRegistered('prado-analytics'));
		$module->recordHit($this->app, null);
		$this->assertCount(1, $this->rows($module, TAnalyticsSchema::HIT), 'the request is still recorded');
	}

	public function testTheConfigurationsWithoutAHit(): void
	{
		$module = $this->createModule(['HeatMaps' => 'true']);
		$this->assertSame(['url' => '/index.php?analytics=collect', 'key' => '', 'path' => '', 'heat' => []], $module->getTrackerConfig());
		$this->assertSame([
			'url' => '/index.php?analytics=report',
			'optOutUrl' => '/index.php?analytics=optout',
			'path' => '/index.php?page=Home',
			'dashboard' => '',
			'tracking' => false,
			'optedOut' => false,
			'heatMaps' => true,
			'token' => FakeRequest::TOKEN,
		], $module->getManagerConfig());
	}

	public function testTheConfigurationsOfAWrittenHit(): void
	{
		$module = $this->createModule();
		$this->visit($module, 'Shop');
		$this->request->uri = '/index.php?page=Other';
		$this->request->query = ['page' => 'Other'];
		$tracker = $module->getTrackerConfig();
		$this->assertSame(ProbeAnalyticsModule::key(1), $tracker['key']);
		$this->assertSame('/index.php?page=Shop', $tracker['path']);
		$manager = $module->getManagerConfig();
		$this->assertTrue($manager['tracking']);
		$this->assertSame('/index.php?page=Shop', $manager['path']);
	}

	public function testRegisterScriptFileRegistersAFileOfThePackage(): void
	{
		$module = $this->createModule();
		$withHead = (new FakePage([], true))->runInit();
		$module->registerScriptFile($withHead, 'dashboard', 'analytics-dashboard.js');
		$this->assertTrue($withHead->getClientScript()->isHeadScriptFileRegistered('dashboard'));
		$this->assertFalse($withHead->getClientScript()->isScriptFileRegistered('dashboard'));
		$this->assertMatchesRegularExpression('#<script src="/assets/analytics-dashboard\.js"[^>]*\sasync\b#', $this->rendered($withHead, 'HeadScriptFiles'));

		$without = (new FakePage())->runInit();
		$module->registerScriptFile($without, 'dashboard', 'analytics-dashboard.js');
		$this->assertTrue($without->getClientScript()->isScriptFileRegistered('dashboard'));
		$this->assertFalse($without->getClientScript()->isHeadScriptFileRegistered('dashboard'));
		$this->assertStringContainsString('<script src="/assets/analytics-dashboard.js"', $this->rendered($without, 'ScriptFilesBegin'));

		$this->assertSame([$this->assetPath('analytics-dashboard.js'), $this->assetPath('analytics-dashboard.js')], $this->assets->published);
		$this->assertFileExists($this->assets->published[0]);
	}

	public function testRegisterScriptAssignsTheConfigurationToAGlobal(): void
	{
		$module = $this->createModule();
		$page = (new FakePage())->runInit();
		$config = ['text' => "</script><b>\"'", 'list' => [1, 2], 'on' => true, 'nothing' => null];
		$module->registerScript($page, 'custom', 'analytics.js', 'CustomConfig', $config);
		$this->assertTrue($page->getClientScript()->isBeginScriptRegistered('custom'));
		$this->assertTrue($page->getClientScript()->isScriptFileRegistered('custom'));
		$markup = $this->rendered($page, 'BeginScripts');
		$this->assertSame($config, $this->configOf($markup, 'CustomConfig'));
		$this->assertSame(1, \substr_count($markup, '</script>'), 'the configuration cannot end the script block');
	}
}
