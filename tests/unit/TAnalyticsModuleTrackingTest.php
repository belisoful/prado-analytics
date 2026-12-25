<?php

namespace belisoful\Analytics\Test\Unit;

use belisoful\Analytics\Data\TAnalyticsSchema;
use belisoful\Analytics\TAnalyticsHitKind;
use Prado\Web\UI\TPage;
use Prado\Web\UI\WebControls\TButton;

class TAnalyticsModuleTrackingTest extends ModuleTestCase
{
	private function button(string $id = 'Save'): TButton
	{
		$button = new TButton();
		$button->setID($id);
		return $button;
	}

	public function testAPageViewIsRecordedAsAHitOfASessionOfAVisitor(): void
	{
		$module = $this->createModule();
		$module->beginHit($this->app, null);
		$this->assertTrue($module->getIsTracking());
		$this->assertSame(ProbeAnalyticsModule::key(1), $module->getHitKey());
		$this->assertSame([], $this->rows($module, TAnalyticsSchema::HIT), 'the hit is held in memory until it is recorded');

		$module->recordHit($this->app, null);
		$this->assertTrue($module->getIsTracking());
		$this->assertSame(ProbeAnalyticsModule::key(1), $module->getHitKey());

		$hits = $this->rows($module, TAnalyticsSchema::HIT);
		$this->assertCount(1, $hits);
		$this->assertRow([
			'id' => 1,
			'hit_key' => ProbeAnalyticsModule::key(1),
			'session_id' => 1,
			'visitor' => ProbeAnalyticsModule::key(2),
			'at' => self::NOW,
			'day' => self::TODAY,
			'hour' => 12,
			'kind' => TAnalyticsHitKind::PageView,
			'path' => '/index.php?page=Home',
			'page' => 'Home',
			'title' => '',
			'prev_path' => '',
			'method' => 'GET',
			'status' => 200,
			'duration_ms' => 0,
			'target' => '',
			'parameter' => '',
		], $hits[0]);
		$this->assertRow([
			'id' => 1,
			'visitor' => ProbeAnalyticsModule::key(2),
			'user_id' => null,
			'started_at' => self::NOW,
			'last_at' => self::NOW,
			'day' => self::TODAY,
			'hour' => 12,
			'is_new' => 1,
			'pageviews' => 1,
			'hits' => 1,
			'events' => 0,
			'entry_path' => '/index.php?page=Home',
			'exit_path' => '/index.php?page=Home',
			'host' => 'shop.example',
		], $this->session($module));
		$this->assertSame([], $this->rows($module, TAnalyticsSchema::EVENT));
		$this->assertSame([], $this->logged());
	}

	public function testThePageTheMethodTheStatusAndTheDurationAreRecorded(): void
	{
		$module = $this->createModule();
		$this->service->pagePath = 'Shop.Cart';
		$this->request->method = 'POST';
		$this->response->status = 404;
		$this->clock->setMicrotime(self::NOW + 0.25);
		$this->assertRow([
			'page' => 'Shop.Cart',
			'method' => 'POST',
			'status' => 404,
			'duration_ms' => 250,
			'at' => self::NOW,
		], $this->hit($module));
	}

	public function testTheDurationIsCountedFromTheInitializationOfTheModule(): void
	{
		$module = $this->createModule([], false);
		$this->clock->setMicrotime(self::NOW + 1.5);
		$module->init(null);
		$this->clock->setMicrotime(self::NOW + 1.5 + 0.0426);
		$this->assertRow(['duration_ms' => 43, 'at' => self::NOW + 1], $this->hit($module));
	}

	public function testTheDurationIsNeverNegative(): void
	{
		$module = $this->createModule();
		$this->clock->setTime(self::NOW - 5);
		$this->assertRow(['duration_ms' => 0, 'at' => self::NOW - 5], $this->hit($module));
	}

	public function testThePageAndTheMethodAreHeldToTheirColumns(): void
	{
		$module = $this->createModule();
		$this->service->pagePath = \str_repeat('Section.', 20);
		$this->request->method = 'PROPPATCH';
		$this->assertRow([
			'page' => \substr(\str_repeat('Section.', 20), 0, 128),
			'method' => 'PROPPATC',
		], $this->hit($module));
	}

	public function testTheTitleOfThePageIsRecorded(): void
	{
		$module = $this->createModule();
		$page = $this->runPage($module, new FakePage());
		$page->setTitle("  Red\tshoes \n");
		$this->assertRow(['title' => 'Red shoes', 'kind' => TAnalyticsHitKind::PageView, 'target' => '', 'parameter' => ''], $this->hit($module));
	}

	public function testTheTitleOfAPageWithAHeadIsThatOfTheHead(): void
	{
		$module = $this->createModule();
		$page = $this->runPage($module, new FakePage([], true));
		$page->getHead()->setTitle('The shop');
		$this->assertRow(['title' => 'The shop'], $this->hit($module));
	}

	public function testAPostBackIsRecordedWithItsControlAndParameter(): void
	{
		$module = $this->createModule();
		$button = $this->button();
		$page = $this->runPage($module, new FakePage([$button]));
		$page->setTitle('Cart');
		$page->postBack = true;
		$page->target = $button;
		$page->parameter = " add:42\n";
		$this->request->method = 'POST';
		$this->assertRow([
			'kind' => TAnalyticsHitKind::PostBack,
			'target' => $button->getUniqueID(),
			'parameter' => 'add:42',
			'title' => 'Cart',
			'prev_path' => '',
			'method' => 'POST',
			'path' => '/index.php?page=Home',
		], $this->hit($module));
		$this->assertSame('Save', $button->getUniqueID());
		$this->assertRow(['pageviews' => 0, 'hits' => 1, 'entry_path' => '/index.php?page=Home', 'exit_path' => '/index.php?page=Home'], $this->session($module));
	}

	public function testAPostBackWithoutAControlHasNoTarget(): void
	{
		$module = $this->createModule();
		$page = $this->runPage($module, new FakePage());
		$page->postBack = true;
		$this->assertRow(['kind' => TAnalyticsHitKind::PostBack, 'target' => '', 'parameter' => ''], $this->hit($module));
	}

	public function testTheTargetAndTheParameterAreHeldToTheirColumns(): void
	{
		$module = $this->createModule();
		$button = $this->button(\str_repeat('Button', 30));
		$page = $this->runPage($module, new FakePage([$button]));
		$page->postBack = true;
		$page->target = $button;
		$page->parameter = \str_repeat('p', 200);
		$this->assertRow([
			'target' => \substr(\str_repeat('Button', 30), 0, 128),
			'parameter' => \str_repeat('p', 128),
		], $this->hit($module));
	}

	public function testPostBacksAreNotRecordedWithTrackPostBacksOff(): void
	{
		$module = $this->createModule(['TrackPostBacks' => 'false']);
		$page = $this->runPage($module, new FakePage());
		$page->postBack = true;
		$this->assertNull($this->hit($module));
		$this->assertFalse($module->getIsTracking());
		$this->assertNull($module->getHitKey());
		$this->assertSame([], $this->rows($module, TAnalyticsSchema::HIT));
		$this->assertSame([], $this->rows($module, TAnalyticsSchema::SESSION));

		$page->postBack = false;
		$this->assertRow(['kind' => TAnalyticsHitKind::PageView], $this->hit($module));
	}

	public function testACallbackIsNotRecordedUnlessTrackCallbacksIsOn(): void
	{
		$module = $this->createModule();
		$page = $this->runPage($module, new FakePage());
		$page->callback = true;
		$this->assertNull($this->hit($module));
		$this->assertFalse($module->getIsTracking());
		$this->assertSame([], $this->rows($module, TAnalyticsSchema::HIT));
		$this->assertSame([], $this->rows($module, TAnalyticsSchema::SESSION));
	}

	public function testARequestWhoseKindIsNotRecordedIsNotTrackedOnceItsPageIsKnown(): void
	{
		$module = $this->createModule(['TrackPostBacks' => 'false']);
		$page = $this->runPage($module, new FakePage());
		$module->beginHit($this->app, null);
		$this->assertTrue($module->getIsTracking());
		$this->assertSame(ProbeAnalyticsModule::key(1), $module->getHitKey());

		$page->postBack = true;
		$this->assertFalse($module->getIsTracking());
		$this->assertNull($module->getHitKey());

		$page->callback = true;
		$this->assertFalse($module->getIsTracking(), 'callbacks are not recorded by default');
		$this->assertNull($module->getHitKey());
		$module->setTrackCallbacks(true);
		$this->assertTrue($module->getIsTracking());
		$this->assertSame(ProbeAnalyticsModule::key(1), $module->getHitKey());
	}

	public function testACallbackIsRecordedWithItsControlAndParameter(): void
	{
		$module = $this->createModule(['TrackCallbacks' => 'true', 'TrackPostBacks' => 'false']);
		$button = $this->button('Refresh');
		$page = $this->runPage($module, new FakePage([$button]));
		$page->callback = true;
		$page->target = $button;
		$page->parameter = 'the postback parameter';
		$this->request->add(TPage::FIELD_CALLBACK_PARAMETER, ' {"page":2} ');
		$this->assertRow([
			'kind' => TAnalyticsHitKind::Callback,
			'target' => 'Refresh',
			'parameter' => '{"page":2}',
			'prev_path' => '',
		], $this->hit($module));
		$this->assertRow(['pageviews' => 0, 'hits' => 1], $this->session($module));
	}

	public function testACallbackWithoutAControlOrParameterHasNeither(): void
	{
		$module = $this->createModule(['TrackCallbacks' => 'true']);
		$page = $this->runPage($module, new FakePage());
		$page->callback = true;
		$this->assertRow(['kind' => TAnalyticsHitKind::Callback, 'target' => '', 'parameter' => ''], $this->hit($module));
	}

	public function testPageViewsAreNotRecordedWithTrackPageViewsOff(): void
	{
		$module = $this->createModule(['TrackPageViews' => 'false']);
		$this->assertNull($this->hit($module));
		$this->assertSame([], $this->rows($module, TAnalyticsSchema::HIT));

		$page = $this->runPage($module, new FakePage());
		$this->assertNull($this->hit($module));
		$page->postBack = true;
		$this->assertRow(['kind' => TAnalyticsHitKind::PostBack], $this->hit($module));
	}

	public function testALaterHitJoinsTheOpenSession(): void
	{
		$module = $this->createModule();
		$this->visit($module, 'Home');
		$this->returnCookie();

		$this->clock->setTime(self::NOW + 60);
		$second = $this->visit($module, 'Shop');
		$this->assertRow([
			'id' => 2,
			'hit_key' => ProbeAnalyticsModule::key(3),
			'session_id' => 1,
			'visitor' => ProbeAnalyticsModule::key(2),
			'at' => self::NOW + 60,
			'path' => '/index.php?page=Shop',
			'prev_path' => '/index.php?page=Home',
		], $second);
		$this->assertRow([
			'started_at' => self::NOW,
			'last_at' => self::NOW + 60,
			'pageviews' => 2,
			'hits' => 2,
			'is_new' => 1,
			'entry_path' => '/index.php?page=Home',
			'exit_path' => '/index.php?page=Shop',
		], $this->session($module));

		$page = $this->runPage($module, new FakePage());
		$page->postBack = true;
		$this->clock->setTime(self::NOW + 90);
		$third = $this->visit($module, 'Cart');
		$this->assertRow(['session_id' => 1, 'kind' => TAnalyticsHitKind::PostBack, 'prev_path' => '', 'path' => '/index.php?page=Cart'], $third);
		$this->assertRow([
			'last_at' => self::NOW + 90,
			'pageviews' => 2,
			'hits' => 3,
			'exit_path' => '/index.php?page=Shop',
		], $this->session($module));
		$this->assertCount(1, $this->response->sent, 'the visitor cookie is set once');
	}

	public function testASessionEndsAfterSessionTimeoutWithoutActivity(): void
	{
		$module = $this->createModule();
		$this->visit($module, 'Home');
		$this->returnCookie();

		$this->clock->setTime(self::NOW + 1800);
		$this->assertRow(['session_id' => 1], $this->visit($module, 'Shop'));

		$this->clock->setTime(self::NOW + 1800 + 1801);
		$this->assertRow(['session_id' => 2, 'prev_path' => '', 'visitor' => ProbeAnalyticsModule::key(2)], $this->visit($module, 'Cart'));

		$sessions = $this->rows($module, TAnalyticsSchema::SESSION);
		$this->assertCount(2, $sessions);
		$this->assertRow(['hits' => 2, 'pageviews' => 2, 'last_at' => self::NOW + 1800, 'exit_path' => '/index.php?page=Shop', 'is_new' => 1], $sessions[0]);
		$this->assertRow([
			'visitor' => ProbeAnalyticsModule::key(2),
			'started_at' => self::NOW + 3601,
			'last_at' => self::NOW + 3601,
			'hits' => 1,
			'pageviews' => 1,
			'is_new' => 0,
			'entry_path' => '/index.php?page=Cart',
			'exit_path' => '/index.php?page=Cart',
		], $sessions[1]);
	}

	public function testSessionTimeoutSetsTheSecondsASessionStaysOpen(): void
	{
		$module = $this->createModule(['SessionTimeout' => '120']);
		$this->visit($module, 'Home');
		$this->returnCookie();
		$this->clock->setTime(self::NOW + 120);
		$this->assertRow(['session_id' => 1], $this->visit($module, 'Shop'));
		$this->clock->setTime(self::NOW + 120 + 121);
		$this->assertRow(['session_id' => 2], $this->visit($module, 'Cart'));
	}

	public function testAnotherVisitorHasAnotherSession(): void
	{
		$module = $this->createModule();
		$this->visit($module, 'Home');
		$this->assertRow(['session_id' => 2, 'visitor' => ProbeAnalyticsModule::key(4), 'prev_path' => ''], $this->visit($module, 'Shop'));
		$sessions = $this->rows($module, TAnalyticsSchema::SESSION);
		$this->assertCount(2, $sessions);
		$this->assertSame(1, $sessions[1]['is_new']);
	}

	public function testTheUserWhoSignsInIsRecordedOnTheOpenSession(): void
	{
		$module = $this->createModule(['UserMode' => 'Name']);
		$this->visit($module, 'Home');
		$this->returnCookie();
		$this->assertNull($this->session($module)['user_id']);

		$this->login('ada');
		$this->visit($module, 'Account');
		$this->assertSame('ada', $this->session($module)['user_id']);

		$this->app->setUser(new FakeUser());
		$this->visit($module, 'Home');
		$this->assertRow(['user_id' => 'ada', 'hits' => 3], $this->session($module));
	}

	public function testAnotherUserOnTheSameBrowserStartsASessionOfTheirOwn(): void
	{
		$module = $this->createModule(['UserMode' => 'Name']);
		$this->login('ada');
		$this->visit($module, 'Home');
		$this->returnCookie();
		$this->login('grace');
		$this->visit($module, 'Account');
		$sessions = $this->rows($module, TAnalyticsSchema::SESSION);
		$this->assertSame(['ada', 'grace'], \array_column($sessions, 'user_id'));
		$this->assertSame([1, 1], \array_column($sessions, 'hits'));
		$this->assertSame($sessions[0]['visitor'], $sessions[1]['visitor']);
		$this->assertSame([1, 0], \array_column($sessions, 'is_new'));
		// Erasing one leaves the other whole.
		$module->eraseUser('ada');
		$this->assertSame(['grace'], \array_column($this->rows($module, TAnalyticsSchema::SESSION), 'user_id'));
		$this->assertCount(1, $this->rows($module, TAnalyticsSchema::HIT));
	}

	public function testRecordHitWritesTheHitOnce(): void
	{
		$module = $this->createModule();
		$module->beginHit($this->app, null);
		$module->recordHit($this->app, null);
		$this->clock->setTime(self::NOW + 5);
		$module->recordHit($this->app, null);
		$module->recordHit();
		$this->assertCount(1, $this->rows($module, TAnalyticsSchema::HIT));
		$this->assertRow(['hits' => 1, 'pageviews' => 1, 'last_at' => self::NOW], $this->session($module));
	}

	public function testRecordHitWithoutAHitWritesNothing(): void
	{
		$module = $this->createModule();
		$module->recordHit($this->app, null);
		$this->assertFalse($module->getIsTracking());
		$this->assertSame([], $this->rows($module, TAnalyticsSchema::HIT));
		$this->assertSame([], $this->rows($module, TAnalyticsSchema::SESSION));
		$this->assertSame([], $this->logged());
	}

	public function testEnabledOffRecordsNothing(): void
	{
		$this->assertNotRecorded($this->createModule(['Enabled' => 'false']));
	}

	public function testARequestOfAnotherServiceIsNotRecorded(): void
	{
		$module = $this->createModule();
		$this->app->setService(new ModuleOtherService());
		$this->assertNotRecorded($module);
		$this->assertSame([], $this->logged());
	}

	public function testAHitThatCannotBeWrittenIsLoggedAndNotThrown(): void
	{
		$module = $this->createModule(['AutoCreateTables' => 'false']);
		$module->beginHit($this->app, null);
		$this->assertTrue($module->getIsTracking());
		$module->recordHit($this->app, null);
		$this->assertLogged('The hit could not be recorded: ');
		$this->assertFalse($module->getIsTracking());
		$this->assertNull($module->getHitKey());
		$this->assertFalse($module->trackEvent('sign_up'));
	}

	public function testAHitThatFailsLeavesNoSessionBehind(): void
	{
		$module = $this->createModule();
		$this->visit($module, 'Home');

		// The next hit has the key of the first, which the unique index refuses.
		$module->keys = 0;
		$this->request->addCookie('_pa', \str_repeat('ab', 16));
		$this->visit($module, 'Shop');
		$this->assertLogged('The hit could not be recorded: ');
		$hits = $this->rows($module, TAnalyticsSchema::HIT);
		$this->assertCount(1, $hits);
		$this->assertSame('/index.php?page=Home', $hits[0]['path']);
		$this->assertRow(['visitor' => ProbeAnalyticsModule::key(2), 'hits' => 1], $this->session($module));
	}

	public function testAHitThatCannotBeStartedIsLoggedAndNotThrown(): void
	{
		$consent = new ModuleConsent();
		$consent->fail = true;
		$this->addModule('consent', $consent);
		$module = $this->createModule(['ConsentModule' => 'consent']);
		$this->assertNotRecorded($module);
		$this->assertLogged('The hit could not be started: the consent cannot be read');
	}

	public function testTheSessionRecordsTheClient(): void
	{
		$this->assertRow([
			'device' => 'desktop',
			'browser' => 'Chrome',
			'browser_version' => '131',
			'os' => 'macOS',
			'os_version' => '10.15',
			'language' => 'en-us',
			'country' => '',
			'ip' => null,
			'screen' => '',
			'viewport' => '',
			'timezone' => '',
			'engaged_ms' => 0,
		], $this->sessionOf());
	}

	public function testTheClientHintsOfTheRequestAreRead(): void
	{
		$this->request->agent = 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Mobile Safari/537.36';
		$this->request->headers = [
			'Sec-CH-UA' => '"Microsoft Edge";v="131", "Chromium";v="131", "Not_A Brand";v="24"',
			'Sec-CH-UA-Mobile' => '?1',
			'Sec-CH-UA-Platform' => '"Android"',
			'Sec-CH-UA-Platform-Version' => '"14.0.0"',
		];
		$this->assertRow([
			'device' => 'mobile',
			'browser' => 'Edge',
			'browser_version' => '131',
			'os' => 'Android',
			'os_version' => '14',
		], $this->sessionOf());
	}

	public function testTheSessionOfAnAutomatedClientNamesIt(): void
	{
		$this->request->agent = 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)';
		$this->assertRow(['device' => 'bot', 'browser' => 'Googlebot', 'browser_version' => '', 'os' => ''], $this->sessionOf(['TrackBots' => 'true']));
	}

	public function testTheSessionRecordsTheFirstLanguage(): void
	{
		$this->request->languages = ['de-AT', 'de', 'en'];
		$this->assertSame('de-AT', $this->sessionOf()['language']);
	}

	public function testALanguageTagOfDigitsIsRecordedAsText(): void
	{
		$this->request->languages = [419, 'es'];
		$this->assertSame('419', $this->sessionOf()['language']);
	}

	public function testTheLanguageIsEmptyWithoutOneAndHeldToItsColumn(): void
	{
		$module = $this->createModule();
		$this->request->languages = [];
		$this->visit($module, 'Home');
		$this->request->languages = ['x-a-very-long-private-language-tag'];
		$this->visit($module, 'Home');
		$sessions = $this->rows($module, TAnalyticsSchema::SESSION);
		$this->assertSame('', $sessions[0]['language']);
		$this->assertSame('x-a-very-long-pr', $sessions[1]['language']);
	}

	public function testTheHostIsThatOfTheHostHeaderElseTheServerName(): void
	{
		$module = $this->createModule();
		$this->visit($module, 'Home');
		$this->request->headers = ['Host' => 'WWW.Shop.Example:8443'];
		$this->visit($module, 'Home');
		$sessions = $this->rows($module, TAnalyticsSchema::SESSION);
		$this->assertSame('shop.example', $sessions[0]['host']);
		$this->assertSame('www.shop.example:8443', $sessions[1]['host']);
	}

	public function testADirectVisitHasNoSource(): void
	{
		$this->assertRow([
			'referrer_host' => '',
			'referrer_path' => '',
			'source' => '(direct)',
			'medium' => '(none)',
			'campaign' => '',
			'term' => '',
			'content' => '',
			'channel' => 'Direct',
		], $this->sessionOf());
	}

	public function testTheSourceIsReadFromTheReferrer(): void
	{
		$this->request->referrer = 'https://www.google.com/search?q=red+shoes';
		$this->assertRow([
			'referrer_host' => 'www.google.com',
			'referrer_path' => '/search',
			'source' => 'google',
			'medium' => 'organic',
			'term' => 'red shoes',
			'channel' => 'Organic Search',
		], $this->sessionOf());
	}

	public function testTheSourceIsReadFromTheCampaignParameters(): void
	{
		$module = $this->createModule();
		$this->request->referrer = 'https://news.example.org/issue/7';
		$this->visit($module, 'Home', [
			'utm_source' => 'Newsletter',
			'utm_medium' => 'Email',
			'utm_campaign' => 'spring',
			'utm_term' => 'sandals',
			'utm_content' => 'header',
		]);
		$this->assertRow([
			'referrer_host' => 'news.example.org',
			'referrer_path' => '/issue/7',
			'source' => 'newsletter',
			'medium' => 'email',
			'campaign' => 'spring',
			'term' => 'sandals',
			'content' => 'header',
			'channel' => 'Email',
			'entry_path' => '/index.php?page=Home',
		], $this->session($module));
	}

	public function testAReferrerOnTheHostOfTheRequestIsNoSource(): void
	{
		$this->request->referrer = 'https://www.shop.example/index.php?page=Shop';
		$this->assertRow(['source' => '(direct)', 'medium' => '(none)', 'channel' => 'Direct', 'referrer_host' => '', 'referrer_path' => ''], $this->sessionOf());
	}

	public function testAReferrerOnAnotherHostIsAReferral(): void
	{
		$this->request->referrer = 'https://checkout.example/cart';
		$this->assertRow([
			'source' => 'checkout.example',
			'medium' => 'referral',
			'channel' => 'Referral',
			'referrer_host' => 'checkout.example',
			'referrer_path' => '/cart',
		], $this->sessionOf());
	}

	public function testAReferrerOnAnInternalHostIsNoSource(): void
	{
		$this->request->referrer = 'https://checkout.example/cart';
		$this->assertRow(
			['source' => '(direct)', 'medium' => '(none)', 'channel' => 'Direct', 'referrer_host' => '', 'referrer_path' => ''],
			$this->sessionOf(['InternalHosts' => 'pay.example, checkout.example'])
		);
	}

	public function testTheSourceOfASessionIsThatOfItsFirstHit(): void
	{
		$module = $this->createModule();
		$this->request->referrer = 'https://www.google.com/';
		$this->visit($module, 'Home');
		$this->returnCookie();
		$this->request->referrer = 'https://news.example.org/';
		$this->visit($module, 'Shop', ['utm_source' => 'partner']);
		$this->assertRow(['source' => 'google', 'medium' => 'organic', 'hits' => 2], $this->session($module));
	}
}
