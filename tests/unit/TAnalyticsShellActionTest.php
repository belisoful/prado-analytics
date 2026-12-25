<?php

namespace belisoful\Analytics\Test\Unit;

use belisoful\Analytics\Data\TAnalyticsSchema;
use belisoful\Analytics\TAnalyticsModule;
use belisoful\Analytics\TAnalyticsShellAction;
use Prado\IO\TTextWriter;
use Prado\Shell\TShellWriter;

/**
 * The commands of `prado-cli analytics/*`: what each prints for its arguments.
 */
class TAnalyticsShellActionTest extends ServiceTestCase
{
	private const HOME = '/index.php?page=Home';

	private const PRICING = '/index.php?page=Pricing';

	private TAnalyticsShellAction $action;

	private TShellWriter $writer;

	protected function setUp(): void
	{
		parent::setUp();
		$this->writer = new TShellWriter(new TTextWriter());
		$this->writer->setColorSupported(false);
		$this->writer->setWidth(200);
		$this->action = new TAnalyticsShellAction();
		$this->action->setWriter($this->writer);
	}

	/**
	 * Creates a module and gives it to the action.
	 * @param array<string, mixed> $properties the properties of the module
	 * @return ProbeAnalyticsModule the module
	 */
	private function module(array $properties = []): ProbeAnalyticsModule
	{
		$module = $this->createModule($properties);
		$this->action->setModule($module);
		return $module;
	}

	/**
	 * Records a page view of a visitor at a time.
	 * @param TAnalyticsModule $module the module
	 * @param string $visitor one character, which names the visitor
	 * @param int $time the time
	 * @param string $page the page
	 * @return array<string, mixed> the row of the hit
	 */
	private function view(TAnalyticsModule $module, string $visitor, int $time, string $page = 'Home'): array
	{
		$this->request->getCookies()->clear();
		$this->request->addCookie('_pa', \str_repeat($visitor, 32));
		$this->clock->setTime($time);
		$hit = $this->pageView($module, $page);
		$this->clock->setTime(self::NOW);
		return $hit;
	}

	/**
	 * @return string what the action wrote since the last call
	 */
	private function written(): string
	{
		return $this->writer->flush();
	}

	/**
	 * @param string $output what an action wrote
	 * @return string the text of the error block it holds, on one line
	 */
	private function errorOf(string $output): string
	{
		$lines = \explode("\n", \trim($output));
		$this->assertGreaterThanOrEqual(3, \count($lines), $output);
		$this->assertSame('*' . \str_pad(' Error ', 78, '-', STR_PAD_BOTH) . '*', $lines[0], 'the output is an error block');
		$this->assertSame('*' . \str_repeat('-', 78) . '*', \end($lines));
		$text = \array_map(fn (string $line): string => \trim($line, '* '), \array_slice($lines, 1, -1));
		return \implode(' ', $text);
	}

	public function testTheActionIsAnalyticsWithItsSixCommands(): void
	{
		$this->assertSame('analytics', $this->action->getAction());
		foreach (['summary', 'top', 'realtime', 'purge', 'erase', 'schema'] as $command) {
			$this->assertTrue(\method_exists($this->action, 'action' . \ucfirst($command)), $command);
		}
	}

	/**
	 * @return array<string, array{string[], ?string}> the arguments, then the command they run
	 */
	public static function commandLines(): array
	{
		return [
			'summary' => [['analytics/summary'], 'summary'],
			'summary of a range' => [['analytics/summary', '7d'], 'summary'],
			'top without a dimension' => [['analytics/top'], null],
			'top' => [['analytics/top', 'path'], 'top'],
			'top of a range' => [['analytics/top', 'path', '7d'], 'top'],
			'realtime' => [['analytics/realtime'], 'realtime'],
			'purge' => [['analytics/purge'], 'purge'],
			'purge of days' => [['analytics/purge', '30'], 'purge'],
			'erase without a user' => [['analytics/erase'], null],
			'erase' => [['analytics/erase', 'alice'], 'erase'],
			'schema' => [['analytics/schema'], 'schema'],
			'schema of a driver' => [['analytics/schema', 'mysql'], 'schema'],
			'the action alone is its first command' => [['analytics'], 'summary'],
			'an unknown command' => [['analytics/drop'], null],
			'another action' => [['stats/summary'], null],
			'no arguments' => [[], null],
		];
	}

	/**
	 * @dataProvider commandLines
	 * @param string[] $args
	 * @param ?string $command
	 */
	public function testACommandLineSelectsItsCommand(array $args, ?string $command): void
	{
		$this->assertSame($command, $this->action->isValidAction($args));
	}

	public function testTheHelpListsEveryCommandWithItsArguments(): void
	{
		$help = $this->action->renderHelp();
		$this->assertStringContainsString('Analytics: reports and maintenance of the analytics tables.', $help);
		foreach (['summary', 'top', 'realtime', 'purge', 'erase', 'schema'] as $command) {
			$this->assertStringContainsString('analytics/' . $command, $help);
		}
		$this->action->renderHelpCommand('analytics');
		$usage = $this->written();
		foreach ([
			'analytics/summary [range]' => 'Prints the totals of a range beside those of the range before.',
			'analytics/top <dimension> [range]' => 'Prints the rows of one dimension, the greatest first.',
			'analytics/realtime' => 'Prints the visitors of the last five minutes and their pages.',
			'analytics/purge [days]' => 'Deletes the rows older than the given days, or than RetentionDays.',
			'analytics/erase <user>' => 'Deletes every session of a user, with its hits and events.',
			'analytics/schema [driver]' => 'Prints the DDL of the tables for sqlite, mysql or pgsql.',
		] as $command => $description) {
			$this->assertMatchesRegularExpression('/^  ' . \preg_quote($command, '/') . ' ?\n {9}' . \preg_quote($description, '/') . '$/m', $usage);
		}
	}

	public function testTheModuleIsNoneUntilSet(): void
	{
		$this->assertNull($this->action->getModule());
		$module = $this->createModule();
		$this->action->setModule($module);
		$this->assertSame($module, $this->action->getModule());
		$this->action->setModule(null);
		$this->assertNull($this->action->getModule());
	}

	/**
	 * @return array<string, array{string[]}>
	 */
	public static function moduleCommands(): array
	{
		return [
			'summary' => [['analytics/summary']],
			'top' => [['analytics/top', 'path']],
			'realtime' => [['analytics/realtime']],
			'purge' => [['analytics/purge', '30']],
			'erase' => [['analytics/erase', 'alice']],
		];
	}

	/**
	 * @dataProvider moduleCommands
	 * @param string[] $args
	 */
	public function testACommandOfTheTablesSaysThatNoModuleIsConfigured(array $args): void
	{
		$method = 'action' . \ucfirst((string) $this->action->isValidAction($args));
		$this->assertTrue($this->action->$method($args));
		$this->assertSame('No TAnalyticsModule is configured.', $this->errorOf($this->written()));
	}

	public function testSummaryPrintsTheTotalsOfTheLast28DaysBesideTheirChange(): void
	{
		$module = $this->module();
		$this->view($module, 'c', self::NOW - 30 * 86400);
		$this->view($module, 'a', self::NOW - 3600);
		$hit = $this->view($module, 'b', self::NOW - 60, 'Pricing');
		$this->collect(['k' => $hit['hit_key'], 'p' => ['e' => 12000], 'e' => [['n' => 'sign_up']]]);

		$this->assertTrue($this->action->actionSummary(['analytics/summary']));
		$lines = \explode("\n", $this->written());
		$this->assertSame([
			'2026-09-02 to 2026-09-29',
			'visitors                       2   +100.0%',
			'sessions                       2   +100.0%',
			'new_visitors                   2   +100.0%',
			'pageviews                      2   +100.0%',
			'events                         1   ',
			'bounces                        1   +0.0%',
			'bounce_rate                  0.5   -50.0%',
			'engagement_rate              0.5   ',
			'pages_per_session              1   +0.0%',
			'avg_duration                  30   ',
			'avg_engaged                 6000   ',
			'',
		], $lines);
	}

	public function testSummaryOfARange(): void
	{
		$module = $this->module();
		$this->view($module, 'c', self::NOW - 30 * 86400);
		$this->view($module, 'a', self::NOW - 3600);
		$this->action->actionSummary(['analytics/summary', '2026-08-25..2026-08-31']);
		$lines = \explode("\n", $this->written());
		$this->assertSame('2026-08-25 to 2026-08-31', $lines[0]);
		$this->assertSame('visitors                       1   ', $lines[1]);
		$this->assertCount(13, $lines);

		$this->action->actionSummary(['analytics/summary', 'today']);
		$this->assertStringStartsWith("2026-09-29 to 2026-09-29\nvisitors                       1   \n", $this->written());

		$this->action->actionSummary(['analytics/summary', 'yesterday']);
		$this->assertStringStartsWith("2026-09-28 to 2026-09-28\nvisitors                       0   \n", $this->written());
	}

	public function testSummaryOfAnEmptyTablePrintsZeros(): void
	{
		$this->module();
		$this->action->actionSummary(['analytics/summary', '7d']);
		$lines = \explode("\n", \rtrim($this->written(), "\n"));
		$this->assertSame('2026-09-23 to 2026-09-29', $lines[0]);
		$this->assertCount(12, $lines);
		foreach (\array_slice($lines, 1) as $line) {
			$this->assertMatchesRegularExpression('/^[a-z_]+ +0   $/', $line);
			$this->assertSame(35, \strlen($line));
		}
	}

	/**
	 * @return array<string, array{string, string}> the range, then the range the error names
	 */
	public static function invalidRanges(): array
	{
		return [
			'words' => ['last week', 'last week'],
			'no days' => ['0d', '0d'],
			'dates in reverse' => ['2026-09-10..2026-09-01', '2026-09-10..2026-09-01'],
			'a date that is none' => ['2026-02-30', '2026-02-30'],
		];
	}

	/**
	 * @dataProvider invalidRanges
	 * @param string $range
	 * @param string $named
	 */
	public function testARangeThatDoesNotReadIsAnErrorOfSummaryAndTop(string $range, string $named): void
	{
		$module = $this->module();
		$this->view($module, 'a', self::NOW - 60);
		$expected = "'" . $named . "' is no range of days; use a form such as 'today', '7d', '12m', 'mtd' or '2026-11-01..2026-11-30'.";
		$this->assertTrue($this->action->actionSummary(['analytics/summary', $range]));
		$this->assertSame($expected, $this->errorOf($this->written()));
		$this->assertTrue($this->action->actionTop(['analytics/top', 'path', $range]));
		$this->assertSame($expected, $this->errorOf($this->written()));
	}

	public function testTopPrintsTheRowsOfAHitDimension(): void
	{
		$module = $this->module();
		$this->view($module, 'a', self::NOW - 7200);
		$this->view($module, 'b', self::NOW - 3600);
		$hit = $this->view($module, 'b', self::NOW - 3540, 'Pricing');
		$this->collect(['k' => $hit['hit_key'], 'p' => ['e' => 4000]]);

		$this->assertTrue($this->action->actionTop(['analytics/top', 'path']));
		$this->assertSame(
			\str_pad('path', 48) . '   pageviews    visitors avg_engaged' . "\n"
			. \str_pad(self::HOME, 48) . '           2           2           0' . "\n"
			. \str_pad(self::PRICING, 48) . '           1           1        4000' . "\n",
			$this->written()
		);
	}

	public function testTopPrintsTheRowsOfASessionAndAnEventDimension(): void
	{
		$module = $this->module();
		$this->view($module, 'a', self::NOW - 7200);
		$this->request->agent = self::PHONE;
		$this->view($module, 'b', self::NOW - 3600);
		$hit = $this->view($module, 'c', self::NOW - 1800);
		$this->collect(['k' => $hit['hit_key'], 'e' => [['n' => 'purchase', 'v' => 20], ['n' => 'purchase', 'v' => 22.5], ['n' => 'sign_up']]]);

		$this->action->actionTop(['analytics/top', 'device']);
		$this->assertSame(
			\str_pad('device', 48) . '    sessions    visitors   pageviews' . "\n"
			. \str_pad('mobile', 48) . '           2           2           2' . "\n"
			. \str_pad('desktop', 48) . '           1           1           1' . "\n",
			$this->written()
		);

		$this->action->actionTop(['analytics/top', 'event']);
		$this->assertSame(
			\str_pad('event', 48) . '      events    visitors    sessions' . "\n"
			. \str_pad('purchase', 48) . '           2           1           1' . "\n"
			. \str_pad('sign_up', 48) . '           1           1           1' . "\n",
			$this->written()
		);
	}

	public function testTopNamesAnEmptyValueAndCutsALongOne(): void
	{
		$module = $this->module();
		$hit = $this->view($module, 'a', self::NOW - 7200);
		$this->collect(['k' => $hit['hit_key'], 'c' => ['t' => \str_repeat('T', 60)]]);
		$hit = $this->view($module, 'b', self::NOW - 3600);
		$this->collect(['k' => $hit['hit_key'], 'c' => ['t' => \str_repeat('é', 30)]]);
		$this->view($module, 'c', self::NOW - 1800);
		$this->view($module, 'd', self::NOW - 900);

		$this->action->actionTop(['analytics/top', 'title']);
		$lines = \explode("\n", $this->written());
		$this->assertSame(\str_pad('(none)', 48) . '           2           2           0', $lines[1]);
		$this->assertSame(\str_repeat('T', 47) . ' ' . '           1           1           0', $lines[2]);
		$this->assertStringStartsWith(\str_repeat('é', 23) . ' ', $lines[3], 'a cut leaves whole characters');
		$this->assertSame(1, \preg_match('//u', $lines[3]));

		$this->action->actionTop(['analytics/top', 'campaign']);
		$this->assertSame(\str_pad('(none)', 48) . '           4           4           4', \explode("\n", $this->written())[1]);
	}

	public function testTopOfARangeAndItsLimitOf25Rows(): void
	{
		$module = $this->module();
		$this->view($module, 'a', self::NOW - 10 * 86400, 'Old');
		for ($i = 1; $i <= 27; $i++) {
			$this->view($module, 'b', self::NOW - 3600 + $i, 'Page' . $i);
		}
		$this->action->actionTop(['analytics/top', 'path']);
		$this->assertCount(1 + 25, \explode("\n", \rtrim($this->written(), "\n")));

		$this->action->actionTop(['analytics/top', 'path', '2026-09-19']);
		$this->assertSame(
			\str_pad('path', 48) . '   pageviews    visitors avg_engaged' . "\n" . \str_pad('/index.php?page=Old', 48) . '           1           1           0' . "\n",
			$this->written()
		);
	}

	public function testTopWithoutRowsSaysSo(): void
	{
		$module = $this->module();
		$this->action->actionTop(['analytics/top', 'path']);
		$this->assertSame("No rows.\n", $this->written());
		$this->view($module, 'a', self::NOW - 60);
		$this->action->actionTop(['analytics/top', 'event']);
		$this->assertSame("No rows.\n", $this->written());
		$this->action->actionTop(['analytics/top', 'path', 'yesterday']);
		$this->assertSame("No rows.\n", $this->written());
	}

	/**
	 * @return array<string, array{string}>
	 */
	public static function unknownDimensions(): array
	{
		return ['unknown' => ['bogus'], 'empty' => [''], 'a column' => ['visitor'], 'a statement' => ['path; DROP TABLE x']];
	}

	/**
	 * @dataProvider unknownDimensions
	 * @param string $dimension
	 */
	public function testTopOfAnUnknownDimensionIsAnError(string $dimension): void
	{
		$module = $this->module();
		$this->view($module, 'a', self::NOW - 60);
		$this->assertTrue($this->action->actionTop(['analytics/top', $dimension]));
		$this->assertSame("'" . $dimension . "' is no analytics dimension.", $this->errorOf($this->written()));
		$this->assertCount(1, $this->rows($module, TAnalyticsSchema::HIT));
	}

	public function testRealtimePrintsTheVisitorsOfTheLastFiveMinutesAndTheirPages(): void
	{
		$module = $this->module();
		$this->view($module, 'a', self::NOW - 1200);
		$this->view($module, 'b', self::NOW - 240);
		$this->view($module, 'c', self::NOW - 120);
		$this->view($module, 'd', self::NOW - 60, 'Pricing');
		$this->view($module, 'e', self::NOW - 7200);

		$this->assertTrue($this->action->actionRealtime(['analytics/realtime']));
		$this->assertSame(
			"Visitors in the last 5 minutes: 3\n"
			. "Page views in the last 30 minutes: 4\n"
			. '     2  ' . self::HOME . "\n"
			. '     1  ' . self::PRICING . "\n",
			$this->written()
		);
	}

	public function testRealtimeOfAQuietSite(): void
	{
		$this->module();
		$this->action->actionRealtime(['analytics/realtime']);
		$this->assertSame("Visitors in the last 5 minutes: 0\nPage views in the last 30 minutes: 0\n", $this->written());
	}

	public function testPurgeDeletesTheRowsOlderThanTheDays(): void
	{
		$module = $this->module(['HeatMaps' => true]);
		$old = $this->view($module, 'a', self::NOW - 10 * 86400);
		$this->clock->setTime(self::NOW - 10 * 86400);
		$this->collect(['k' => $old['hit_key'], 'e' => [['n' => 'old']], 'h' => ['w' => 100, 'vw' => 100, 'pts' => [[1, 1, 1]]]]);
		$this->clock->setTime(self::NOW);
		$recent = $this->view($module, 'b', self::NOW - 2 * 86400);

		$this->assertTrue($this->action->actionPurge(['analytics/purge', '30']));
		$this->assertSame("0 rows deleted.\n", $this->written());
		$this->assertCount(2, $this->rows($module, TAnalyticsSchema::HIT));

		$this->assertTrue($this->action->actionPurge(['analytics/purge', '5']));
		$this->assertSame("4 rows deleted.\n", $this->written(), 'a session, a hit, an event and a heat-map cell');
		$this->assertSame([$recent['hit_key']], \array_column($this->rows($module, TAnalyticsSchema::HIT), 'hit_key'));
		$this->assertCount(1, $this->rows($module, TAnalyticsSchema::SESSION));
		$this->assertSame([], $this->rows($module, TAnalyticsSchema::EVENT));
		$this->assertSame([], $this->rows($module, TAnalyticsSchema::HEAT));

		$this->action->actionPurge(['analytics/purge', '1']);
		$this->assertSame("2 rows deleted.\n", $this->written());
		$this->assertSame([], $this->rows($module, TAnalyticsSchema::HIT));
	}

	public function testPurgeWithoutDaysTakesRetentionDays(): void
	{
		$module = $this->module(['RetentionDays' => 7]);
		$this->view($module, 'a', self::NOW - 10 * 86400);
		$this->view($module, 'b', self::NOW - 2 * 86400);
		$this->assertTrue($this->action->actionPurge(['analytics/purge']));
		$this->assertSame("2 rows deleted.\n", $this->written());
		$this->assertCount(1, $this->rows($module, TAnalyticsSchema::HIT));
	}

	public function testPurgeWithoutDaysAndWithoutRetentionDaysIsAnError(): void
	{
		$module = $this->module();
		$this->view($module, 'a', self::NOW - 1000 * 86400);
		$this->assertTrue($this->action->actionPurge(['analytics/purge']));
		$this->assertSame('Give a number of days, or set RetentionDays.', $this->errorOf($this->written()));
		$this->assertCount(1, $this->rows($module, TAnalyticsSchema::HIT));
	}

	/**
	 * @return array<string, array{string}>
	 */
	public static function invalidDays(): array
	{
		return [
			'zero' => ['0'],
			'negative' => ['-5'],
			'words' => ['week'],
			'empty' => [''],
			'a mistyped number' => ['3o'],
			'a number and a unit' => ['30d'],
			'a fraction' => ['1.5'],
			'an exponent' => ['1e1'],
			'a sign' => ['+30'],
			'padded' => [' 30'],
			'a trailing line break' => ["30\n"],
			'hexadecimal' => ['0x1E'],
			'more digits than days have' => ['99999999999999999999'],
		];
	}

	/**
	 * @dataProvider invalidDays
	 * @param string $days
	 */
	public function testPurgeOfDaysThatAreNoNumberIsAnErrorAndDeletesNothing(string $days): void
	{
		$module = $this->module(['RetentionDays' => 7]);
		$this->view($module, 'a', self::NOW - 1000 * 86400);
		$this->view($module, 'b', self::NOW - 2 * 86400);
		$this->assertTrue($this->action->actionPurge(['analytics/purge', $days]));
		$this->assertSame('Give a number of days, or set RetentionDays.', $this->errorOf($this->written()));
		$this->assertCount(2, $this->rows($module, TAnalyticsSchema::HIT), 'the days given go before RetentionDays, and nothing is deleted');
		$this->assertCount(2, $this->rows($module, TAnalyticsSchema::SESSION));
	}

	public function testEraseDeletesEverySessionOfTheUser(): void
	{
		$module = $this->module();
		$this->login('Alice');
		$first = $this->view($module, 'a', self::NOW - 3 * 3600);
		$this->collect(['k' => $first['hit_key'], 'e' => [['n' => 'sign_up']]]);
		$this->view($module, 'b', self::NOW - 3600);
		$this->login('bob');
		$kept = $this->view($module, 'c', self::NOW - 1800);
		$this->collect(['k' => $kept['hit_key'], 'e' => [['n' => 'kept']]]);
		$this->app->setUser(new FakeUser());
		$guest = $this->view($module, 'd', self::NOW - 900);

		$this->assertTrue($this->action->actionErase(['analytics/erase', 'nobody']));
		$this->assertSame("0 rows deleted.\n", $this->written());
		$this->assertCount(4, $this->rows($module, TAnalyticsSchema::SESSION));

		$this->assertTrue($this->action->actionErase(['analytics/erase', 'alice']));
		$this->assertSame("5 rows deleted.\n", $this->written(), 'two sessions, two hits and an event');
		$this->assertSame([$kept['hit_key'], $guest['hit_key']], \array_column($this->rows($module, TAnalyticsSchema::HIT), 'hit_key'));
		$this->assertSame(['kept'], \array_column($this->rows($module, TAnalyticsSchema::EVENT), 'name'));
		$this->assertCount(2, $this->rows($module, TAnalyticsSchema::SESSION));

		$this->action->actionErase(['analytics/erase', 'alice']);
		$this->assertSame("0 rows deleted.\n", $this->written());
	}

	public function testEraseOfAModuleThatRecordsNoUserDeletesNothing(): void
	{
		$module = $this->module(['UserMode' => 'None']);
		$this->login('alice');
		$this->view($module, 'a', self::NOW - 60);
		$this->action->actionErase(['analytics/erase', 'alice']);
		$this->assertSame("0 rows deleted.\n", $this->written());
		$this->action->actionErase(['analytics/erase', '']);
		$this->assertSame("0 rows deleted.\n", $this->written());
		$this->assertCount(1, $this->rows($module, TAnalyticsSchema::SESSION));
	}

	public function testEraseTakesTheNameAsText(): void
	{
		$module = $this->module(['UserMode' => 'Name']);
		$this->login('alice');
		$this->view($module, 'a', self::NOW - 60);
		foreach (['%', "alice' OR '1'='1", 'alic_'] as $name) {
			$this->action->actionErase(['analytics/erase', $name]);
			$this->assertSame("0 rows deleted.\n", $this->written());
		}
		$this->assertCount(1, $this->rows($module, TAnalyticsSchema::SESSION));
		$this->action->actionErase(['analytics/erase', 'alice']);
		$this->assertSame("2 rows deleted.\n", $this->written());
	}

	/**
	 * @return array<string, array{string[], string, string}> the arguments, then the driver and the first statement
	 */
	public static function drivers(): array
	{
		return [
			'none is sqlite' => [['analytics/schema'], 'sqlite', 'CREATE TABLE IF NOT EXISTS analytics_session (id INTEGER PRIMARY KEY AUTOINCREMENT, '],
			'sqlite' => [['analytics/schema', 'sqlite'], 'sqlite', 'CREATE TABLE IF NOT EXISTS analytics_session (id INTEGER PRIMARY KEY AUTOINCREMENT, '],
			'mysql' => [['analytics/schema', 'mysql'], 'mysql', 'CREATE TABLE IF NOT EXISTS analytics_session (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, '],
			'pgsql' => [['analytics/schema', 'pgsql'], 'pgsql', 'CREATE TABLE IF NOT EXISTS analytics_session (id BIGSERIAL PRIMARY KEY, '],
		];
	}

	/**
	 * @dataProvider drivers
	 * @param string[] $args
	 * @param string $driver
	 * @param string $first
	 */
	public function testSchemaPrintsTheStatementsOfADriverWithoutAModule(array $args, string $driver, string $first): void
	{
		$this->assertTrue($this->action->actionSchema($args));
		$output = $this->written();
		$this->assertSame(TAnalyticsSchema::getScript($driver, 'analytics_'), $output);
		$lines = \explode("\n", $output);
		$this->assertSame('-- prado-analytics schema for ' . $driver . '; generated from TAnalyticsSchema.', $lines[0]);
		$this->assertStringStartsWith($first, $lines[1]);
		foreach (TAnalyticsSchema::getTables() as $table) {
			$this->assertStringContainsString('CREATE TABLE IF NOT EXISTS analytics_' . $table . ' (', $output);
		}
		$this->assertStringEndsWith(";\n", $output);
	}

	public function testSchemaTakesThePrefixOfTheModuleAndTouchesNoTable(): void
	{
		$module = $this->module(['TablePrefix' => 'stats_']);
		$this->assertTrue($this->action->actionSchema(['analytics/schema', 'mysql']));
		$output = $this->written();
		$this->assertSame(TAnalyticsSchema::getScript('mysql', 'stats_'), $output);
		$this->assertStringContainsString('CREATE TABLE IF NOT EXISTS stats_hit (', $output);
		$this->assertStringNotContainsString('analytics_', $output);
		$this->assertFalse($module->connection->getActive(), 'printing the schema opens no connection');
	}

	/**
	 * @return array<string, array{string}>
	 */
	public static function unknownDrivers(): array
	{
		return ['another database' => ['oracle'], 'empty' => [''], 'another case' => ['MySQL'], 'a statement' => ['sqlite; DROP TABLE x']];
	}

	/**
	 * @dataProvider unknownDrivers
	 * @param string $driver
	 */
	public function testSchemaOfAnUnknownDriverIsAnError(string $driver): void
	{
		$this->assertTrue($this->action->actionSchema(['analytics/schema', $driver]));
		$this->assertSame(
			"The analytics tables have no schema for the database driver '" . $driver . "'; the supported drivers are sqlite, mysql, pgsql.",
			$this->errorOf($this->written())
		);
	}
}
