<?php

/**
 * TAnalyticsShellAction class file
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/belisoful/prado-analytics
 * @license https://github.com/belisoful/prado-analytics/blob/main/LICENSE
 */

namespace belisoful\Analytics;

use belisoful\Analytics\Data\TAnalyticsSchema;
use Prado\Shell\TShellAction;
use Prado\Util\TMultibyteString;

/**
 * TAnalyticsShellAction class.
 *
 * TAnalyticsShellAction runs the package's reports and maintenance from the command line.
 * {@see TAnalyticsModule} registers it in a shell application.
 *
 * | Command | Does |
 * |---|---|
 * | `prado-cli analytics/summary [range]` | prints the totals of a range beside those of the range before |
 * | `prado-cli analytics/top <dimension> [range]` | prints the rows of one dimension, the greatest first |
 * | `prado-cli analytics/realtime` | prints the visitors of the last five minutes and their pages |
 * | `prado-cli analytics/purge [days]` | deletes the rows older than the days, or than `RetentionDays` |
 * | `prado-cli analytics/erase <user>` | deletes every session of a user |
 * | `prado-cli analytics/schema [driver]` | prints the DDL for `sqlite`, `mysql` or `pgsql` |
 *
 * A range is text {@see \belisoful\Analytics\Report\TAnalyticsFilter::fromRange()} reads, such
 * as `7d`, `mtd` or `2026-11-01..2026-11-30`; without one it is the last 28 days.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @since 0.1.0
 */
class TAnalyticsShellAction extends TShellAction
{
	protected $action = 'analytics';
	protected $methods = ['summary', 'top', 'realtime', 'purge', 'erase', 'schema'];
	protected $parameters = [null, 'dimension', null, null, 'user', null];
	protected $optional = ['range', 'range', null, 'days', null, 'driver'];
	protected $description = [
		'Analytics: reports and maintenance of the analytics tables.',
		'Prints the totals of a range beside those of the range before.',
		'Prints the rows of one dimension, the greatest first.',
		'Prints the visitors of the last five minutes and their pages.',
		'Deletes the rows older than the given days, or than RetentionDays.',
		'Deletes every session of a user, with its hits and events.',
		'Prints the DDL of the tables for sqlite, mysql or pgsql.',
	];

	/** @var ?TAnalyticsModule the module */
	private ?TAnalyticsModule $_module = null;

	/**
	 * @return ?TAnalyticsModule the module the action works for
	 */
	public function getModule(): ?TAnalyticsModule
	{
		return $this->_module;
	}

	/**
	 * @param ?TAnalyticsModule $value the module the action works for
	 */
	public function setModule(?TAnalyticsModule $value): void
	{
		$this->_module = $value;
	}

	/**
	 * Prints the totals of a range beside those of the range before.
	 * @param array $args the arguments: the action, then an optional range
	 * @return bool true
	 */
	public function actionSummary($args)
	{
		if (($module = $this->requireModule()) === null) {
			return true;
		}
		$writer = $this->getWriter();
		try {
			$filter = $module->createFilter((string) ($args[1] ?? ''));
			$compare = $module->getReport()->compare($filter);
		} catch (\Prado\Exceptions\TInvalidDataValueException $e) {
			$writer->writeError($e->getMessage());
			return true;
		}
		$writer->writeLine(Report\TAnalyticsFilter::dateOf($filter->getFrom()) . ' to ' . Report\TAnalyticsFilter::dateOf($filter->getTo()));
		foreach ($compare['current'] as $metric => $value) {
			$change = $compare['change'][$metric];
			$writer->writeLine(\str_pad($metric, 20) . \str_pad((string) $value, 12, ' ', STR_PAD_LEFT)
				. '   ' . ($change === null ? '' : \sprintf('%+.1f%%', $change * 100)));
		}
		return true;
	}

	/**
	 * Prints the rows of one dimension, the greatest first.
	 * @param array $args the arguments: the action, the dimension, then an optional range
	 * @return bool true
	 */
	public function actionTop($args)
	{
		if (($module = $this->requireModule()) === null) {
			return true;
		}
		$writer = $this->getWriter();
		try {
			$rows = $module->getReport()->breakdown((string) $args[1], $module->createFilter((string) ($args[2] ?? '')), 25);
		} catch (\Prado\Exceptions\TInvalidDataValueException $e) {
			$writer->writeError($e->getMessage());
			return true;
		}
		if ($rows === []) {
			$writer->writeLine('No rows.');
			return true;
		}
		$metrics = \array_slice(\array_keys($rows[0]), 1, 3);
		$writer->writeLine(\str_pad((string) $args[1], 48) . \implode('', \array_map(fn (string $metric): string => \str_pad($metric, 12, ' ', STR_PAD_LEFT), $metrics)));
		foreach ($rows as $row) {
			$label = (string) $row['label'];
			$line = \str_pad($label === '' ? '(none)' : TMultibyteString::cut($label, 0, 47), 48);
			foreach ($metrics as $metric) {
				$line .= \str_pad((string) $row[$metric], 12, ' ', STR_PAD_LEFT);
			}
			$writer->writeLine($line);
		}
		return true;
	}

	/**
	 * Prints the visitors of the last five minutes and their pages.
	 * @param array $args the arguments: the action
	 * @return bool true
	 */
	public function actionRealtime($args)
	{
		if (($module = $this->requireModule()) === null) {
			return true;
		}
		$realtime = $module->getReport()->realtime($module->getClock()->time());
		$writer = $this->getWriter();
		$writer->writeLine('Visitors in the last 5 minutes: ' . $realtime['visitors']);
		$writer->writeLine('Page views in the last 30 minutes: ' . $realtime['pageviews']);
		foreach ($realtime['pages'] as $row) {
			$writer->writeLine(\str_pad((string) $row['visitors'], 6, ' ', STR_PAD_LEFT) . '  ' . $row['label']);
		}
		return true;
	}

	/**
	 * Deletes the rows older than the given days, or than `RetentionDays`.
	 *
	 * The days are digits only. Any other text deletes nothing and writes an error, so a
	 * mistyped number is not read as a smaller one.
	 * @param array $args the arguments: the action, then an optional number of days
	 * @return bool true
	 */
	public function actionPurge($args)
	{
		if (($module = $this->requireModule()) === null) {
			return true;
		}
		$days = $module->getRetentionDays();
		if (isset($args[1])) {
			$days = \preg_match('/^\d{1,6}$/D', (string) $args[1]) === 1 ? (int) $args[1] : 0;
		}
		if ($days <= 0) {
			$this->getWriter()->writeError('Give a number of days, or set RetentionDays.');
			return true;
		}
		$this->getWriter()->writeLine($module->purge($days) . ' rows deleted.');
		return true;
	}

	/**
	 * Deletes every session of a user, with its hits and events.
	 * @param array $args the arguments: the action, then the user name
	 * @return bool true
	 */
	public function actionErase($args)
	{
		if (($module = $this->requireModule()) === null) {
			return true;
		}
		$deleted = $module->eraseUser((string) $args[1]);
		$this->getWriter()->writeLine($deleted . ' rows deleted.');
		return true;
	}

	/**
	 * Prints the DDL of the tables.
	 * @param array $args the arguments: the action, then an optional driver
	 * @return bool true
	 */
	public function actionSchema($args)
	{
		$module = $this->getModule();
		$prefix = $module !== null ? $module->getTablePrefix() : 'analytics_';
		try {
			$this->getWriter()->write(TAnalyticsSchema::getScript((string) ($args[1] ?? 'sqlite'), $prefix));
		} catch (\Prado\Exceptions\TConfigurationException $e) {
			$this->getWriter()->writeError($e->getMessage());
		}
		return true;
	}

	/**
	 * @return ?TAnalyticsModule the module, or null after writing that none is configured
	 */
	protected function requireModule(): ?TAnalyticsModule
	{
		$module = $this->getModule();
		if ($module === null) {
			$this->getWriter()->writeError('No TAnalyticsModule is configured.');
		}
		return $module;
	}
}
