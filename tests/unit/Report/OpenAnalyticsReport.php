<?php

namespace belisoful\Analytics\Test\Unit\Report;

use belisoful\Analytics\Report\TAnalyticsReport;

/**
 * A report whose query helpers a test can call.
 */
class OpenAnalyticsReport extends TAnalyticsReport
{
	/**
	 * @param string $sql a query
	 * @param array<string, mixed> $params placeholder => value
	 * @return mixed the first column of the first row; null without one
	 */
	public function first(string $sql, array $params = []): mixed
	{
		return $this->scalar($sql, $params);
	}

	/**
	 * @param string $table the table of the column, without a prefix
	 * @param string $column the column, with its table alias when the query has one
	 * @return string the `ORDER BY` term
	 */
	public function order(string $table, string $column): string
	{
		return $this->byLabel($table, $column);
	}
}
