<?php

namespace belisoful\Analytics\Test\Unit\Data;

use belisoful\Analytics\Data\TAnalyticsSchema;
use belisoful\Analytics\Data\TAnalyticsStore;
use belisoful\Analytics\TAnalyticsHeatKind;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Prado\Data\TDbConnection;
use Prado\Exceptions\TConfigurationException;
use Prado\Exceptions\TDbException;
use Prado\Exceptions\TInvalidDataValueException;

class TAnalyticsStoreTest extends TestCase
{
	private DriverConnection $connection;

	private TAnalyticsStore $store;

	protected function setUp(): void
	{
		TAnalyticsSchema::reset();
		$this->connection = new DriverConnection('sqlite::memory:');
		$this->store = new TAnalyticsStore($this->connection);
	}

	public function testTheDefaultPrefixIsAnalytics(): void
	{
		$this->assertSame('analytics_', $this->store->getPrefix());
		$this->assertSame('analytics_session', $this->store->table(TAnalyticsSchema::SESSION));
		$this->assertSame('analytics_hit', $this->store->table('hit'));
	}

	public function testAPrefixNamesTheTables(): void
	{
		$store = new TAnalyticsStore($this->connection, 'web_');
		$this->assertSame('web_', $store->getPrefix());
		$this->assertSame('web_event', $store->table('event'));
		$this->assertSame(1, $store->insert('heat', $this->heat()));
		$this->assertSame(1, $store->count('heat'));
		$this->assertSame(1, (int) $this->connection->createCommand('SELECT COUNT(*) FROM web_heat')->queryScalar());
		// The tables of the default prefix are other tables.
		$this->assertSame(0, $this->store->count('heat'));
	}

	public function testAPrefixThatIsNoPlainIdentifierIsRefused(): void
	{
		foreach (['', 'web-', '1web', 'web site', 'x; DROP TABLE y', \str_repeat('a', 33)] as $prefix) {
			try {
				new TAnalyticsStore($this->connection, $prefix);
				$this->fail('The prefix ' . $prefix . ' is taken.');
			} catch (TConfigurationException $e) {
				$this->assertSame('analytics_db_prefix_invalid', $e->getErrorCode());
			}
		}
		$this->assertSame([], $this->connection->statements);
	}

	public function testConstructingAStoreOpensNoConnection(): void
	{
		$this->assertFalse($this->connection->getActive());
		$this->assertSame([], $this->connection->statements);
	}

	public function testGetConnectionOpensTheConnectionAndCreatesTheTablesOnFirstUse(): void
	{
		$connection = $this->store->getConnection();
		$this->assertSame($this->connection, $connection);
		$this->assertTrue($connection->getActive());
		$this->assertSame(
			['analytics_event', 'analytics_heat', 'analytics_hit', 'analytics_session'],
			$this->tables()
		);
		$created = \count($this->connection->statements);
		$this->store->getConnection();
		(new TAnalyticsStore($this->connection))->getConnection();
		$this->assertCount($created, $this->connection->statements);
	}

	public function testWithoutAutoCreateTheConnectionIsOpenedAndNoTableIsCreated(): void
	{
		$store = new TAnalyticsStore($this->connection, 'analytics_', false);
		$connection = $store->getConnection();
		$this->assertSame($this->connection, $connection);
		$this->assertTrue($connection->getActive());
		$this->assertSame([], $this->connection->statements);
		$this->assertSame([], $this->tables());
		try {
			$store->count('session');
			$this->fail('A table exists that nothing created.');
		} catch (TDbException $e) {
			$this->assertStringContainsString('analytics_session', $e->getMessage());
		}
	}

	public function testWithoutAutoCreateTheStoreWorksOnTablesThatExist(): void
	{
		$this->connection->setActive(true);
		$this->connection->getPdoInstance()->exec(TAnalyticsSchema::getScript('sqlite', 'web_'));
		$store = new TAnalyticsStore($this->connection, 'web_', false);
		$this->assertSame(1, $store->insert('session', AnalyticsRows::session()));
		$this->assertSame(1, $store->count('session'));
	}

	public function testInsertReturnsTheIdOfTheNewRow(): void
	{
		$this->assertSame(1, $this->store->insert('session', AnalyticsRows::session(['visitor' => 'a'])));
		$this->assertSame(2, $this->store->insert('session', AnalyticsRows::session(['visitor' => 'b'])));
		$this->assertSame(1, $this->store->insert('hit', AnalyticsRows::hit(['session_id' => 2])));
		$this->assertSame(1, $this->store->insert('event', AnalyticsRows::event(['session_id' => 2])));
		$this->assertSame(1, $this->store->insert('heat', $this->heat()));
		$this->assertSame(2, $this->store->count('session'));
		$this->assertSame(1, $this->store->count('hit'));
		$this->assertSame(1, $this->store->count('event'));
		$this->assertSame(1, $this->store->count('heat'));
	}

	public function testInsertWritesTheValuesItIsGiven(): void
	{
		$id = $this->store->insert('session', AnalyticsRows::session([
			'visitor' => 'v1',
			'user_id' => 'alice',
			'started_at' => 1790683200,
			'last_at' => 1790683260,
			'is_new' => 1,
			'entry_path' => "/it's \"quoted\"; -- :name ?",
			'source' => 'Zoë 日本語 🚀',
			'ip' => null,
		]));
		$row = $this->store->findSession($id);
		$this->assertNotNull($row);
		$this->assertSame('v1', $row['visitor']);
		$this->assertSame('alice', $row['user_id']);
		$this->assertSame(1790683200, (int) $row['started_at']);
		$this->assertSame(1790683260, (int) $row['last_at']);
		$this->assertSame(20725, (int) $row['day']);
		$this->assertSame(12, (int) $row['hour']);
		$this->assertSame(1, (int) $row['is_new']);
		$this->assertSame("/it's \"quoted\"; -- :name ?", $row['entry_path']);
		$this->assertSame('Zoë 日本語 🚀', $row['source']);
		$this->assertNull($row['ip']);
	}

	public function testInsertLeavesAColumnItIsNotGivenAtItsDefault(): void
	{
		$this->store->insert('hit', AnalyticsRows::hit(['hit_key' => 'k1']));
		$row = $this->store->findHit('k1');
		$this->assertNotNull($row);
		$this->assertSame(0, (int) $row['engaged_ms']);
		$this->assertSame(0, (int) $row['scroll']);
		$this->assertSame(0, (int) $row['client_events']);
		$this->assertNull($row['lcp']);
		$this->assertNull($row['load_ms']);
	}

	public function testInsertStoresAFloat(): void
	{
		$id = $this->store->insert('event', AnalyticsRows::event(['value' => 49.95]));
		$row = $this->connection->createCommand('SELECT value FROM analytics_event WHERE id = ' . $id)->queryRow();
		$this->assertEqualsWithDelta(49.95, (float) $row['value'], 1e-9);
	}

	public function testInsertRefusesAColumnThatIsNotOfTheTable(): void
	{
		foreach (['id', 'nope', 'visitor; DROP TABLE analytics_session', 'hit_key', 'VISITOR', ''] as $column) {
			try {
				$this->store->insert('session', AnalyticsRows::session() + [$column => 1]);
				$this->fail('The column ' . $column . ' is taken.');
			} catch (TInvalidDataValueException $e) {
				$this->assertSame('analytics_db_column_unknown', $e->getErrorCode());
				$this->assertStringContainsString("'session'", $e->getMessage());
			}
		}
		// No statement was made of the refused rows.
		$this->assertSame([], $this->connection->statements);
		$this->assertSame(0, $this->store->count('session'));
	}

	public function testTheMessageOfARefusedColumnNamesItAndTheTable(): void
	{
		$this->expectException(TInvalidDataValueException::class);
		$this->expectExceptionMessage("'nope' is no column of the analytics table 'hit'.");
		$this->store->insert('hit', ['nope' => 1]);
	}

	public function testAnUnknownTableIsRefused(): void
	{
		foreach ([
			fn () => $this->store->insert('visits', ['visitor' => 'a']),
			fn () => $this->store->update('visits', 1, ['visitor' => 'a']),
			fn () => $this->store->count('visits'),
			fn () => $this->store->count('session; DROP TABLE analytics_session'),
		] as $index => $call) {
			try {
				$call();
				$this->fail('call ' . $index . ' takes the table');
			} catch (TConfigurationException $e) {
				$this->assertSame('analytics_db_table_unknown', $e->getErrorCode());
			}
		}
		$this->assertSame([], $this->connection->statements);
	}

	public function testOnPostgresqlTheIdIsReadFromTheSequenceOfTheTable(): void
	{
		$this->store->getConnection();
		$this->connection->driver = 'pgsql';
		$this->assertSame(1, $this->store->insert('session', AnalyticsRows::session()));
		$this->assertSame(1, $this->store->insert('hit', AnalyticsRows::hit()));
		$this->assertSame(['analytics_session_id_seq', 'analytics_hit_id_seq'], $this->connection->sequences);

		$this->connection->sequences = [];
		$store = new TAnalyticsStore($this->connection, 'web_', false);
		$this->connection->getPdoInstance()->exec(TAnalyticsSchema::getScript('sqlite', 'web_'));
		$store->insert('event', AnalyticsRows::event());
		$this->assertSame(['web_event_id_seq'], $this->connection->sequences);
	}

	/**
	 * @return array<string, array{string}>
	 */
	public static function provideDriversWithoutSequences(): array
	{
		return ['sqlite' => ['sqlite'], 'mysql' => ['mysql']];
	}

	#[DataProvider('provideDriversWithoutSequences')]
	public function testOnOtherDriversTheIdIsTheLastInsertId(string $driver): void
	{
		$this->store->getConnection();
		$this->connection->driver = $driver;
		$this->assertSame(1, $this->store->insert('session', AnalyticsRows::session()));
		$this->assertSame(2, $this->store->insert('session', AnalyticsRows::session()));
		$this->assertSame(['', ''], $this->connection->sequences);
	}

	public function testUpdateSetsColumnsOfOneRow(): void
	{
		$first = $this->store->insert('session', AnalyticsRows::session(['visitor' => 'a']));
		$second = $this->store->insert('session', AnalyticsRows::session(['visitor' => 'b']));
		$changed = $this->store->update('session', $first, ['last_at' => 500, 'exit_path' => "/o'brien", 'user_id' => 'alice']);
		$this->assertSame(1, $changed);
		$row = $this->store->findSession($first);
		$this->assertSame(500, (int) $row['last_at']);
		$this->assertSame("/o'brien", $row['exit_path']);
		$this->assertSame('alice', $row['user_id']);
		$other = $this->store->findSession($second);
		$this->assertSame(0, (int) $other['last_at']);
		$this->assertSame('/', $other['exit_path']);
		$this->assertNull($other['user_id']);
	}

	public function testUpdateSetsAColumnToNull(): void
	{
		$id = $this->store->insert('session', AnalyticsRows::session(['user_id' => 'alice', 'ip' => '203.0.113.0']));
		$this->assertSame(1, $this->store->update('session', $id, ['user_id' => null, 'ip' => null]));
		$row = $this->store->findSession($id);
		$this->assertNull($row['user_id']);
		$this->assertNull($row['ip']);
	}

	public function testUpdateAddsToColumns(): void
	{
		$id = $this->store->insert('session', AnalyticsRows::session(['pageviews' => 2, 'hits' => 3, 'engaged_ms' => 1000]));
		$this->assertSame(1, $this->store->update('session', $id, [], ['pageviews' => 1, 'hits' => 2, 'engaged_ms' => -400, 'events' => 0]));
		$row = $this->store->findSession($id);
		$this->assertSame(3, (int) $row['pageviews']);
		$this->assertSame(5, (int) $row['hits']);
		$this->assertSame(600, (int) $row['engaged_ms']);
		$this->assertSame(0, (int) $row['events']);
	}

	public function testUpdateRaisesAColumnThatIsLowerAndLeavesOneThatIsNot(): void
	{
		$this->store->insert('hit', AnalyticsRows::hit(['hit_key' => 'k', 'scroll' => 40, 'scroll_px' => 900, 'lcp' => null, 'engaged_ms' => 70]));
		$this->assertSame(1, $this->store->update('hit', 1, [], [], ['scroll' => 75, 'scroll_px' => 300, 'lcp' => 2500, 'engaged_ms' => 70]));
		$row = $this->store->findHit('k');
		$this->assertSame(75, (int) $row['scroll'], 'a lower value is raised');
		$this->assertSame(900, (int) $row['scroll_px'], 'a higher value stays');
		$this->assertSame(2500, (int) $row['lcp'], 'null is raised');
		$this->assertSame(70, (int) $row['engaged_ms'], 'an equal value stays');
		$this->assertSame(1, $this->store->update('hit', 1, [], [], ['scroll' => 74]));
		$this->assertSame(75, (int) $this->store->findHit('k')['scroll']);
	}

	public function testUpdateSetsAddsAndRaisesInOneStatement(): void
	{
		$this->store->insert('hit', AnalyticsRows::hit(['hit_key' => 'k', 'scroll' => 10, 'engaged_ms' => 100]));
		$before = \count($this->connection->statements);
		$this->assertSame(1, $this->store->update('hit', 1, ['title' => 'Pricing'], ['engaged_ms' => 50, 'client_events' => 2], ['scroll' => 60]));
		$this->assertCount($before + 1, $this->connection->statements);
		$row = $this->store->findHit('k');
		$this->assertSame('Pricing', $row['title']);
		$this->assertSame(150, (int) $row['engaged_ms']);
		$this->assertSame(2, (int) $row['client_events']);
		$this->assertSame(60, (int) $row['scroll']);
	}

	public function testUpdateWithNothingToChangeRunsNoStatement(): void
	{
		$this->store->insert('session', AnalyticsRows::session());
		$before = \count($this->connection->statements);
		$this->assertSame(0, $this->store->update('session', 1, []));
		$this->assertSame(0, $this->store->update('session', 1, [], [], []));
		$this->assertCount($before, $this->connection->statements);
	}

	public function testUpdateOfARowThatDoesNotExistChangesNone(): void
	{
		$this->store->insert('session', AnalyticsRows::session());
		$this->assertSame(0, $this->store->update('session', 99, ['last_at' => 5]));
		$this->assertSame(0, (int) $this->store->findSession(1)['last_at']);
	}

	public function testUpdateRefusesAColumnThatIsNotOfTheTableInAnyList(): void
	{
		$id = $this->store->insert('session', AnalyticsRows::session(['pageviews' => 1]));
		$before = \count($this->connection->statements);
		foreach ([
			[['nope' => 1], [], []],
			[['last_at' => 9], ['pageviews = 99, hits' => 1], []],
			[['last_at' => 9], [], ['id' => 5]],
			[['last_at' => 9], ['scroll' => 1], []],
		] as [$set, $add, $max]) {
			try {
				$this->store->update('session', $id, $set, $add, $max);
				$this->fail('A column that is not of the table is taken.');
			} catch (TInvalidDataValueException $e) {
				$this->assertSame('analytics_db_column_unknown', $e->getErrorCode());
			}
		}
		$this->assertCount($before, $this->connection->statements);
		$row = $this->store->findSession($id);
		$this->assertSame(0, (int) $row['last_at']);
		$this->assertSame(1, (int) $row['pageviews']);
	}

	public function testFindSessionAndFindHit(): void
	{
		$this->assertNull($this->store->findSession(1));
		$this->assertNull($this->store->findHit('k1'));
		$session = $this->store->insert('session', AnalyticsRows::session(['visitor' => 'a', 'entry_path' => '/in']));
		$this->store->insert('hit', AnalyticsRows::hit(['hit_key' => 'k1', 'session_id' => $session, 'path' => '/one']));
		$this->store->insert('hit', AnalyticsRows::hit(['hit_key' => 'k2', 'session_id' => $session, 'path' => '/two']));
		$row = $this->store->findSession($session);
		$this->assertSame($session, (int) $row['id']);
		$this->assertSame('/in', $row['entry_path']);
		$this->assertSame(\array_merge(['id'], \array_keys(TAnalyticsSchema::getColumns('session', 'sqlite'))), \array_keys($row));
		$this->assertNull($this->store->findSession($session + 1));
		$hit = $this->store->findHit('k2');
		$this->assertSame(2, (int) $hit['id']);
		$this->assertSame('/two', $hit['path']);
		$this->assertSame(\array_merge(['id'], \array_keys(TAnalyticsSchema::getColumns('hit', 'sqlite'))), \array_keys($hit));
		$this->assertNull($this->store->findHit('k3'));
		$this->assertNull($this->store->findHit("k1' OR '1'='1"));
	}

	public function testFindOpenSessionReturnsTheMostRecentSessionOfTheVisitorThatIsStillOpen(): void
	{
		$this->assertNull($this->store->findOpenSession('a', 0));
		$old = $this->store->insert('session', AnalyticsRows::session(['visitor' => 'a', 'last_at' => 1000]));
		$recent = $this->store->insert('session', AnalyticsRows::session(['visitor' => 'a', 'last_at' => 3000]));
		$middle = $this->store->insert('session', AnalyticsRows::session(['visitor' => 'a', 'last_at' => 2000]));
		$other = $this->store->insert('session', AnalyticsRows::session(['visitor' => 'b', 'last_at' => 9000]));

		$this->assertSame($recent, (int) $this->store->findOpenSession('a', 0)['id']);
		$this->assertSame($recent, (int) $this->store->findOpenSession('a', 2500)['id']);
		$this->assertSame($recent, (int) $this->store->findOpenSession('a', 3000)['id'], 'a session last active at the time is still open');
		$this->assertNull($this->store->findOpenSession('a', 3001));
		$this->assertSame($other, (int) $this->store->findOpenSession('b', 3001)['id']);
		$this->assertNull($this->store->findOpenSession('c', 0));
		$this->assertSame(3, $middle);
		$this->assertSame(1, $old);
	}

	public function testOfTwoSessionsLastActiveAtTheSameTimeTheLaterOneIsOpen(): void
	{
		$this->store->insert('session', AnalyticsRows::session(['visitor' => 'a', 'last_at' => 1000]));
		$second = $this->store->insert('session', AnalyticsRows::session(['visitor' => 'a', 'last_at' => 1000]));
		$row = $this->store->findOpenSession('a', 1000);
		$this->assertSame($second, (int) $row['id']);
		$this->assertSame('a', $row['visitor']);
	}

	public function testIsKnownVisitor(): void
	{
		$this->assertFalse($this->store->isKnownVisitor('a'));
		$this->store->insert('session', AnalyticsRows::session(['visitor' => 'a']));
		$this->store->insert('session', AnalyticsRows::session(['visitor' => 'a']));
		$this->assertTrue($this->store->isKnownVisitor('a'));
		$this->assertFalse($this->store->isKnownVisitor('b'));
		$this->assertFalse($this->store->isKnownVisitor(''));
		$this->assertFalse($this->store->isKnownVisitor("x' OR '1'='1"));
	}

	public function testAddHeatCreatesACellAndThenAddsToIt(): void
	{
		$this->store->addHeat('/pricing', 20725, TAnalyticsHeatKind::Click, 0, '#buy', 3, 4);
		$rows = $this->heatRows();
		$this->assertCount(1, $rows);
		$this->assertSame(
			['path' => '/pricing', 'day' => 20725, 'kind' => 1, 'device' => 0, 'selector' => '#buy', 'gx' => 3, 'gy' => 4, 'n' => 1],
			$rows[0]
		);
		$this->store->addHeat('/pricing', 20725, TAnalyticsHeatKind::Click, 0, '#buy', 3, 4);
		$this->store->addHeat('/pricing', 20725, TAnalyticsHeatKind::Click, 0, '#buy', 3, 4, 5);
		$rows = $this->heatRows();
		$this->assertCount(1, $rows);
		$this->assertSame(7, $rows[0]['n']);
	}

	public function testACellIsOneOfAPathDayKindDeviceSelectorColumnAndRow(): void
	{
		$cells = [
			['/pricing', 20725, 1, 0, '#buy', 3, 4],
			['/pricing/', 20725, 1, 0, '#buy', 3, 4],
			['/pricing', 20726, 1, 0, '#buy', 3, 4],
			['/pricing', 20725, 2, 0, '#buy', 3, 4],
			['/pricing', 20725, 1, 1, '#buy', 3, 4],
			['/pricing', 20725, 1, 0, '', 3, 4],
			['/pricing', 20725, 1, 0, '#buy', 4, 3],
			['/pricing', 20725, 1, 0, '#buy', 34, 0],
			['/pricing', 20725, 1, 0, '#buy', 3, 40],
		];
		foreach ($cells as $index => $cell) {
			$this->store->addHeat(...[...$cell, $index + 1]);
		}
		$rows = $this->heatRows();
		$this->assertCount(\count($cells), $rows);
		foreach ($cells as $index => $cell) {
			$this->assertSame([...$cell, $index + 1], \array_values($rows[$index]));
		}
		$this->assertCount(\count($cells), \array_unique(\array_column(
			$this->connection->createCommand('SELECT bin FROM analytics_heat')->queryAll(),
			'bin'
		)));
		// Each is added to on its own.
		foreach ($cells as $cell) {
			$this->store->addHeat(...$cell);
		}
		$this->assertSame(\range(2, \count($cells) + 1), \array_column($this->heatRows(), 'n'));
	}

	public function testPurgeDeletesWhatIsOlderThanATime(): void
	{
		$old = $this->store->insert('session', AnalyticsRows::session(['visitor' => 'old', 'started_at' => 100, 'last_at' => 999]));
		$edge = $this->store->insert('session', AnalyticsRows::session(['visitor' => 'edge', 'started_at' => 100, 'last_at' => 1000]));
		$long = $this->store->insert('session', AnalyticsRows::session(['visitor' => 'long', 'started_at' => 100, 'last_at' => 5000]));
		$this->store->insert('hit', AnalyticsRows::hit(['hit_key' => 'h-old', 'session_id' => $old, 'at' => 999]));
		$this->store->insert('hit', AnalyticsRows::hit(['hit_key' => 'h-edge', 'session_id' => $edge, 'at' => 1000]));
		$this->store->insert('hit', AnalyticsRows::hit(['hit_key' => 'h-long-early', 'session_id' => $long, 'at' => 100]));
		$this->store->insert('hit', AnalyticsRows::hit(['hit_key' => 'h-long-late', 'session_id' => $long, 'at' => 5000]));
		$this->store->insert('event', AnalyticsRows::event(['session_id' => $old, 'at' => 500, 'name' => 'e-old']));
		$this->store->insert('event', AnalyticsRows::event(['session_id' => $edge, 'at' => 1000, 'name' => 'e-edge']));
		$this->store->insert('event', AnalyticsRows::event(['session_id' => $long, 'at' => 999, 'name' => 'e-long-early']));
		$this->store->addHeat('/', 9, 1, 0, '', 1, 1);
		$this->store->addHeat('/', 10, 1, 0, '', 1, 1);
		$this->store->addHeat('/', 11, 1, 0, '', 1, 1);

		// One session, two hits, two events and one cell.
		$this->assertSame(6, $this->store->purge(1000, 10));

		$this->assertSame(['edge', 'long'], $this->column('session', 'visitor'));
		$this->assertSame(['h-edge', 'h-long-late'], $this->column('hit', 'hit_key'));
		$this->assertSame(['e-edge'], $this->column('event', 'name'));
		$this->assertSame([10, 11], \array_map('intval', $this->column('heat', 'day')));
		$this->assertSame(0, $this->store->purge(1000, 10));
	}

	public function testPurgeOfEmptyTablesDeletesNothing(): void
	{
		$this->assertSame(0, $this->store->purge(\PHP_INT_MAX, \PHP_INT_MAX));
	}

	public function testPurgeOfEverything(): void
	{
		$this->store->insert('session', AnalyticsRows::session(['last_at' => 10]));
		$this->store->insert('hit', AnalyticsRows::hit(['at' => 10]));
		$this->store->insert('event', AnalyticsRows::event(['at' => 10]));
		$this->store->addHeat('/', 5, 1, 0, '', 1, 1);
		$this->assertSame(4, $this->store->purge(11, 6));
		foreach (TAnalyticsSchema::getTables() as $table) {
			$this->assertSame(0, $this->store->count($table), $table);
		}
	}

	public function testEraseUserDeletesEverySessionOfTheUserWithItsHitsAndEvents(): void
	{
		[$alice1, $alice2, $bob, $guest] = $this->people();

		// Two sessions, three hits and two events.
		$this->assertSame(7, $this->store->eraseUser('alice'));

		$this->assertSame([$bob, $guest], \array_map('intval', $this->column('session', 'id')));
		$this->assertSame(['h-bob', 'h-guest'], $this->column('hit', 'hit_key'));
		$this->assertSame(['e-bob'], $this->column('event', 'name'));
		$this->assertSame(1, $this->store->count('heat'), 'a heat-map cell is a count with no session');
		$this->assertSame(0, $this->store->eraseUser('alice'));
		$this->assertSame(0, $this->store->eraseUser('nobody'));
		$this->assertSame(1, $alice1);
		$this->assertSame(2, $alice2);
	}

	public function testEraseUserTakesTheNameAsAValue(): void
	{
		$this->people();
		$this->assertSame(0, $this->store->eraseUser("alice' OR '1'='1"));
		$this->assertSame(0, $this->store->eraseUser(''));
		$this->assertSame(0, $this->store->eraseUser('ALICE'));
		$this->assertSame(4, $this->store->count('session'));
	}

	public function testEraseVisitorDeletesEverySessionOfTheVisitorWithItsHitsAndEvents(): void
	{
		[, , $bob, $guest] = $this->people();

		// The visitor of alice's first session is also the guest's: two sessions, three hits, one event.
		$this->assertSame(6, $this->store->eraseVisitor('v-shared'));

		$this->assertSame([2, $bob], \array_map('intval', $this->column('session', 'id')));
		$this->assertSame(['h-alice-3', 'h-bob'], $this->column('hit', 'hit_key'));
		$this->assertSame(['e-alice-2', 'e-bob'], $this->column('event', 'name'));
		$this->assertSame(0, $this->store->eraseVisitor('v-shared'));
		$this->assertSame(4, $guest);
	}

	public function testEraseRunsInOneTransactionThatIsRolledBackWhenItFails(): void
	{
		$this->people();
		// Without the session table the last of the three statements fails.
		$this->connection->createCommand('ALTER TABLE analytics_session RENAME TO analytics_session_kept')->execute();
		$this->connection->createCommand('CREATE VIEW analytics_session AS SELECT * FROM analytics_session_kept')->execute();
		try {
			$this->store->eraseUser('alice');
			$this->fail('A view takes a DELETE.');
		} catch (TDbException $e) {
			$this->assertNull($this->connection->getCurrentTransaction());
		}
		$this->assertSame(5, $this->store->count('hit'), 'the hits deleted before the failure are back');
		$this->assertSame(3, $this->store->count('event'));
	}

	public function testTransactionCommitsAndReturnsWhatTheFunctionReturns(): void
	{
		$result = $this->store->transaction(function (): string {
			$this->assertNotNull($this->connection->getCurrentTransaction());
			$this->store->insert('session', AnalyticsRows::session());
			return 'done';
		});
		$this->assertSame('done', $result);
		$this->assertNull($this->connection->getCurrentTransaction());
		$this->assertSame(1, $this->store->count('session'));
	}

	public function testTransactionRollsBackAndThrowsWhatTheFunctionThrows(): void
	{
		$this->store->insert('session', AnalyticsRows::session(['visitor' => 'kept']));
		$thrown = new \RuntimeException('stop');
		try {
			$this->store->transaction(function () use ($thrown): void {
				$this->store->insert('session', AnalyticsRows::session(['visitor' => 'lost']));
				$this->store->update('session', 1, ['visitor' => 'changed']);
				throw $thrown;
			});
			$this->fail('The exception of the function is not thrown.');
		} catch (\RuntimeException $e) {
			$this->assertSame($thrown, $e);
		}
		$this->assertNull($this->connection->getCurrentTransaction());
		$this->assertSame(['kept'], $this->column('session', 'visitor'));
	}

	public function testTransactionRollsBackOnAnErrorThatIsNoException(): void
	{
		try {
			$this->store->transaction(function (): void {
				$this->store->insert('session', AnalyticsRows::session());
				throw new \TypeError('wrong');
			});
			$this->fail('The error of the function is not thrown.');
		} catch (\TypeError $e) {
			$this->assertSame('wrong', $e->getMessage());
		}
		$this->assertSame(0, $this->store->count('session'));
	}

	public function testTransactionCreatesTheTablesBeforeItBegins(): void
	{
		$this->assertSame(5, $this->store->transaction(fn (): int => 5));
		$this->assertCount(4, $this->tables());
	}

	public function testCountCountsTheRowsOfATable(): void
	{
		foreach (TAnalyticsSchema::getTables() as $table) {
			$this->assertSame(0, $this->store->count($table), $table);
		}
		$this->store->insert('event', AnalyticsRows::event());
		$this->store->insert('event', AnalyticsRows::event());
		$this->store->insert('event', AnalyticsRows::event());
		$this->assertSame(3, $this->store->count('event'));
		$this->assertSame(0, $this->store->count('hit'));
	}

	/**
	 * Inserts alice (two sessions, three hits, two events), bob and a guest (one session, one hit each; bob one event) and a heat-map cell.
	 * @return int[] the ids of the sessions: alice's two, bob's and the guest's
	 */
	private function people(): array
	{
		$alice1 = $this->store->insert('session', AnalyticsRows::session(['visitor' => 'v-shared', 'user_id' => 'alice']));
		$alice2 = $this->store->insert('session', AnalyticsRows::session(['visitor' => 'v-alice', 'user_id' => 'alice']));
		$bob = $this->store->insert('session', AnalyticsRows::session(['visitor' => 'v-bob', 'user_id' => 'bob']));
		$guest = $this->store->insert('session', AnalyticsRows::session(['visitor' => 'v-shared', 'user_id' => null]));
		$this->store->insert('hit', AnalyticsRows::hit(['hit_key' => 'h-alice-1', 'session_id' => $alice1, 'visitor' => 'v-shared']));
		$this->store->insert('hit', AnalyticsRows::hit(['hit_key' => 'h-alice-2', 'session_id' => $alice1, 'visitor' => 'v-shared']));
		$this->store->insert('hit', AnalyticsRows::hit(['hit_key' => 'h-alice-3', 'session_id' => $alice2, 'visitor' => 'v-alice']));
		$this->store->insert('hit', AnalyticsRows::hit(['hit_key' => 'h-bob', 'session_id' => $bob, 'visitor' => 'v-bob']));
		$this->store->insert('hit', AnalyticsRows::hit(['hit_key' => 'h-guest', 'session_id' => $guest, 'visitor' => 'v-shared']));
		$this->store->insert('event', AnalyticsRows::event(['session_id' => $alice1, 'visitor' => 'v-shared', 'name' => 'e-alice-1']));
		$this->store->insert('event', AnalyticsRows::event(['session_id' => $alice2, 'visitor' => 'v-alice', 'name' => 'e-alice-2']));
		$this->store->insert('event', AnalyticsRows::event(['session_id' => $bob, 'visitor' => 'v-bob', 'name' => 'e-bob']));
		$this->store->addHeat('/', 20725, 1, 0, '', 1, 1);
		return [$alice1, $alice2, $bob, $guest];
	}

	/**
	 * @return array<string, int|string> a row of the heat table
	 */
	private function heat(): array
	{
		return ['bin' => \md5('cell'), 'path' => '/', 'day' => 20725, 'kind' => 1, 'device' => 0, 'selector' => '', 'gx' => 1, 'gy' => 2, 'n' => 1];
	}

	/**
	 * @return array<int, array<string, int|string>> the cells in the order they were created, without `id` and `bin`
	 */
	private function heatRows(): array
	{
		$rows = $this->connection->createCommand('SELECT path, day, kind, device, selector, gx, gy, n FROM analytics_heat ORDER BY id')->queryAll();
		return \array_map(fn (array $row): array => [
			'path' => (string) $row['path'],
			'day' => (int) $row['day'],
			'kind' => (int) $row['kind'],
			'device' => (int) $row['device'],
			'selector' => (string) $row['selector'],
			'gx' => (int) $row['gx'],
			'gy' => (int) $row['gy'],
			'n' => (int) $row['n'],
		], $rows);
	}

	/**
	 * @param string $table
	 * @param string $column
	 * @return array<int, mixed> a column of a table in id order
	 */
	private function column(string $table, string $column): array
	{
		return \array_column($this->connection->createCommand('SELECT ' . $column . ' FROM analytics_' . $table . ' ORDER BY id')->queryAll(), $column);
	}

	/**
	 * @return string[] the tables of the connection
	 */
	private function tables(): array
	{
		$rows = $this->connection->createCommand("SELECT name FROM sqlite_master WHERE type = 'table' AND name LIKE 'analytics!_%' ESCAPE '!' ORDER BY name")->queryAll();
		return \array_column($rows, 'name');
	}
}
