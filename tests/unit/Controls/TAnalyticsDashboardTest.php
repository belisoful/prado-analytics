<?php

namespace belisoful\Analytics\Test\Unit\Controls;

use belisoful\Analytics\Controls\TAnalyticsDashboard;
use belisoful\Analytics\Data\TAnalyticsSchema;
use belisoful\Analytics\Report\TAnalyticsFilter;
use belisoful\Analytics\Test\Unit\AnalyticsTestCase;
use belisoful\Analytics\Test\Unit\LifecyclePage;
use belisoful\Analytics\Test\Unit\ProbeAnalyticsModule;
use Prado\Data\TDbConnection;
use Prado\Exceptions\TConfigurationException;
use Prado\Exceptions\TInvalidDataValueException;

/**
 * The dashboard control: its properties, the element it renders for a user who views the
 * reports, and the script it registers.
 */
class TAnalyticsDashboardTest extends AnalyticsTestCase
{
	private DashboardAssetManager $assets;

	private mixed $assetManager = null;

	protected function setUp(): void
	{
		parent::setUp();
		// A new connection can have the object id of one a finished test let go.
		TAnalyticsSchema::reset();
		$this->assetManager = $this->assetManagerProperty()->getValue($this->app);
		$this->assets = new DashboardAssetManager();
		$this->app->setAssetManager($this->assets);
	}

	protected function tearDown(): void
	{
		$this->assetManagerProperty()->setValue($this->app, $this->assetManager);
		parent::tearDown();
	}

	private function assetManagerProperty(): \ReflectionProperty
	{
		for ($class = new \ReflectionClass($this->app); !$class->hasProperty('_assetManager');) {
			$class = $class->getParentClass();
		}
		return $class->getProperty('_assetManager');
	}

	/**
	 * Puts a dashboard on a page and runs the page up to its rendering.
	 * @param TAnalyticsDashboard $dashboard the control
	 * @param bool $withHead whether the page has a THead
	 * @return LifecyclePage the page
	 */
	private function pageOf(TAnalyticsDashboard $dashboard, bool $withHead = false): LifecyclePage
	{
		$page = new LifecyclePage([$dashboard], $withHead);
		$page->runInit()->runLoad()->runPreRender();
		return $page;
	}

	public function testTheScriptKeyIsTheDocumentedOne(): void
	{
		$this->assertSame('prado-analytics-dashboard', TAnalyticsDashboard::SCRIPT_KEY);
	}

	public function testModuleIDIsEmptyUntilSet(): void
	{
		$dashboard = new TAnalyticsDashboard();
		$this->assertSame('', $dashboard->getModuleID());
		$dashboard->setModuleID('analytics');
		$this->assertSame('analytics', $dashboard->getModuleID());
		$dashboard->setModuleID(7);
		$this->assertSame('7', $dashboard->getModuleID());
		$dashboard->setModuleID('');
		$this->assertSame('', $dashboard->getModuleID());
	}

	public function testRangeIsTheLast28DaysUntilSet(): void
	{
		$dashboard = new TAnalyticsDashboard();
		$this->assertSame('28d', $dashboard->getRange());
		$this->assertSame(TAnalyticsFilter::DEFAULT_RANGE, $dashboard->getRange());
	}

	/**
	 * @return array<string, array{string}>
	 */
	public static function ranges(): array
	{
		return [
			'today' => ['today'], 'yesterday' => ['yesterday'], 'days' => ['7d'], 'the default' => ['28d'], 'months' => ['12m'],
			'the month so far' => ['mtd'], 'the year so far' => ['ytd'], 'two dates' => ['2026-11-01..2026-11-30'], 'one date' => ['2026-11-05'],
			'the longest range' => ['3660d'], 'another case' => ['MTD'], 'empty' => [''],
		];
	}

	/**
	 * @dataProvider ranges
	 * @param string $range
	 */
	public function testARangeThatReadsIsKeptAsGiven(string $range): void
	{
		$dashboard = new TAnalyticsDashboard();
		$dashboard->setRange($range);
		$this->assertSame($range, $dashboard->getRange());
	}

	/**
	 * @return array<string, array{mixed}>
	 */
	public static function invalidRanges(): array
	{
		return [
			'words' => ['last week'], 'no days' => ['0d'], 'a unit that is none' => ['7w'], 'a date that is none' => ['2026-02-30'],
			'dates in reverse' => ['2026-11-30..2026-11-01'], 'more days than a range has' => ['3661d'], 'markup' => ['"><script>'],
			'a number' => [28], 'true' => [true],
		];
	}

	/**
	 * @dataProvider invalidRanges
	 * @param mixed $range
	 */
	public function testARangeThatDoesNotReadIsRefusedAndTheOldOneKept(mixed $range): void
	{
		$dashboard = new TAnalyticsDashboard();
		$dashboard->setRange('7d');
		try {
			$dashboard->setRange($range);
			$this->fail('the range is refused');
		} catch (TInvalidDataValueException $e) {
			$this->assertSame('analytics_range_invalid', $e->getErrorCode());
		}
		$this->assertSame('7d', $dashboard->getRange());
	}

	public function testGetModuleThrowsWithoutAModule(): void
	{
		$dashboard = new TAnalyticsDashboard();
		$dashboard->setModuleID('stats');
		try {
			$dashboard->getModule();
			$this->fail('no module, no dashboard');
		} catch (TConfigurationException $e) {
			$this->assertSame('analytics_module_required', $e->getErrorCode());
			$this->assertStringContainsString("'stats'", $e->getMessage());
		}
	}

	public function testGetCanViewThrowsWithoutAModule(): void
	{
		$this->expectException(TConfigurationException::class);
		(new TAnalyticsDashboard())->getCanView();
	}

	public function testGetModuleReturnsTheFirstModuleOrTheOneOfTheId(): void
	{
		$first = $this->createModule();
		$second = new ProbeAnalyticsModule();
		$second->connection = new TDbConnection('sqlite::memory:');
		$second->setID('second');
		$this->addModule('second', $second);
		$dashboard = new TAnalyticsDashboard();
		$this->assertSame($first, $dashboard->getModule());
		$dashboard->setModuleID('second');
		$this->assertSame($second, $dashboard->getModule());
		$dashboard->setModuleID('analytics');
		$this->assertSame($first, $dashboard->getModule());
	}

	public function testGetCanViewIsTheAnswerOfTheModuleForTheUser(): void
	{
		$module = $this->createModule();
		$dashboard = new TAnalyticsDashboard();
		$this->assertFalse($dashboard->getCanView(), 'a guest');
		$this->login('carol', ['Editor']);
		$this->assertFalse($dashboard->getCanView(), 'a user outside the view roles');
		$this->login('alice', ['Administrator']);
		$this->assertTrue($dashboard->getCanView(), 'a user in a view role');
		$module->setViewRoles('');
		$this->assertFalse($dashboard->getCanView());
		$module->setViewUsers('alice');
		$this->assertTrue($dashboard->getCanView(), 'a user of the view users');
	}

	public function testAViewerGetsOneElementWithTheReportUrlAndTheRange(): void
	{
		$this->createModule();
		$this->login('alice', ['Administrator']);
		$dashboard = new TAnalyticsDashboard();
		$page = $this->pageOf($dashboard);
		$this->assertSame(
			'<div data-prado-analytics-dashboard="" data-url="/index.php?analytics=report" data-range="28d"></div>',
			$page->renderOf($dashboard)
		);
	}

	public function testTheElementCarriesTheRangeTheIdAndTheClassOfTheControl(): void
	{
		$this->createModule(['ServiceID' => 'stats', 'ViewUsers' => '*']);
		$dashboard = new TAnalyticsDashboard();
		$dashboard->setID('Board');
		$dashboard->setCssClass('wide');
		$dashboard->setRange('2026-11-01..2026-11-30');
		$page = $this->pageOf($dashboard);
		$html = $page->renderOf($dashboard);
		$this->assertStringStartsWith('<div ', $html);
		$this->assertStringEndsWith('></div>', $html);
		$this->assertSame(1, \substr_count($html, '<div'));
		$this->assertStringContainsString(' id="' . $dashboard->getClientID() . '"', $html);
		$this->assertStringContainsString(' class="wide"', $html);
		$this->assertStringContainsString(' data-prado-analytics-dashboard=""', $html);
		$this->assertStringContainsString(' data-url="/index.php?stats=report"', $html);
		$this->assertStringContainsString(' data-range="2026-11-01..2026-11-30"', $html);
	}

	public function testTheUrlIsOfTheModuleOfTheId(): void
	{
		$this->createModule(['ViewUsers' => '*']);
		$second = new ProbeAnalyticsModule();
		$second->connection = new TDbConnection('sqlite::memory:');
		$second->setID('second');
		$second->setServiceID('second-stats');
		$second->setViewUsers('*');
		$this->addModule('second', $second);
		$dashboard = new TAnalyticsDashboard();
		$dashboard->setModuleID('second');
		$page = $this->pageOf($dashboard);
		$this->assertStringContainsString(' data-url="/index.php?second-stats=report"', $page->renderOf($dashboard));
	}

	public function testAViewerGetsTheDashboardScript(): void
	{
		$this->createModule();
		$this->login('alice', ['Administrator']);
		$dashboard = new TAnalyticsDashboard();
		$page = $this->pageOf($dashboard);
		$scripts = $page->getClientScript();
		$this->assertTrue($scripts->isScriptFileRegistered(TAnalyticsDashboard::SCRIPT_KEY));
		$this->assertFalse($scripts->isHeadScriptFileRegistered(TAnalyticsDashboard::SCRIPT_KEY));
		$this->assertCount(1, $this->assets->published);
		$this->assertSame(
			\realpath(\dirname(__DIR__, 3) . '/src/Controls/assets/analytics-dashboard.js'),
			\realpath($this->assets->published[0])
		);
		$this->assertContains('/assets/analytics-dashboard.js', $scripts->getScriptUrls());
	}

	public function testOnAPageWithAHeadTheScriptLoadsFromTheHead(): void
	{
		$this->createModule(['ViewUsers' => '*']);
		$dashboard = new TAnalyticsDashboard();
		$page = $this->pageOf($dashboard, true);
		$scripts = $page->getClientScript();
		$this->assertTrue($scripts->isHeadScriptFileRegistered(TAnalyticsDashboard::SCRIPT_KEY));
		$this->assertFalse($scripts->isScriptFileRegistered(TAnalyticsDashboard::SCRIPT_KEY));
		$this->assertCount(1, $this->assets->published);
	}

	public function testTwoDashboardsRegisterOneScript(): void
	{
		$this->createModule(['ViewUsers' => '*']);
		$first = new TAnalyticsDashboard();
		$second = new TAnalyticsDashboard();
		$second->setRange('7d');
		$page = new LifecyclePage([$first, $second]);
		$page->runInit()->runLoad()->runPreRender();
		$this->assertSame(
			1,
			\count(\array_keys($page->getClientScript()->getScriptUrls(), '/assets/analytics-dashboard.js', true))
		);
		$this->assertStringContainsString('data-range="28d"', $page->renderOf($first));
		$this->assertStringContainsString('data-range="7d"', $page->renderOf($second));
	}

	/**
	 * @return array<string, array{?string, string[]}> the name of the user, or null for a guest, then the roles
	 */
	public static function nonViewers(): array
	{
		return ['a guest' => [null, []], 'a user outside the view roles' => ['carol', ['Editor']], 'a user of no role' => ['dave', []]];
	}

	/**
	 * @dataProvider nonViewers
	 * @param string[] $roles
	 * @param ?string $name
	 */
	public function testAUserWhoDoesNotViewTheReportsGetsNoElementAndNoScript(?string $name, array $roles): void
	{
		$this->createModule();
		if ($name !== null) {
			$this->login($name, $roles);
		}
		$dashboard = new TAnalyticsDashboard();
		$dashboard->setID('Board');
		$dashboard->setRange('7d');
		$page = $this->pageOf($dashboard);
		$this->assertSame('', $page->renderOf($dashboard));
		$scripts = $page->getClientScript();
		$this->assertFalse($scripts->isScriptFileRegistered(TAnalyticsDashboard::SCRIPT_KEY));
		$this->assertFalse($scripts->isHeadScriptFileRegistered(TAnalyticsDashboard::SCRIPT_KEY));
		$this->assertSame([], $this->assets->published, 'the script is not published for a user who gets none');
		$this->assertNotContains('/assets/analytics-dashboard.js', $scripts->getScriptUrls());
	}

	public function testTheViewerIsJudgedWhenTheControlRenders(): void
	{
		$module = $this->createModule(['ViewUsers' => '*']);
		$dashboard = new TAnalyticsDashboard();
		$page = $this->pageOf($dashboard);
		$this->assertNotSame('', $page->renderOf($dashboard));
		$module->setViewUsers('');
		$this->assertSame('', $page->renderOf($dashboard));
	}

	public function testWithoutAModuleThePageFails(): void
	{
		$dashboard = new TAnalyticsDashboard();
		$page = new LifecyclePage([$dashboard]);
		$page->runInit()->runLoad();
		try {
			$page->runPreRender();
			$this->fail('no module, no dashboard');
		} catch (TConfigurationException $e) {
			$this->assertSame('analytics_module_required', $e->getErrorCode());
		}
		$this->expectException(TConfigurationException::class);
		$page->renderOf($dashboard);
	}
}
