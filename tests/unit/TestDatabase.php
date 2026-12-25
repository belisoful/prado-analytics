<?php

namespace belisoful\Analytics\Test\Unit;

use belisoful\Analytics\Data\TAnalyticsSchema;
use Prado\Data\TDbConnection;

/**
 * The database the tests record in: a new sqlite database in memory for each connection, or the
 * server that the environment names.
 *
 * | Variable | Holds |
 * |---|---|
 * | `ANALYTICS_TEST_DSN` | a PDO DSN of a MySQL or PostgreSQL database whose name contains `analytics_test` |
 * | `ANALYTICS_TEST_USER` | the user name |
 * | `ANALYTICS_TEST_PASSWORD` | the password |
 *
 * On a server {@see reset()} drops every table of that database, which is why its name has to
 * say it is for these tests. A test base class calls it in `setUp()`.
 */
class TestDatabase
{
	public const DSN = 'ANALYTICS_TEST_DSN';

	public const USER = 'ANALYTICS_TEST_USER';

	public const PASSWORD = 'ANALYTICS_TEST_PASSWORD';

	/** @var TDbConnection[] the server connections handed out since the last reset */
	private static array $_open = [];

	private static ?\PDO $_admin = null;

	/**
	 * @return ?string the DSN of the server the tests run on, or null when they run on sqlite in memory
	 */
	public static function getDsn(): ?string
	{
		$dsn = \getenv(self::DSN);
		if (!\is_string($dsn) || $dsn === '') {
			return null;
		}
		if (\preg_match('/^(mysql|pgsql):(.*;)?dbname=\w*analytics_test\w*(;|$)/D', $dsn) !== 1) {
			throw new \RuntimeException(self::DSN . ' must name a MySQL or PostgreSQL database whose name contains "analytics_test": every table of it is dropped.');
		}
		return $dsn;
	}

	/**
	 * @return string `sqlite`, `mysql` or `pgsql`
	 */
	public static function getDriver(): string
	{
		$dsn = self::getDsn();
		return $dsn === null ? 'sqlite' : \substr($dsn, 0, (int) \strpos($dsn, ':'));
	}

	/**
	 * @return TDbConnection a connection that is not open yet: to a new database in memory, or to the server
	 */
	public static function open(): TDbConnection
	{
		$dsn = self::getDsn();
		if ($dsn === null) {
			return new TDbConnection('sqlite::memory:');
		}
		return self::$_open[] = new TDbConnection($dsn, (string) \getenv(self::USER), (string) \getenv(self::PASSWORD));
	}

	/**
	 * @param TDbConnection $connection an open connection
	 * @return string[] the names of the tables of its database, in order
	 */
	public static function tables(TDbConnection $connection): array
	{
		$sql = match ($connection->getDriverName()) {
			'sqlite' => "SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite!_%' ESCAPE '!'",
			'mysql' => 'SELECT table_name AS name FROM information_schema.tables WHERE table_schema = DATABASE()',
			default => 'SELECT table_name AS name FROM information_schema.tables WHERE table_schema = current_schema()',
		};
		$names = \array_map(fn (array $row): string => (string) $row['name'], $connection->createCommand($sql)->queryAll());
		\sort($names);
		return $names;
	}

	/**
	 * Gives the numbers of rows the types sqlite returns them in. pdo_pgsql returns a
	 * floating-point column as text, and the framework has pdo_mysql return every column as text.
	 * @param array<int, array<string, mixed>> $rows rows of an analytics table
	 * @return array<int, array<string, mixed>> the rows, each number column an integer or a float
	 */
	public static function typed(array $rows): array
	{
		return \array_map(fn (array $row): array => self::typedRow($row), $rows);
	}

	/**
	 * @param ?array<string, mixed> $row a row of an analytics table, or null
	 * @return ?array<string, mixed> the row, each number column an integer or a float
	 */
	public static function typedRow(?array $row): ?array
	{
		if ($row === null) {
			return null;
		}
		foreach ($row as $column => $value) {
			$type = self::numberColumns()[$column] ?? null;
			if ($type !== null && \is_string($value) && \is_numeric($value)) {
				$row[$column] = $type === 'int' ? (int) $value : (float) $value;
			}
		}
		return $row;
	}

	/**
	 * @return array<string, string> the number columns of the analytics tables => `int` or `float`
	 */
	private static function numberColumns(): array
	{
		static $columns = null;
		if ($columns === null) {
			$columns = ['id' => 'int'];
			foreach (TAnalyticsSchema::getTables() as $table) {
				foreach (TAnalyticsSchema::getColumns($table, 'sqlite') as $column => $definition) {
					if (\str_contains($definition, 'INT')) {
						$columns[$column] = 'int';
					} elseif (\str_starts_with($definition, 'REAL')) {
						$columns[$column] = 'float';
					}
				}
			}
		}
		return $columns;
	}

	/**
	 * Gives the next test an empty database. On a server it closes the connections of the last
	 * test and drops every table.
	 */
	public static function reset(): void
	{
		$dsn = self::getDsn();
		if ($dsn === null) {
			return;
		}
		foreach (self::$_open as $connection) {
			$connection->setActive(false);
		}
		self::$_open = [];
		self::$_admin ??= new \PDO($dsn, (string) \getenv(self::USER), (string) \getenv(self::PASSWORD), [\PDO::ATTR_ERRMODE => \PDO::ERRMODE_EXCEPTION]);
		$schema = self::getDriver() === 'mysql' ? 'DATABASE()' : 'current_schema()';
		$tables = self::$_admin->query('SELECT table_name AS name FROM information_schema.tables WHERE table_schema = ' . $schema)->fetchAll(\PDO::FETCH_COLUMN);
		foreach ($tables as $table) {
			self::$_admin->exec('DROP TABLE IF EXISTS ' . $table);
		}
	}
}
