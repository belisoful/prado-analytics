<?php

/**
 * TAnalyticsStore class file
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/belisoful/prado-analytics
 * @license https://github.com/belisoful/prado-analytics/blob/main/LICENSE
 */

namespace belisoful\Analytics\Data;

use Prado\Data\TDbConnection;
use Prado\Exceptions\TInvalidDataValueException;

/**
 * TAnalyticsStore class.
 *
 * TAnalyticsStore writes the analytics tables: sessions, hits, events and heat-map cells. Every
 * statement of the package that changes a row is here. Reading for reports is
 * {@see \belisoful\Analytics\Report\TAnalyticsReport}.
 *
 * ```php
 * $store = new TAnalyticsStore($connection, 'analytics_');
 * $sessionId = $store->insert(TAnalyticsSchema::SESSION, $sessionRow);
 * $store->update(TAnalyticsSchema::SESSION, $sessionId, ['last_at' => $now], ['pageviews' => 1]);
 * ```
 *
 * | Method | Statement |
 * |---|---|
 * | {@see insert()} | one `INSERT`; returns the new id |
 * | {@see update()} | one `UPDATE` by id: columns to set, columns to add to |
 * | {@see addHeat()} | adds to the count of a heat-map cell, creating the cell when it is new |
 * | {@see purge()} | deletes the rows older than a time |
 * | {@see eraseUser()}, {@see eraseVisitor()} | delete everything recorded of one person |
 *
 * A column name comes from {@see TAnalyticsSchema::getColumns()}; any other name is refused, so
 * no caller can put text of its own into a statement. Values are bound.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @since 0.1.0
 */
class TAnalyticsStore
{
	/** @var array<string, array<string, string>> table => its columns, read once */
	private array $_columns = [];

	/**
	 * @param TDbConnection $connection the connection the tables are on
	 * @param string $prefix the table prefix
	 * @param bool $autoCreate whether the tables are created on first use
	 * @throws \Prado\Exceptions\TConfigurationException when the prefix is not a plain identifier
	 */
	public function __construct(
		private TDbConnection $connection,
		private string $prefix = 'analytics_',
		private bool $autoCreate = true
	) {
		TAnalyticsSchema::assertPrefix($prefix);
	}

	/**
	 * Returns the active connection with the tables ready.
	 * @return TDbConnection the connection
	 */
	public function getConnection(): TDbConnection
	{
		if ($this->autoCreate) {
			TAnalyticsSchema::ensureTables($this->connection, $this->prefix);
		} else {
			$this->connection->setActive(true);
		}
		return $this->connection;
	}

	/**
	 * @return string the table prefix
	 */
	public function getPrefix(): string
	{
		return $this->prefix;
	}

	/**
	 * @param string $table a table of {@see TAnalyticsSchema::getTables()}
	 * @return string the name of the table with its prefix
	 */
	public function table(string $table): string
	{
		return $this->prefix . $table;
	}

	/**
	 * Runs a function inside one transaction.
	 * @template T
	 * @param callable(): T $work the statements
	 * @throws \Throwable what the function throws, after the transaction is rolled back
	 * @return T what the function returns
	 */
	public function transaction(callable $work): mixed
	{
		$transaction = $this->getConnection()->beginTransaction();
		try {
			$result = $work();
			$transaction->commit();
			return $result;
		} catch (\Throwable $e) {
			$transaction->rollback();
			throw $e;
		}
	}

	/**
	 * Inserts a row.
	 * @param string $table the table, without a prefix
	 * @param array<string, null|float|int|string> $row column => value
	 * @throws TInvalidDataValueException when a column is not one of the table's
	 * @return int the id of the new row
	 */
	public function insert(string $table, array $row): int
	{
		$this->assertColumns($table, \array_keys($row));
		$connection = $this->getConnection();
		$columns = \array_keys($row);
		$command = $connection->createCommand(
			'INSERT INTO ' . $this->table($table) . ' (' . \implode(', ', $columns) . ') VALUES (:' . \implode(', :', $columns) . ')'
		);
		foreach ($row as $column => $value) {
			$command->bindValue(':' . $column, $value);
		}
		$command->execute();
		$sequence = $connection->getDriverName() === 'pgsql' ? $this->table($table) . '_id_seq' : '';
		return (int) $connection->getLastInsertID($sequence);
	}

	/**
	 * Updates a row by its id.
	 * @param string $table the table, without a prefix
	 * @param int $id the id of the row
	 * @param array<string, null|float|int|string> $set column => its new value
	 * @param array<string, int> $add column => the number added to it
	 * @param array<string, int> $max column => a number the column is raised to when it is lower
	 * @throws TInvalidDataValueException when a column is not one of the table's
	 * @return int the number of rows changed
	 */
	public function update(string $table, int $id, array $set, array $add = [], array $max = []): int
	{
		$this->assertColumns($table, \array_merge(\array_keys($set), \array_keys($add), \array_keys($max)));
		$assignments = [];
		$values = [];
		foreach ($set as $column => $value) {
			$assignments[] = $column . ' = :s_' . $column;
			$values[':s_' . $column] = $value;
		}
		foreach ($add as $column => $value) {
			$assignments[] = $column . ' = ' . $column . ' + :a_' . $column;
			$values[':a_' . $column] = $value;
		}
		foreach ($max as $column => $value) {
			// Each placeholder is named once: PDO refuses a repeated name without emulation.
			$assignments[] = $column . ' = CASE WHEN ' . $column . ' IS NULL OR ' . $column . ' < :m_' . $column . ' THEN :n_' . $column . ' ELSE ' . $column . ' END';
			$values[':m_' . $column] = $value;
			$values[':n_' . $column] = $value;
		}
		if ($assignments === []) {
			return 0;
		}
		$command = $this->getConnection()->createCommand(
			'UPDATE ' . $this->table($table) . ' SET ' . \implode(', ', $assignments) . ' WHERE id = :id'
		);
		foreach ($values as $name => $value) {
			$command->bindValue($name, $value);
		}
		$command->bindValue(':id', $id);
		return (int) $command->execute();
	}

	/**
	 * Finds the session a visitor is in.
	 * @param string $visitor the visitor id
	 * @param int $since the earliest last activity of a session that is still open
	 * @return ?array<string, mixed> the most recent session row that is still open, or null
	 */
	public function findOpenSession(string $visitor, int $since): ?array
	{
		$command = $this->getConnection()->createCommand(
			'SELECT * FROM ' . $this->table(TAnalyticsSchema::SESSION)
			. ' WHERE visitor = :visitor AND last_at >= :since ORDER BY last_at DESC, id DESC LIMIT 1'
		);
		$command->bindValue(':visitor', $visitor);
		$command->bindValue(':since', $since);
		$row = $command->queryRow();
		return \is_array($row) ? $row : null;
	}

	/**
	 * @param string $visitor the visitor id
	 * @return bool whether the visitor has a session
	 */
	public function isKnownVisitor(string $visitor): bool
	{
		$command = $this->getConnection()->createCommand(
			'SELECT id FROM ' . $this->table(TAnalyticsSchema::SESSION) . ' WHERE visitor = :visitor LIMIT 1'
		);
		$command->bindValue(':visitor', $visitor);
		return $command->queryScalar() !== false;
	}

	/**
	 * @param string $key the key of a hit
	 * @return ?array<string, mixed> the hit row, or null
	 */
	public function findHit(string $key): ?array
	{
		$command = $this->getConnection()->createCommand(
			'SELECT * FROM ' . $this->table(TAnalyticsSchema::HIT) . ' WHERE hit_key = :key'
		);
		$command->bindValue(':key', $key);
		$row = $command->queryRow();
		return \is_array($row) ? $row : null;
	}

	/**
	 * @param int $id the id of a session
	 * @return ?array<string, mixed> the session row, or null
	 */
	public function findSession(int $id): ?array
	{
		$command = $this->getConnection()->createCommand(
			'SELECT * FROM ' . $this->table(TAnalyticsSchema::SESSION) . ' WHERE id = :id'
		);
		$command->bindValue(':id', $id);
		$row = $command->queryRow();
		return \is_array($row) ? $row : null;
	}

	/**
	 * Adds to the count of a heat-map cell, creating the cell when it is new.
	 * @param string $path the page the cell is on
	 * @param int $day the day, in days since 1970-01-01 in the time zone of the site
	 * @param int $kind the kind of cell, a {@see \belisoful\Analytics\TAnalyticsHeatKind} value
	 * @param int $device the width class of the viewport: 0 wide, 1 medium, 2 narrow
	 * @param string $selector the CSS selector of the element the cell is relative to; empty for a cell of the page
	 * @param int $gx the column of the cell
	 * @param int $gy the row of the cell
	 * @param int $n the number added
	 */
	public function addHeat(string $path, int $day, int $kind, int $device, string $selector, int $gx, int $gy, int $n = 1): void
	{
		$bin = \md5($path . "\n" . $day . "\n" . $kind . "\n" . $device . "\n" . $selector . "\n" . $gx . "\n" . $gy);
		$table = $this->table(TAnalyticsSchema::HEAT);
		$connection = $this->getConnection();
		$update = $connection->createCommand('UPDATE ' . $table . ' SET n = n + :n WHERE bin = :bin');
		$update->bindValue(':n', $n);
		$update->bindValue(':bin', $bin);
		if ((int) $update->execute() > 0) {
			return;
		}
		$this->insert(TAnalyticsSchema::HEAT, [
			'bin' => $bin,
			'path' => $path,
			'day' => $day,
			'kind' => $kind,
			'device' => $device,
			'selector' => $selector,
			'gx' => $gx,
			'gy' => $gy,
			'n' => $n,
		]);
	}

	/**
	 * Deletes the rows older than a time.
	 * @param int $before a Unix time; a session that was last active before it, and every hit and event before it, is deleted
	 * @param int $beforeDay the day of that time; a heat-map cell of an earlier day is deleted
	 * @return int the number of rows deleted
	 */
	public function purge(int $before, int $beforeDay): int
	{
		$connection = $this->getConnection();
		$deleted = 0;
		foreach ([TAnalyticsSchema::EVENT => 'at', TAnalyticsSchema::HIT => 'at', TAnalyticsSchema::SESSION => 'last_at'] as $table => $column) {
			$command = $connection->createCommand('DELETE FROM ' . $this->table($table) . ' WHERE ' . $column . ' < :before');
			$command->bindValue(':before', $before);
			$deleted += (int) $command->execute();
		}
		$command = $connection->createCommand('DELETE FROM ' . $this->table(TAnalyticsSchema::HEAT) . ' WHERE day < :day');
		$command->bindValue(':day', $beforeDay);
		return $deleted + (int) $command->execute();
	}

	/**
	 * Deletes every session of a user, with its hits and events.
	 * @param string $userId the user as sessions record it
	 * @return int the number of rows deleted
	 */
	public function eraseUser(string $userId): int
	{
		return $this->eraseSessions('user_id', $userId);
	}

	/**
	 * Deletes every session of a visitor, with its hits and events.
	 * @param string $visitor the visitor id
	 * @return int the number of rows deleted
	 */
	public function eraseVisitor(string $visitor): int
	{
		return $this->eraseSessions('visitor', $visitor);
	}

	/**
	 * @param string $column `user_id` or `visitor`
	 * @param string $value the value sessions are deleted by
	 * @return int the number of rows deleted
	 */
	protected function eraseSessions(string $column, string $value): int
	{
		return $this->transaction(function () use ($column, $value): int {
			$connection = $this->getConnection();
			$sessions = $this->table(TAnalyticsSchema::SESSION);
			$deleted = 0;
			foreach ([TAnalyticsSchema::EVENT, TAnalyticsSchema::HIT] as $table) {
				$command = $connection->createCommand(
					'DELETE FROM ' . $this->table($table) . ' WHERE session_id IN (SELECT id FROM ' . $sessions . ' WHERE ' . $column . ' = :value)'
				);
				$command->bindValue(':value', $value);
				$deleted += (int) $command->execute();
			}
			$command = $connection->createCommand('DELETE FROM ' . $sessions . ' WHERE ' . $column . ' = :value');
			$command->bindValue(':value', $value);
			return $deleted + (int) $command->execute();
		});
	}

	/**
	 * @param string $table the table, without a prefix
	 * @return int the number of rows in the table
	 */
	public function count(string $table): int
	{
		$this->columnsOf($table);
		return (int) $this->getConnection()->createCommand('SELECT COUNT(*) FROM ' . $this->table($table))->queryScalar();
	}

	/**
	 * @param string $table the table, without a prefix
	 * @param string[] $columns column names
	 * @throws TInvalidDataValueException when a name is not a column of the table
	 */
	protected function assertColumns(string $table, array $columns): void
	{
		$known = $this->columnsOf($table);
		foreach ($columns as $column) {
			if (!isset($known[$column])) {
				throw new TInvalidDataValueException('analytics_db_column_unknown', $column, $table);
			}
		}
	}

	/**
	 * @param string $table the table, without a prefix
	 * @throws \Prado\Exceptions\TConfigurationException when the table is unknown
	 * @return array<string, string> the columns of the table
	 */
	protected function columnsOf(string $table): array
	{
		return $this->_columns[$table] ??= TAnalyticsSchema::getColumns($table, 'sqlite');
	}
}
