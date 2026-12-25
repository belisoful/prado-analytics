<?php

/**
 * TAnalyticsSchema class file
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/belisoful/prado-analytics
 * @license https://github.com/belisoful/prado-analytics/blob/main/LICENSE
 */

namespace belisoful\Analytics\Data;

use Prado\Data\TDbConnection;
use Prado\Exceptions\TConfigurationException;

/**
 * TAnalyticsSchema class.
 *
 * TAnalyticsSchema holds the DDL of the package's tables for sqlite, MySQL (and MariaDB) and
 * PostgreSQL, and creates the tables on first use. A table name is a prefix and one of the
 * names below; the default prefix is `analytics_`.
 *
 * | Table | A row is | Written by |
 * |---|---|---|
 * | `session` | one visit: its visitor, source, technology and totals | {@see TAnalyticsStore::insertSession()} |
 * | `hit` | one page view, postback, callback or virtual page view | {@see TAnalyticsStore::insertHit()} |
 * | `event` | one event of a session | {@see TAnalyticsStore::insertEvent()} |
 * | `heat` | the count of one heat-map cell of one page on one day | {@see TAnalyticsStore::addHeat()} |
 *
 * Times are integer Unix seconds. `day` is the number of days since 1970-01-01 in the time zone
 * of the site and `hour` the hour of that day, both written with the row, so a report groups by
 * a column on every driver. Durations are milliseconds. `cls` is the layout shift times 1000.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @since 0.1.0
 */
class TAnalyticsSchema
{
	public const SESSION = 'session';

	public const HIT = 'hit';

	public const EVENT = 'event';

	public const HEAT = 'heat';

	/** The drivers a schema exists for. */
	public const DRIVERS = ['sqlite', 'mysql', 'pgsql'];

	/** @var array<string, string> driver => the definition of an auto-increment primary key */
	public const PRIMARY_KEYS = [
		'sqlite' => 'INTEGER PRIMARY KEY AUTOINCREMENT',
		'mysql' => 'BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY',
		'pgsql' => 'BIGSERIAL PRIMARY KEY',
	];

	/** The pattern of a table prefix; `D` keeps `$` from matching ahead of a line break at the end. */
	public const PREFIX_PATTERN = '/^[A-Za-z_][A-Za-z0-9_]{0,31}$/D';

	/** @var ?\WeakMap<TDbConnection, array<string, true>> connection => the prefixes whose tables this process created on it */
	private static ?\WeakMap $_created = null;

	/**
	 * @return string[] the names of the tables, without a prefix
	 */
	public static function getTables(): array
	{
		return [self::SESSION, self::HIT, self::EVENT, self::HEAT];
	}

	/**
	 * Returns the columns of a table, other than its `id`.
	 * @param string $table the table, without a prefix
	 * @param string $driver `sqlite`, `mysql` or `pgsql`
	 * @throws TConfigurationException when the table is unknown
	 * @return array<string, string> column => definition
	 */
	public static function getColumns(string $table, string $driver): array
	{
		$int = $driver === 'sqlite' ? 'INTEGER' : 'BIGINT';
		$real = $driver === 'pgsql' ? 'DOUBLE PRECISION' : ($driver === 'mysql' ? 'DOUBLE' : 'REAL');
		return match ($table) {
			self::SESSION => [
				'visitor' => 'CHAR(32) NOT NULL',
				'user_id' => 'VARCHAR(64) NULL',
				'started_at' => $int . ' NOT NULL',
				'last_at' => $int . ' NOT NULL',
				'day' => 'INTEGER NOT NULL',
				'hour' => 'SMALLINT NOT NULL',
				'is_new' => 'SMALLINT NOT NULL DEFAULT 0',
				'pageviews' => 'INTEGER NOT NULL DEFAULT 0',
				'hits' => 'INTEGER NOT NULL DEFAULT 0',
				'events' => 'INTEGER NOT NULL DEFAULT 0',
				'engaged_ms' => $int . ' NOT NULL DEFAULT 0',
				'entry_path' => 'VARCHAR(255) NOT NULL',
				'exit_path' => 'VARCHAR(255) NOT NULL',
				'host' => 'VARCHAR(128) NOT NULL',
				'referrer_host' => 'VARCHAR(128) NOT NULL',
				'referrer_path' => 'VARCHAR(255) NOT NULL',
				'source' => 'VARCHAR(128) NOT NULL',
				'medium' => 'VARCHAR(128) NOT NULL',
				'campaign' => 'VARCHAR(128) NOT NULL',
				'term' => 'VARCHAR(128) NOT NULL',
				'content' => 'VARCHAR(128) NOT NULL',
				'channel' => 'VARCHAR(32) NOT NULL',
				'device' => 'VARCHAR(16) NOT NULL',
				'browser' => 'VARCHAR(32) NOT NULL',
				'browser_version' => 'VARCHAR(16) NOT NULL',
				'os' => 'VARCHAR(32) NOT NULL',
				'os_version' => 'VARCHAR(16) NOT NULL',
				'language' => 'VARCHAR(16) NOT NULL',
				'country' => 'VARCHAR(8) NOT NULL',
				'ip' => 'VARCHAR(45) NULL',
				'screen' => 'VARCHAR(16) NOT NULL',
				'viewport' => 'VARCHAR(16) NOT NULL',
				'timezone' => 'VARCHAR(64) NOT NULL',
			],
			self::HIT => [
				'hit_key' => 'CHAR(32) NOT NULL',
				'session_id' => $int . ' NOT NULL',
				'visitor' => 'CHAR(32) NOT NULL',
				'at' => $int . ' NOT NULL',
				'day' => 'INTEGER NOT NULL',
				'hour' => 'SMALLINT NOT NULL',
				'kind' => 'SMALLINT NOT NULL DEFAULT 0',
				'path' => 'VARCHAR(255) NOT NULL',
				'page' => 'VARCHAR(128) NOT NULL',
				'title' => 'VARCHAR(255) NOT NULL',
				'prev_path' => 'VARCHAR(255) NOT NULL',
				'method' => 'VARCHAR(8) NOT NULL',
				'status' => 'SMALLINT NOT NULL DEFAULT 200',
				'duration_ms' => 'INTEGER NOT NULL DEFAULT 0',
				'target' => 'VARCHAR(128) NOT NULL',
				'parameter' => 'VARCHAR(128) NOT NULL',
				'engaged_ms' => 'INTEGER NOT NULL DEFAULT 0',
				'scroll' => 'SMALLINT NOT NULL DEFAULT 0',
				'scroll_px' => 'INTEGER NOT NULL DEFAULT 0',
				'scroll_device' => 'SMALLINT NULL',
				'ttfb' => 'INTEGER NULL',
				'fcp' => 'INTEGER NULL',
				'lcp' => 'INTEGER NULL',
				'inp' => 'INTEGER NULL',
				'cls' => 'INTEGER NULL',
				'load_ms' => 'INTEGER NULL',
				'client_events' => 'INTEGER NOT NULL DEFAULT 0',
				'heat_points' => 'INTEGER NOT NULL DEFAULT 0',
			],
			self::EVENT => [
				'session_id' => $int . ' NOT NULL',
				'hit_id' => $int . ' NULL',
				'visitor' => 'CHAR(32) NOT NULL',
				'at' => $int . ' NOT NULL',
				'day' => 'INTEGER NOT NULL',
				'hour' => 'SMALLINT NOT NULL',
				'name' => 'VARCHAR(64) NOT NULL',
				'category' => 'VARCHAR(64) NOT NULL',
				'label' => 'VARCHAR(255) NOT NULL',
				'value' => $real . ' NULL',
				'path' => 'VARCHAR(255) NOT NULL',
				'params' => 'TEXT NULL',
			],
			self::HEAT => [
				'bin' => 'CHAR(32) NOT NULL',
				'path' => 'VARCHAR(255) NOT NULL',
				'day' => 'INTEGER NOT NULL',
				'kind' => 'SMALLINT NOT NULL',
				'device' => 'SMALLINT NOT NULL',
				'selector' => 'VARCHAR(255) NOT NULL',
				'gx' => 'INTEGER NOT NULL',
				'gy' => 'INTEGER NOT NULL',
				'n' => 'INTEGER NOT NULL DEFAULT 0',
			],
			default => throw new TConfigurationException('analytics_db_table_unknown', $table),
		};
	}

	/**
	 * Returns the indexes of a table.
	 * @param string $table the table, without a prefix
	 * @throws TConfigurationException when the table is unknown
	 * @return array<string, array{string, bool}> index name => [the columns, whether the index is unique]
	 */
	public static function getIndexes(string $table): array
	{
		return match ($table) {
			self::SESSION => [
				'visitor' => ['visitor, last_at', false],
				'day' => ['day', false],
				'last' => ['last_at', false],
				'user' => ['user_id', false],
			],
			self::HIT => [
				'key' => ['hit_key', true],
				'session' => ['session_id', false],
				'day' => ['day, path', false],
				'at' => ['at', false],
			],
			self::EVENT => [
				'session' => ['session_id', false],
				'day' => ['day, name', false],
				'at' => ['at', false],
			],
			self::HEAT => [
				'bin' => ['bin', true],
				'path' => ['path, day', false],
			],
			default => throw new TConfigurationException('analytics_db_table_unknown', $table),
		};
	}

	/**
	 * Returns the statements that create a table and its indexes.
	 * @param string $table the table, without a prefix
	 * @param string $driver `sqlite`, `mysql` or `pgsql`
	 * @param string $prefix the table prefix
	 * @throws TConfigurationException when the driver, the table or the prefix is not valid
	 * @return string[] the statements, each safe to run when the table already exists
	 */
	public static function getCreateStatements(string $table, string $driver, string $prefix = 'analytics_'): array
	{
		$pk = self::PRIMARY_KEYS[$driver] ?? null;
		if ($pk === null) {
			throw new TConfigurationException('analytics_db_driver_unsupported', $driver, \implode(', ', self::DRIVERS));
		}
		self::assertPrefix($prefix);
		$name = $prefix . $table;
		$parts = ['id ' . $pk];
		foreach (self::getColumns($table, $driver) as $column => $definition) {
			$parts[] = $column . ' ' . $definition;
		}
		$indexes = self::getIndexes($table);
		if ($driver === 'mysql') {
			// MySQL has no CREATE INDEX IF NOT EXISTS, so its indexes are part of the table. Its
			// default collation takes /Pricing and /pricing for one page; the binary one compares
			// and orders text as sqlite and PostgreSQL do.
			foreach ($indexes as $index => [$columns, $unique]) {
				$parts[] = ($unique ? 'UNIQUE ' : '') . 'INDEX idx_' . $name . '_' . $index . ' (' . $columns . ')';
			}
			return ['CREATE TABLE IF NOT EXISTS ' . $name . ' (' . \implode(', ', $parts) . ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_bin'];
		}
		$statements = ['CREATE TABLE IF NOT EXISTS ' . $name . ' (' . \implode(', ', $parts) . ')'];
		foreach ($indexes as $index => [$columns, $unique]) {
			$statements[] = 'CREATE ' . ($unique ? 'UNIQUE ' : '') . 'INDEX IF NOT EXISTS idx_' . $name . '_' . $index . ' ON ' . $name . ' (' . $columns . ')';
		}
		return $statements;
	}

	/**
	 * Creates the tables on a connection unless this process already did.
	 * @param TDbConnection $connection the connection; it is made active
	 * @param string $prefix the table prefix
	 * @throws TConfigurationException when the connection's driver or the prefix is not valid
	 */
	public static function ensureTables(TDbConnection $connection, string $prefix = 'analytics_'): void
	{
		// The connection itself is the key: the id of an object is given to another once it is freed.
		self::$_created ??= new \WeakMap();
		$created = self::$_created[$connection] ?? [];
		if (isset($created[$prefix])) {
			return;
		}
		$connection->setActive(true);
		$driver = (string) $connection->getDriverName();
		foreach (self::getTables() as $table) {
			foreach (self::getCreateStatements($table, $driver, $prefix) as $sql) {
				$connection->createCommand($sql)->execute();
			}
		}
		$created[$prefix] = true;
		self::$_created[$connection] = $created;
	}

	/**
	 * Forgets which connections have their tables, so the next {@see ensureTables()} creates them again.
	 */
	public static function reset(): void
	{
		self::$_created = null;
	}

	/**
	 * @param string $driver `sqlite`, `mysql` or `pgsql`
	 * @param string $prefix the table prefix
	 * @throws TConfigurationException when the driver or the prefix is not valid
	 * @return string the whole schema for a driver, one statement per line, as `config/schema/<driver>.sql` holds it
	 */
	public static function getScript(string $driver, string $prefix = 'analytics_'): string
	{
		$lines = ['-- prado-analytics schema for ' . $driver . '; generated from TAnalyticsSchema.'];
		foreach (self::getTables() as $table) {
			foreach (self::getCreateStatements($table, $driver, $prefix) as $sql) {
				$lines[] = $sql . ';';
			}
		}
		return \implode("\n", $lines) . "\n";
	}

	/**
	 * @param string $prefix a table prefix
	 * @throws TConfigurationException when the prefix is not a plain identifier of at most 32 characters
	 */
	public static function assertPrefix(string $prefix): void
	{
		if (\preg_match(self::PREFIX_PATTERN, $prefix) !== 1) {
			throw new TConfigurationException('analytics_db_prefix_invalid', $prefix);
		}
	}
}
