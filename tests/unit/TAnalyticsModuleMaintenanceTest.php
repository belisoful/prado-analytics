<?php

namespace belisoful\Analytics\Test\Unit;

use belisoful\Analytics\Data\TAnalyticsSchema;
use belisoful\Analytics\Data\TAnalyticsStore;
use belisoful\Analytics\Report\TAnalyticsFilter;
use belisoful\Analytics\Report\TAnalyticsReport;
use belisoful\Analytics\TAnalyticsHeatKind;
use belisoful\Analytics\TAnalyticsModule;
use Prado\Exceptions\TInvalidDataValueException;
use Prado\Util\Cron\TCronTaskInfo;

class TAnalyticsModuleMaintenanceTest extends ModuleTestCase
{
	private const DAY = 86400;

	/**
	 * Records a visit with an event and a heat-map cell at each of the given ages.
	 * @param TAnalyticsModule $module the module
	 * @param int[] $ages the ages of the visits, in days
	 */
	private function recordAt(TAnalyticsModule $module, array $ages): void
	{
		foreach ($ages as $age) {
			$time = self::NOW - $age * self::DAY;
			$this->clock->setTime($time);
			$this->visit($module, 'Day' . $age);
			$module->trackEvent('seen', 'day ' . $age);
			$module->getStore()->addHeat('/index.php?page=Day' . $age, $module->dayOf($time), TAnalyticsHeatKind::Click, 0, '', 1, 2);
		}
		$this->clock->setTime(self::NOW);
	}

	private function counts(TAnalyticsModule $module): array
	{
		$counts = [];
		foreach (TAnalyticsSchema::getTables() as $table) {
			$counts[$table] = \count($this->rows($module, $table));
		}
		return $counts;
	}

	public function testRowsAreKeptWithoutRetentionDays(): void
	{
		$module = $this->createModule();
		$this->recordAt($module, [900, 0]);
		$this->assertSame(0, $module->purge());
		$this->assertSame(0, $module->purge(0));
		$this->assertSame(0, $module->purge(-5));
		$this->assertSame(['session' => 2, 'hit' => 2, 'event' => 2, 'heat' => 2], $this->counts($module));
	}

	public function testPurgeDeletesTheRowsOlderThanRetentionDays(): void
	{
		$module = $this->createModule(['RetentionDays' => '30']);
		$this->recordAt($module, [45, 31, 30, 29, 0]);
		$this->assertSame(['session' => 5, 'hit' => 5, 'event' => 5, 'heat' => 5], $this->counts($module));

		$this->assertSame(8, $module->purge(), 'two sessions, hits, events and heat-map cells');
		$this->assertSame(['session' => 3, 'hit' => 3, 'event' => 3, 'heat' => 3], $this->counts($module));
		$this->assertSame(
			['/index.php?page=Day30', '/index.php?page=Day29', '/index.php?page=Day0'],
			\array_column($this->rows($module, TAnalyticsSchema::HIT), 'path')
		);
		$this->assertSame(['day 30', 'day 29', 'day 0'], \array_column($this->rows($module, TAnalyticsSchema::EVENT), 'label'));
		$this->assertSame(
			[self::TODAY - 30, self::TODAY - 29, self::TODAY],
			\array_column($this->rows($module, TAnalyticsSchema::HEAT), 'day')
		);
		$this->assertSame(0, $module->purge(), 'nothing is left to delete');
	}

	public function testPurgeTakesTheDaysItIsGiven(): void
	{
		$module = $this->createModule(['RetentionDays' => '400']);
		$this->recordAt($module, [45, 10, 0]);
		$this->assertSame(0, $module->purge());
		$this->assertSame(4, $module->purge(20));
		$this->assertSame(4, $module->purge(1));
		$this->assertSame(['session' => 1, 'hit' => 1, 'event' => 1, 'heat' => 1], $this->counts($module));
	}

	public function testASessionThatIsStillActiveIsKeptWithItsRecentRows(): void
	{
		$module = $this->createModule(['SessionTimeout' => (string) (40 * self::DAY)]);
		$this->clock->setTime(self::NOW - 31 * self::DAY);
		$this->visit($module, 'Old');
		$this->returnCookie();
		$this->clock->setTime(self::NOW);
		$this->visit($module, 'New');
		$this->assertSame(1, $module->purge(30), 'the old hit');
		$this->assertRow(['hits' => 2, 'last_at' => self::NOW], $this->session($module));
		$this->assertSame(['/index.php?page=New'], \array_column($this->rows($module, TAnalyticsSchema::HIT), 'path'));
	}

	public function testTheCronTaskRunsPurge(): void
	{
		$module = $this->createModule(['RetentionDays' => '30']);
		$info = $module->fxGetCronTaskInfos($this->app, null);
		$this->assertInstanceOf(TCronTaskInfo::class, $info);
		$this->assertSame('analyticspurge', $info->getName());
		$this->assertSame('analytics->purge', $info->getTask());
		$this->assertSame('analytics', $info->getModuleId());
		$this->assertSame('Analytics purge', $info->getTitle());
		$this->assertSame('Deletes the analytics rows older than RetentionDays.', $info->getDescription());
	}

	public function testTheCronTaskNamesTheModuleByItsId(): void
	{
		$module = new TAnalyticsModule();
		$module->setID('stats');
		$info = $module->fxGetCronTaskInfos(null, null);
		$this->assertSame('stats->purge', $info->getTask());
		$this->assertSame('stats', $info->getModuleId());
	}

	public function testEraseUserDeletesEverySessionOfAUserByName(): void
	{
		$module = $this->createModule(['UserMode' => 'Name']);
		$this->login('ada');
		$this->visit($module, 'Home');
		$module->trackEvent('sign_in');
		$this->returnCookie();
		$this->visit($module, 'Account');
		$this->clock->setTime(self::NOW + 2 * self::DAY);
		$this->visit($module, 'Home');
		// Another browser, and then a third.
		$this->request->getCookies()->clear();
		$this->login('grace');
		$this->visit($module, 'Home');
		$module->trackEvent('sign_in');
		$this->request->getCookies()->clear();
		$this->app->setUser(new FakeUser());
		$this->visit($module, 'Home');
		$this->assertSame(['session' => 4, 'hit' => 5, 'event' => 2, 'heat' => 0], $this->counts($module));

		$this->assertSame(0, $module->eraseUser(''));
		$this->assertSame(0, $module->eraseUser('linus'));
		$this->assertSame(6, $module->eraseUser('ada'), 'two sessions, three hits and one event');
		$this->assertSame(['session' => 2, 'hit' => 2, 'event' => 1, 'heat' => 0], $this->counts($module));
		$this->assertSame(['grace', null], \array_column($this->rows($module, TAnalyticsSchema::SESSION), 'user_id'));
		$this->assertSame(0, $module->eraseUser('ada'));
	}

	public function testEraseUserFindsTheDigestOfAUser(): void
	{
		$module = $this->createModule();
		$this->login('Ada');
		$this->visit($module, 'Home');
		$this->request->getCookies()->clear();
		$this->login('grace');
		$this->visit($module, 'Home');
		$this->assertSame(2, $module->eraseUser('ADA'), 'the digest is that of the name in any case');
		$sessions = $this->rows($module, TAnalyticsSchema::SESSION);
		$this->assertCount(1, $sessions);
		$this->assertSame($module->resolveUserId(new FakeUser('grace', false)), $sessions[0]['user_id']);
	}

	public function testEraseUserDeletesNothingWithUserModeNone(): void
	{
		$module = $this->createModule(['UserMode' => 'None']);
		$this->login('ada');
		$this->visit($module, 'Home');
		$this->assertSame(0, $module->eraseUser('ada'));
		$this->assertSame(['session' => 1, 'hit' => 1, 'event' => 0, 'heat' => 0], $this->counts($module));
	}

	public function testTheStoreWritesTheTablesOfThePrefixOnTheConnectionOfTheModule(): void
	{
		$module = $this->createModule(['TablePrefix' => 'site_stats_']);
		$store = $module->getStore();
		$this->assertInstanceOf(TAnalyticsStore::class, $store);
		$this->assertSame($store, $module->getStore());
		$this->assertSame('site_stats_', $store->getPrefix());
		$this->assertSame($module->connection, $store->getConnection());
		$this->hit($module);
		$this->assertSame(
			1,
			(int) $module->connection->createCommand('SELECT COUNT(*) FROM site_stats_hit')->queryScalar()
		);
	}

	public function testANewPrefixGivesANewStoreAndReport(): void
	{
		$module = $this->createModule();
		$store = $module->getStore();
		$report = $module->getReport();
		$module->setTablePrefix('other_');
		$this->assertNotSame($store, $module->getStore());
		$this->assertSame('other_', $module->getStore()->getPrefix());
		$this->assertNotSame($report, $module->getReport());
		$this->assertSame($module->getStore(), $module->getReport()->getStore());
	}

	public function testWithoutAutoCreateTablesTheStoreCreatesNoTables(): void
	{
		$module = $this->createModule();
		$created = $module->getStore();
		$module->setAutoCreateTables(false);
		$this->assertNotSame($created, $module->getStore());
		$module->getStore()->getConnection();
		$this->assertSame(
			[],
			$module->connection->createCommand("SELECT name FROM sqlite_master WHERE type = 'table' AND name LIKE 'analytics_%'")->queryAll()
		);
		$module->setAutoCreateTables(true);
		$this->assertSame(0, $module->getStore()->count(TAnalyticsSchema::HIT));
	}

	public function testWithoutAConnectionTheTablesAreInASqliteFileInTheRuntimePath(): void
	{
		$module = $this->createProbe([], false);
		$module->connection = null;
		$connection = $module->newConnection();
		$this->assertSame(
			'sqlite:' . $this->app->getRuntimePath() . DIRECTORY_SEPARATOR . 'analytics.db',
			$connection->getConnectionString()
		);
		$this->assertFalse($connection->getActive(), 'the file is not opened until the tables are used');
	}

	public function testTheReportReadsTheStoreOfTheModule(): void
	{
		$module = $this->createModule();
		$report = $module->getReport();
		$this->assertInstanceOf(TAnalyticsReport::class, $report);
		$this->assertSame($report, $module->getReport());
		$this->assertSame($module->getStore(), $report->getStore());
	}

	public function testAFilterIsCountedFromToday(): void
	{
		$module = $this->createModule();
		$filter = $module->createFilter();
		$this->assertInstanceOf(TAnalyticsFilter::class, $filter);
		$this->assertSame(self::TODAY - 27, $filter->getFrom());
		$this->assertSame(self::TODAY, $filter->getTo());
		$this->assertSame([], $filter->getDimensions());

		$week = $module->createFilter('7d', ['country' => 'DE', 'device' => '']);
		$this->assertSame(self::TODAY - 6, $week->getFrom());
		$this->assertSame(self::TODAY, $week->getTo());
		$this->assertSame(['country' => 'DE'], $week->getDimensions());

		$today = $module->createFilter('today');
		$this->assertSame([self::TODAY, self::TODAY], [$today->getFrom(), $today->getTo()]);
	}

	public function testAFilterIsCountedFromTodayInTheTimeZoneOfTheSite(): void
	{
		$module = $this->createModule(['TimeZone' => 'Pacific/Auckland']);
		$today = $module->createFilter('today');
		$this->assertSame([self::TODAY + 1, self::TODAY + 1], [$today->getFrom(), $today->getTo()]);
		$this->assertSame(self::TODAY + 1 - 27, $module->createFilter()->getFrom());
	}

	public function testTextThatIsNoRangeIsRefused(): void
	{
		$module = $this->createModule();
		try {
			$module->createFilter('last week');
			$this->fail('the range is refused');
		} catch (TInvalidDataValueException $e) {
			$this->assertSame('analytics_range_invalid', $e->getErrorCode());
		}
	}

	public function testDaysAndHoursAreCountedInUtcWithTheClockOfTheTestRun(): void
	{
		$module = $this->createModule();
		$this->assertSame('UTC', $module->getDateTimeZone()->getName());
		$this->assertSame(self::TODAY, $module->getToday());
		$this->assertSame(self::TODAY, $module->dayOf(self::NOW));
		$this->assertSame(12, $module->hourOf(self::NOW));
		$this->assertSame(0, $module->dayOf(0));
		$this->assertSame(0, $module->hourOf(0));
		$this->assertSame(0, $module->dayOf(86399));
		$this->assertSame(23, $module->hourOf(86399));
		$this->assertSame(1, $module->dayOf(86400));
		$this->assertSame(0, $module->hourOf(86400));
	}

	public function testDaysAndHoursAreCountedInTheTimeZoneOfTheSite(): void
	{
		// 2026-09-29 12:00 UTC is 01:00 on the 30th in Auckland (UTC+13) and 06:00 on the 29th in Denver (UTC-6).
		$auckland = $this->createModule(['TimeZone' => 'Pacific/Auckland']);
		$this->assertSame('Pacific/Auckland', $auckland->getDateTimeZone()->getName());
		$this->assertSame(self::TODAY + 1, $auckland->dayOf(self::NOW));
		$this->assertSame(1, $auckland->hourOf(self::NOW));
		$this->assertSame(self::TODAY + 1, $auckland->getToday());
		$this->assertSame(self::TODAY, $auckland->dayOf(self::NOW - 3600 - 1), 'one second before midnight in Auckland');
		$this->assertSame(23, $auckland->hourOf(self::NOW - 3600 - 1));

		$denver = new TAnalyticsModule();
		$denver->setTimeZone('America/Denver');
		$this->assertSame(self::TODAY, $denver->dayOf(self::NOW));
		$this->assertSame(6, $denver->hourOf(self::NOW));
		$this->assertSame(self::TODAY - 1, $denver->dayOf(self::NOW - 8 * 3600), '04:00 UTC is 22:00 of the day before');
		$this->assertSame(22, $denver->hourOf(self::NOW - 8 * 3600));
		$this->assertSame(self::TODAY, $denver->dayOf(self::NOW - 6 * 3600), 'midnight in Denver');
		$this->assertSame(0, $denver->hourOf(self::NOW - 6 * 3600));
	}

	public function testTheOffsetOfATimeZoneIsThatOfTheTimeAsked(): void
	{
		$module = new TAnalyticsModule();
		$module->setTimeZone('America/Denver');
		// 2026-01-15 12:00 UTC: Denver is at UTC-7 in winter.
		$winter = \gmmktime(12, 0, 0, 1, 15, 2026);
		$this->assertSame(5, $module->hourOf($winter));
		$this->assertSame(6, $module->hourOf(self::NOW));
	}

	public function testAHitIsRecordedOnTheDayAndHourOfTheSite(): void
	{
		$module = $this->createModule(['TimeZone' => 'Pacific/Auckland']);
		$this->assertRow(['at' => self::NOW, 'day' => self::TODAY + 1, 'hour' => 1], $this->hit($module));
		$this->assertRow(['started_at' => self::NOW, 'day' => self::TODAY + 1, 'hour' => 1], $this->session($module));
		$module->trackEvent('seen');
		$this->assertRow(['day' => self::TODAY + 1, 'hour' => 1], $this->rows($module, TAnalyticsSchema::EVENT)[0]);
	}

	public function testWithoutATimeZoneTheDaysAreThoseOfTheApplicationClock(): void
	{
		$this->clock->setTimezone('America/Denver');
		$this->clock->setTime(self::NOW - 8 * 3600);
		$module = $this->createModule();
		$this->assertSame('America/Denver', $module->getDateTimeZone()->getName());
		$this->assertSame(self::TODAY - 1, $module->getToday());
		$this->assertSame(22, $module->hourOf(self::NOW - 8 * 3600));
		$module->setTimeZone('UTC');
		$this->assertSame(self::TODAY, $module->getToday());
	}

	public function testFindModuleFindsAModuleByItsId(): void
	{
		$first = $this->createModule();
		$second = new ProbeAnalyticsModule();
		$second->setID('stats');
		$this->addModule('stats', $second);
		$this->assertSame($second, TAnalyticsModule::findModule('stats'));
		$this->assertSame($first, TAnalyticsModule::findModule('analytics'));
	}

	public function testFindModuleFindsTheFirstModuleOfTheApplicationWithoutAnId(): void
	{
		$this->addModule('other', new ModulePlain());
		$first = new ProbeAnalyticsModule();
		$this->addModule('stats', $first);
		$this->addModule('more', new ProbeAnalyticsModule());
		$this->assertSame($first, TAnalyticsModule::findModule());
		$this->assertSame($first, TAnalyticsModule::findModule(''));
		$this->assertSame($first, ProbeAnalyticsModule::findModule());
	}

	public function testFindModuleFindsOnlyAModuleOfTheClassAsked(): void
	{
		$this->addModule('stats', new TAnalyticsModule());
		$probe = new ProbeAnalyticsModule();
		$this->addModule('probe', $probe);
		$this->assertSame($probe, ProbeAnalyticsModule::findModule());
		$this->assertSame($probe, ProbeAnalyticsModule::findModule('stats'), 'the module of that id is of another class');
		$this->assertNull(ModuleProbe::findModule());
		$this->assertNull(ModuleProbe::findModule('probe'));
	}

	public function testFindModuleFindsNoneInAnApplicationWithoutOne(): void
	{
		$this->assertNull(TAnalyticsModule::findModule());
		$this->assertNull(TAnalyticsModule::findModule('analytics'));
		$this->addModule('other', new ModulePlain());
		$this->assertNull(TAnalyticsModule::findModule('other'));
	}

	public function testFindModuleLoadsAModuleTheApplicationHasNotLoadedYet(): void
	{
		$before = ModuleLazyModule::$initialized;
		$this->addLazyModule('lazystats', ModuleLazyModule::class);
		$module = TAnalyticsModule::findModule();
		$this->assertInstanceOf(ModuleLazyModule::class, $module);
		$this->assertSame($before + 1, ModuleLazyModule::$initialized);
		$this->assertSame($module, $this->app->getModule('lazystats'));
		$this->assertSame($module, TAnalyticsModule::findModule('lazystats'));
		$this->assertSame($before + 1, ModuleLazyModule::$initialized);
	}

	public function testTheServiceUrlIsThatOfTheServiceOfTheModule(): void
	{
		$module = $this->createModule();
		$this->assertSame('/index.php?analytics=collect', $module->getServiceUrl('collect'));
		$this->assertSame('/index.php?analytics=report', $module->getServiceUrl('report'));
		$this->assertSame('/index.php?analytics=optout', $module->getServiceUrl('optout'));
		$module->setServiceID('stats');
		$this->assertSame('/index.php?stats=report', $module->getServiceUrl('report'));
	}
}
