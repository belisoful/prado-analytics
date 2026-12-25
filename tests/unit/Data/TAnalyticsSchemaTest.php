<?php

namespace belisoful\Analytics\Test\Unit\Data;

use belisoful\Analytics\Data\TAnalyticsSchema;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Prado\Data\TDbConnection;
use Prado\Exceptions\TConfigurationException;

class TAnalyticsSchemaTest extends TestCase
{
	private const HEAT_COLUMNS = 'bin CHAR(32) NOT NULL, path VARCHAR(255) NOT NULL, day INTEGER NOT NULL, kind SMALLINT NOT NULL, '
		. 'device SMALLINT NOT NULL, selector VARCHAR(255) NOT NULL, gx INTEGER NOT NULL, gy INTEGER NOT NULL, n INTEGER NOT NULL DEFAULT 0';

	protected function setUp(): void
	{
		TAnalyticsSchema::reset();
	}

	public function testTheTablesAreTheFourOfTheDocumentedTable(): void
	{
		$this->assertSame(['session', 'hit', 'event', 'heat'], TAnalyticsSchema::getTables());
		$this->assertSame('session', TAnalyticsSchema::SESSION);
		$this->assertSame('hit', TAnalyticsSchema::HIT);
		$this->assertSame('event', TAnalyticsSchema::EVENT);
		$this->assertSame('heat', TAnalyticsSchema::HEAT);
		$this->assertSame(['sqlite', 'mysql', 'pgsql'], TAnalyticsSchema::DRIVERS);
		$this->assertSame(TAnalyticsSchema::DRIVERS, \array_keys(TAnalyticsSchema::PRIMARY_KEYS));
	}

	/**
	 * @return array<string, array{string, string[]}> table, its columns in order
	 */
	public static function provideColumnNames(): array
	{
		return [
			'session' => ['session', [
				'visitor', 'user_id', 'started_at', 'last_at', 'day', 'hour', 'is_new', 'pageviews', 'hits', 'events', 'engaged_ms',
				'entry_path', 'exit_path', 'host', 'referrer_host', 'referrer_path', 'source', 'medium', 'campaign', 'term', 'content',
				'channel', 'device', 'browser', 'browser_version', 'os', 'os_version', 'language', 'country', 'ip', 'screen', 'viewport', 'timezone',
			]],
			'hit' => ['hit', [
				'hit_key', 'session_id', 'visitor', 'at', 'day', 'hour', 'kind', 'path', 'page', 'title', 'prev_path', 'method', 'status',
				'duration_ms', 'target', 'parameter', 'engaged_ms', 'scroll', 'scroll_px', 'scroll_device', 'ttfb', 'fcp', 'lcp', 'inp', 'cls', 'load_ms',
				'client_events', 'heat_points',
			]],
			'event' => ['event', ['session_id', 'hit_id', 'visitor', 'at', 'day', 'hour', 'name', 'category', 'label', 'value', 'path', 'params']],
			'heat' => ['heat', ['bin', 'path', 'day', 'kind', 'device', 'selector', 'gx', 'gy', 'n']],
		];
	}

	/**
	 * @param string[] $columns
	 */
	#[DataProvider('provideColumnNames')]
	public function testATableHasTheSameColumnsOnEveryDriverAndNoId(string $table, array $columns): void
	{
		foreach (TAnalyticsSchema::DRIVERS as $driver) {
			$this->assertSame($columns, \array_keys(TAnalyticsSchema::getColumns($table, $driver)), $driver);
		}
	}

	public function testTimesAndForeignKeysAreWideIntegersOnAServer(): void
	{
		$wide = [
			'session' => ['started_at', 'last_at', 'engaged_ms'],
			'hit' => ['session_id', 'at'],
			'event' => ['session_id', 'at'],
		];
		foreach ($wide as $table => $columns) {
			foreach ($columns as $column) {
				$this->assertStringStartsWith('INTEGER NOT NULL', TAnalyticsSchema::getColumns($table, 'sqlite')[$column], $table . '.' . $column);
				$this->assertStringStartsWith('BIGINT NOT NULL', TAnalyticsSchema::getColumns($table, 'mysql')[$column], $table . '.' . $column);
				$this->assertStringStartsWith('BIGINT NOT NULL', TAnalyticsSchema::getColumns($table, 'pgsql')[$column], $table . '.' . $column);
			}
		}
		$this->assertSame('INTEGER NULL', TAnalyticsSchema::getColumns('event', 'sqlite')['hit_id']);
		$this->assertSame('BIGINT NULL', TAnalyticsSchema::getColumns('event', 'mysql')['hit_id']);
		$this->assertSame('BIGINT NULL', TAnalyticsSchema::getColumns('event', 'pgsql')['hit_id']);
	}

	public function testTheValueOfAnEventIsAFloatingPointNumberOfTheDriver(): void
	{
		$this->assertSame('REAL NULL', TAnalyticsSchema::getColumns('event', 'sqlite')['value']);
		$this->assertSame('DOUBLE NULL', TAnalyticsSchema::getColumns('event', 'mysql')['value']);
		$this->assertSame('DOUBLE PRECISION NULL', TAnalyticsSchema::getColumns('event', 'pgsql')['value']);
	}

	public function testTheOtherDefinitionsAreTheSameOnEveryDriver(): void
	{
		$varies = ['session.started_at', 'session.last_at', 'session.engaged_ms', 'hit.session_id', 'hit.at', 'event.session_id', 'event.hit_id', 'event.at', 'event.value'];
		foreach (TAnalyticsSchema::getTables() as $table) {
			$sqlite = TAnalyticsSchema::getColumns($table, 'sqlite');
			foreach (['mysql', 'pgsql'] as $driver) {
				$other = TAnalyticsSchema::getColumns($table, $driver);
				$differing = [];
				foreach ($sqlite as $column => $definition) {
					if ($other[$column] !== $definition) {
						$differing[] = $table . '.' . $column;
					}
				}
				$this->assertSame(\array_values(\array_filter($varies, fn (string $name): bool => \str_starts_with($name, $table . '.'))), $differing, $driver);
			}
		}
	}

	public function testTheColumnsHoldWhatTheCollectorsCutTextTo(): void
	{
		$session = TAnalyticsSchema::getColumns('session', 'sqlite');
		$this->assertSame('CHAR(32) NOT NULL', $session['visitor']);
		$this->assertSame('VARCHAR(64) NULL', $session['user_id']);
		$this->assertSame('VARCHAR(45) NULL', $session['ip']);
		$this->assertSame('VARCHAR(32) NOT NULL', $session['channel']);
		$this->assertSame('VARCHAR(16) NOT NULL', $session['device']);
		foreach (['source', 'medium', 'campaign', 'term', 'content', 'host', 'referrer_host'] as $column) {
			$this->assertSame('VARCHAR(128) NOT NULL', $session[$column], $column);
		}
		foreach (['entry_path', 'exit_path', 'referrer_path'] as $column) {
			$this->assertSame('VARCHAR(255) NOT NULL', $session[$column], $column);
		}
		foreach (['is_new', 'pageviews', 'hits', 'events', 'engaged_ms'] as $column) {
			$this->assertStringEndsWith('NOT NULL DEFAULT 0', $session[$column], $column);
		}
		$hit = TAnalyticsSchema::getColumns('hit', 'sqlite');
		$this->assertSame('CHAR(32) NOT NULL', $hit['hit_key']);
		$this->assertSame('SMALLINT NOT NULL DEFAULT 0', $hit['kind']);
		$this->assertSame('SMALLINT NOT NULL DEFAULT 200', $hit['status']);
		foreach (['ttfb', 'fcp', 'lcp', 'inp', 'cls', 'load_ms'] as $column) {
			$this->assertSame('INTEGER NULL', $hit[$column], $column);
		}
		$event = TAnalyticsSchema::getColumns('event', 'sqlite');
		$this->assertSame('VARCHAR(64) NOT NULL', $event['name']);
		$this->assertSame('TEXT NULL', $event['params']);
	}

	public function testAnUnknownTableHasNoColumnsAndNoIndexes(): void
	{
		try {
			TAnalyticsSchema::getColumns('visits', 'sqlite');
			$this->fail('getColumns() takes a table that does not exist.');
		} catch (TConfigurationException $e) {
			$this->assertSame('analytics_db_table_unknown', $e->getErrorCode());
			$this->assertStringContainsString("'visits' is no analytics table", $e->getMessage());
		}
		try {
			TAnalyticsSchema::getIndexes('visits');
			$this->fail('getIndexes() takes a table that does not exist.');
		} catch (TConfigurationException $e) {
			$this->assertSame('analytics_db_table_unknown', $e->getErrorCode());
			$this->assertStringContainsString("'visits' is no analytics table", $e->getMessage());
		}
		$this->expectException(TConfigurationException::class);
		TAnalyticsSchema::getCreateStatements('analytics_session', 'sqlite');
	}

	public function testTheIndexes(): void
	{
		$this->assertSame([
			'visitor' => ['visitor, last_at', false],
			'day' => ['day', false],
			'last' => ['last_at', false],
			'user' => ['user_id', false],
		], TAnalyticsSchema::getIndexes('session'));
		$this->assertSame([
			'key' => ['hit_key', true],
			'session' => ['session_id', false],
			'day' => ['day, path', false],
			'at' => ['at', false],
		], TAnalyticsSchema::getIndexes('hit'));
		$this->assertSame([
			'session' => ['session_id', false],
			'day' => ['day, name', false],
			'at' => ['at', false],
		], TAnalyticsSchema::getIndexes('event'));
		$this->assertSame([
			'bin' => ['bin', true],
			'path' => ['path, day', false],
		], TAnalyticsSchema::getIndexes('heat'));
	}

	public function testEveryIndexIsOnColumnsOfItsTable(): void
	{
		foreach (TAnalyticsSchema::getTables() as $table) {
			$columns = TAnalyticsSchema::getColumns($table, 'sqlite');
			foreach (TAnalyticsSchema::getIndexes($table) as $index => [$indexed, $unique]) {
				foreach (\explode(', ', $indexed) as $column) {
					$this->assertArrayHasKey($column, $columns, $table . '.' . $index);
				}
			}
		}
	}

	public function testTheSqliteStatementsOfATable(): void
	{
		$this->assertSame([
			'CREATE TABLE IF NOT EXISTS analytics_heat (id INTEGER PRIMARY KEY AUTOINCREMENT, ' . self::HEAT_COLUMNS . ')',
			'CREATE UNIQUE INDEX IF NOT EXISTS idx_analytics_heat_bin ON analytics_heat (bin)',
			'CREATE INDEX IF NOT EXISTS idx_analytics_heat_path ON analytics_heat (path, day)',
		], TAnalyticsSchema::getCreateStatements('heat', 'sqlite'));
	}

	public function testThePostgresqlStatementsOfATable(): void
	{
		$this->assertSame([
			'CREATE TABLE IF NOT EXISTS analytics_heat (id BIGSERIAL PRIMARY KEY, ' . self::HEAT_COLUMNS . ')',
			'CREATE UNIQUE INDEX IF NOT EXISTS idx_analytics_heat_bin ON analytics_heat (bin)',
			'CREATE INDEX IF NOT EXISTS idx_analytics_heat_path ON analytics_heat (path, day)',
		], TAnalyticsSchema::getCreateStatements('heat', 'pgsql'));
	}

	public function testTheMysqlStatementOfATableHoldsItsIndexes(): void
	{
		$this->assertSame([
			'CREATE TABLE IF NOT EXISTS analytics_heat (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, ' . self::HEAT_COLUMNS
			. ', UNIQUE INDEX idx_analytics_heat_bin (bin), INDEX idx_analytics_heat_path (path, day)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin',
		], TAnalyticsSchema::getCreateStatements('heat', 'mysql'));
	}

	public function testEveryTableHasAStatementForItsTableAndForEachIndex(): void
	{
		foreach (TAnalyticsSchema::getTables() as $table) {
			$indexes = TAnalyticsSchema::getIndexes($table);
			foreach (['sqlite' => 'INTEGER PRIMARY KEY AUTOINCREMENT', 'pgsql' => 'BIGSERIAL PRIMARY KEY'] as $driver => $key) {
				$statements = TAnalyticsSchema::getCreateStatements($table, $driver);
				$this->assertCount(1 + \count($indexes), $statements, $driver . ' ' . $table);
				$this->assertStringStartsWith('CREATE TABLE IF NOT EXISTS analytics_' . $table . ' (id ' . $key . ', ', $statements[0]);
				foreach (TAnalyticsSchema::getColumns($table, $driver) as $column => $definition) {
					$this->assertStringContainsString(', ' . $column . ' ' . $definition, $statements[0]);
				}
				$position = 1;
				foreach ($indexes as $index => [$columns, $unique]) {
					$this->assertSame(
						'CREATE ' . ($unique ? 'UNIQUE ' : '') . 'INDEX IF NOT EXISTS idx_analytics_' . $table . '_' . $index . ' ON analytics_' . $table . ' (' . $columns . ')',
						$statements[$position++]
					);
				}
			}
			$statements = TAnalyticsSchema::getCreateStatements($table, 'mysql');
			$this->assertCount(1, $statements, 'mysql ' . $table);
			$this->assertStringStartsWith('CREATE TABLE IF NOT EXISTS analytics_' . $table . ' (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, ', $statements[0]);
			$this->assertStringEndsWith(') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin', $statements[0]);
			$this->assertStringNotContainsString('IF NOT EXISTS idx_', $statements[0]);
			foreach (TAnalyticsSchema::getColumns($table, 'mysql') as $column => $definition) {
				$this->assertStringContainsString(', ' . $column . ' ' . $definition, $statements[0]);
			}
			foreach ($indexes as $index => [$columns, $unique]) {
				$this->assertStringContainsString(', ' . ($unique ? 'UNIQUE ' : '') . 'INDEX idx_analytics_' . $table . '_' . $index . ' (' . $columns . ')', $statements[0]);
			}
		}
	}

	public function testThePrefixNamesTheTableAndItsIndexes(): void
	{
		$statements = TAnalyticsSchema::getCreateStatements('heat', 'sqlite', 'web_');
		$this->assertStringStartsWith('CREATE TABLE IF NOT EXISTS web_heat (', $statements[0]);
		$this->assertSame('CREATE UNIQUE INDEX IF NOT EXISTS idx_web_heat_bin ON web_heat (bin)', $statements[1]);
		$statements = TAnalyticsSchema::getCreateStatements('heat', 'mysql', 'web_');
		$this->assertStringStartsWith('CREATE TABLE IF NOT EXISTS web_heat (', $statements[0]);
		$this->assertStringContainsString('UNIQUE INDEX idx_web_heat_bin (bin)', $statements[0]);
		$this->assertStringNotContainsString('analytics_', \implode(' ', $statements));
	}

	/**
	 * @return array<string, array{string}>
	 */
	public static function provideUnsupportedDrivers(): array
	{
		return ['Oracle' => ['oci'], 'SQL Server' => ['sqlsrv'], 'empty' => [''], 'capitals' => ['SQLite'], 'MariaDB by its own name' => ['mariadb']];
	}

	#[DataProvider('provideUnsupportedDrivers')]
	public function testADriverWithNoSchemaIsRefused(string $driver): void
	{
		try {
			TAnalyticsSchema::getCreateStatements('session', $driver);
			$this->fail('getCreateStatements() takes the driver ' . $driver);
		} catch (TConfigurationException $e) {
			$this->assertSame('analytics_db_driver_unsupported', $e->getErrorCode());
			$this->assertStringContainsString("'" . $driver . "'", $e->getMessage());
			$this->assertStringContainsString('sqlite, mysql, pgsql', $e->getMessage());
		}
		$this->expectException(TConfigurationException::class);
		TAnalyticsSchema::getScript($driver);
	}

	/**
	 * @return array<string, array{string}>
	 */
	public static function provideValidPrefixes(): array
	{
		return [
			'the default' => ['analytics_'],
			'one letter' => ['a'],
			'an underscore' => ['_'],
			'capitals and digits' => ['Web2_'],
			'32 characters' => ['a' . \str_repeat('b', 31)],
		];
	}

	#[DataProvider('provideValidPrefixes')]
	public function testAPlainIdentifierOfAtMost32CharactersIsAPrefix(string $prefix): void
	{
		TAnalyticsSchema::assertPrefix($prefix);
		$this->assertStringStartsWith('CREATE TABLE IF NOT EXISTS ' . $prefix . 'hit (', TAnalyticsSchema::getCreateStatements('hit', 'sqlite', $prefix)[0]);
	}

	/**
	 * @return array<string, array{string}>
	 */
	public static function provideInvalidPrefixes(): array
	{
		return [
			'empty' => [''],
			'a digit first' => ['1abc_'],
			'a space' => ['web site_'],
			'a dash' => ['web-'],
			'a dot' => ['schema.web_'],
			'a quote' => ["web'"],
			'a statement' => ['x; DROP TABLE users; --'],
			'33 characters' => ['a' . \str_repeat('b', 32)],
			'a letter that is no ASCII' => ['wéb_'],
			'a line break at the end' => ["web_\n"],
		];
	}

	#[DataProvider('provideInvalidPrefixes')]
	public function testAnyOtherPrefixIsRefused(string $prefix): void
	{
		foreach ([
			fn () => TAnalyticsSchema::assertPrefix($prefix),
			fn () => TAnalyticsSchema::getCreateStatements('hit', 'sqlite', $prefix),
			fn () => TAnalyticsSchema::getScript('mysql', $prefix),
			fn () => TAnalyticsSchema::ensureTables(new TDbConnection('sqlite::memory:'), $prefix),
		] as $index => $call) {
			try {
				$call();
				$this->fail('call ' . $index . ' takes the prefix');
			} catch (TConfigurationException $e) {
				$this->assertSame('analytics_db_prefix_invalid', $e->getErrorCode());
			}
		}
	}

	public function testTheMessageOfARefusedPrefixNamesIt(): void
	{
		$this->expectException(TConfigurationException::class);
		$this->expectExceptionMessage("The table prefix 'web-' is not valid");
		TAnalyticsSchema::assertPrefix('web-');
	}

	public function testEnsureTablesCreatesTheTablesAndTheirIndexes(): void
	{
		$connection = new TDbConnection('sqlite::memory:');
		$this->assertFalse($connection->getActive());
		TAnalyticsSchema::ensureTables($connection);
		$this->assertTrue($connection->getActive());
		$this->assertSame(
			['analytics_event', 'analytics_heat', 'analytics_hit', 'analytics_session'],
			$this->names($connection, 'table')
		);
		$this->assertSame([
			'idx_analytics_event_at', 'idx_analytics_event_day', 'idx_analytics_event_session',
			'idx_analytics_heat_bin', 'idx_analytics_heat_path',
			'idx_analytics_hit_at', 'idx_analytics_hit_day', 'idx_analytics_hit_key', 'idx_analytics_hit_session',
			'idx_analytics_session_day', 'idx_analytics_session_last', 'idx_analytics_session_user', 'idx_analytics_session_visitor',
		], $this->names($connection, 'index'));
	}

	public function testTheCreatedTablesHaveTheColumnsOfTheSchemaAndAnId(): void
	{
		$connection = new TDbConnection('sqlite::memory:');
		TAnalyticsSchema::ensureTables($connection, 'web_');
		foreach (TAnalyticsSchema::getTables() as $table) {
			$columns = \array_column($connection->createCommand('PRAGMA table_info(web_' . $table . ')')->queryAll(), 'name');
			$this->assertSame(\array_merge(['id'], \array_keys(TAnalyticsSchema::getColumns($table, 'sqlite'))), $columns, $table);
		}
	}

	public function testEveryStatementIsSafeToRunWhenTheTableExists(): void
	{
		$connection = new TDbConnection('sqlite::memory:');
		$connection->setActive(true);
		for ($run = 0; $run < 2; $run++) {
			foreach (TAnalyticsSchema::getTables() as $table) {
				foreach (TAnalyticsSchema::getCreateStatements($table, 'sqlite') as $sql) {
					$connection->createCommand($sql)->execute();
				}
			}
		}
		$this->assertCount(4, $this->names($connection, 'table'));
	}

	public function testEnsureTablesKeepsTheRowsOfTablesThatExist(): void
	{
		$connection = new TDbConnection('sqlite::memory:');
		TAnalyticsSchema::ensureTables($connection);
		$connection->createCommand("INSERT INTO analytics_heat (bin, path, day, kind, device, selector, gx, gy, n) VALUES ('b', '/', 1, 1, 0, '', 2, 3, 4)")->execute();
		TAnalyticsSchema::reset();
		TAnalyticsSchema::ensureTables($connection);
		$this->assertSame(1, (int) $connection->createCommand('SELECT COUNT(*) FROM analytics_heat')->queryScalar());
	}

	public function testEnsureTablesRunsItsStatementsOnceForAConnectionAndAPrefix(): void
	{
		$connection = new DriverConnection('sqlite::memory:');
		TAnalyticsSchema::ensureTables($connection);
		$statements = \count($connection->statements);
		// Four tables and thirteen indexes.
		$this->assertSame(17, $statements);
		TAnalyticsSchema::ensureTables($connection);
		TAnalyticsSchema::ensureTables($connection, 'analytics_');
		$this->assertCount($statements, $connection->statements);
		// Another prefix is other tables.
		TAnalyticsSchema::ensureTables($connection, 'web_');
		$this->assertCount(2 * $statements, $connection->statements);
		TAnalyticsSchema::ensureTables($connection, 'web_');
		TAnalyticsSchema::ensureTables($connection);
		$this->assertCount(2 * $statements, $connection->statements);
		// Another connection is another database.
		$other = new DriverConnection('sqlite::memory:');
		TAnalyticsSchema::ensureTables($other);
		$this->assertCount($statements, $other->statements);
		$this->assertCount(4, $this->names($other, 'table'));
	}

	public function testResetMakesTheNextEnsureTablesCreateAgain(): void
	{
		$connection = new DriverConnection('sqlite::memory:');
		TAnalyticsSchema::ensureTables($connection);
		$connection->createCommand('DROP TABLE analytics_heat')->execute();
		TAnalyticsSchema::ensureTables($connection);
		$this->assertNotContains('analytics_heat', $this->names($connection, 'table'));
		TAnalyticsSchema::reset();
		TAnalyticsSchema::ensureTables($connection);
		$this->assertContains('analytics_heat', $this->names($connection, 'table'));
	}

	public function testAConnectionMadeAfterAnotherIsFreedGetsItsTables(): void
	{
		// PHP gives the id of a freed object to the next object, so a record kept by object id
		// would take each new connection for the one before it.
		for ($round = 0; $round < 4; $round++) {
			$connection = new TDbConnection('sqlite::memory:');
			TAnalyticsSchema::ensureTables($connection);
			$this->assertCount(4, $this->names($connection, 'table'), 'round ' . $round);
			$connection->setActive(false);
			unset($connection);
			\gc_collect_cycles();
		}
	}

	public function testEnsureTablesRefusesADriverWithNoSchema(): void
	{
		$connection = new DriverConnection('sqlite::memory:');
		$connection->driver = 'oci';
		try {
			TAnalyticsSchema::ensureTables($connection);
			$this->fail('ensureTables() takes a driver with no schema.');
		} catch (TConfigurationException $e) {
			$this->assertSame('analytics_db_driver_unsupported', $e->getErrorCode());
		}
		$this->assertSame([], $connection->statements);
		// Nothing was created, so the connection is not taken for one that has its tables.
		$connection->driver = null;
		TAnalyticsSchema::ensureTables($connection);
		$this->assertCount(4, $this->names($connection, 'table'));
	}

	public function testEnsureTablesRunsTheStatementsOfTheDriverOfTheConnection(): void
	{
		$connection = new DriverConnection('sqlite::memory:');
		$connection->driver = 'pgsql';
		TAnalyticsSchema::ensureTables($connection);
		$expected = [];
		foreach (TAnalyticsSchema::getTables() as $table) {
			$expected = \array_merge($expected, TAnalyticsSchema::getCreateStatements($table, 'pgsql'));
		}
		$this->assertSame($expected, $connection->statements);
		$this->assertStringContainsString('BIGSERIAL', $connection->statements[0]);
	}

	/**
	 * @return array<string, array{string}>
	 */
	public static function provideDrivers(): array
	{
		return ['sqlite' => ['sqlite'], 'mysql' => ['mysql'], 'pgsql' => ['pgsql']];
	}

	#[DataProvider('provideDrivers')]
	public function testTheScriptIsEveryStatementOfTheDriverOnALineOfItsOwn(string $driver): void
	{
		$script = TAnalyticsSchema::getScript($driver);
		$this->assertStringEndsWith(";\n", $script);
		$lines = \explode("\n", \rtrim($script, "\n"));
		$this->assertSame('-- prado-analytics schema for ' . $driver . '; generated from TAnalyticsSchema.', \array_shift($lines));
		$expected = [];
		foreach (TAnalyticsSchema::getTables() as $table) {
			foreach (TAnalyticsSchema::getCreateStatements($table, $driver) as $sql) {
				$expected[] = $sql . ';';
			}
		}
		$this->assertSame($expected, $lines);
		$this->assertCount($driver === 'mysql' ? 4 : 17, $lines);
	}

	public function testTheScriptTakesAPrefix(): void
	{
		$script = TAnalyticsSchema::getScript('pgsql', 'web_');
		$this->assertStringContainsString('CREATE TABLE IF NOT EXISTS web_session (id BIGSERIAL PRIMARY KEY, ', $script);
		$this->assertStringContainsString('CREATE TABLE IF NOT EXISTS web_heat (', $script);
		$this->assertStringNotContainsString('analytics_', $script);
	}

	public function testTheSqliteScriptRunsAsAWhole(): void
	{
		$pdo = new \PDO('sqlite::memory:');
		$pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
		$pdo->exec(TAnalyticsSchema::getScript('sqlite'));
		$tables = $pdo->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name LIKE 'analytics!_%' ESCAPE '!' ORDER BY name")->fetchAll(\PDO::FETCH_COLUMN);
		$this->assertSame(['analytics_event', 'analytics_heat', 'analytics_hit', 'analytics_session'], $tables);
	}

	/**
	 * @param TDbConnection $connection
	 * @param string $type
	 * @return string[] the names of the objects of a kind the connection has, without sqlite's own
	 */
	private function names(TDbConnection $connection, string $type): array
	{
		$rows = $connection->createCommand(
			"SELECT name FROM sqlite_master WHERE type = '" . $type . "' AND name NOT LIKE 'sqlite!_%' ESCAPE '!' ORDER BY name"
		)->queryAll();
		return \array_column($rows, 'name');
	}
}
