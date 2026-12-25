<?php

/**
 * TAnalyticsFilter class file
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/belisoful/prado-analytics
 * @license https://github.com/belisoful/prado-analytics/blob/main/LICENSE
 */

namespace belisoful\Analytics\Report;

use Prado\Exceptions\TInvalidDataValueException;
use Prado\Util\TMultibyteString;

/**
 * TAnalyticsFilter class.
 *
 * TAnalyticsFilter is the slice a report is computed over: a range of days, both ends included,
 * and the dimension values the sessions must have. A day is the number of days since 1970-01-01
 * in the time zone of the site, as the tables record it.
 *
 * {@see fromRange()} reads a range from text:
 *
 * | Text | Days |
 * |---|---|
 * | `today`, `yesterday` | that day |
 * | `7d`, `28d`, `90d` | that many days ending today |
 * | `12m` | that many months of 30 days ending today |
 * | `mtd`, `ytd` | the first of the month, or of the year, through today |
 * | `2026-11-01..2026-11-30` | the two dates |
 * | `2026-11-05` | that date |
 *
 * ```php
 * $filter = TAnalyticsFilter::fromRange('28d', $today, ['device' => 'mobile', 'channel' => 'Organic Search']);
 * $previous = $filter->getPrevious();   // the 28 days before, with the same dimension values
 * ```
 *
 * The dimension names are those of {@see TAnalyticsReport::SESSION_DIMENSIONS}, plus `path` (the
 * session viewed that page) and `event` (the session raised that event).
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @since 0.1.0
 */
class TAnalyticsFilter
{
	/** The longest range, in days. */
	public const MAX_DAYS = 3660;

	/** The range of a report that names none. */
	public const DEFAULT_RANGE = '28d';

	/** @var array<string, string> dimension => the value sessions must have */
	private array $_dimensions = [];

	/**
	 * @param int $from the first day
	 * @param int $to the last day
	 * @param array<string, mixed> $dimensions dimension => the value sessions must have; an empty or non-scalar value is ignored, and a value is cut to 255 bytes
	 * @throws TInvalidDataValueException when the range ends before it begins or is longer than {@see MAX_DAYS}
	 */
	final public function __construct(private int $from, private int $to, array $dimensions = [])
	{
		if ($to < $from || $to - $from >= self::MAX_DAYS) {
			throw new TInvalidDataValueException('analytics_range_invalid', self::dateOf($from) . '..' . self::dateOf($to));
		}
		foreach ($dimensions as $name => $value) {
			if (\is_scalar($value) && (string) $value !== '') {
				// Cut as the columns are, after the last whole character that fits, so a long value still equals what is stored.
				$this->_dimensions[(string) $name] = TMultibyteString::cut((string) $value, 0, 255);
			}
		}
	}

	/**
	 * Reads a range from text.
	 * @param string $range the range, in a form the class docblock lists; empty is {@see DEFAULT_RANGE}
	 * @param int $today the current day
	 * @param array<string, mixed> $dimensions dimension => the value sessions must have
	 * @throws TInvalidDataValueException when the text is no range
	 * @return static the filter
	 */
	public static function fromRange(string $range, int $today, array $dimensions = []): static
	{
		$range = \strtolower(\trim($range));
		if ($range === '') {
			$range = self::DEFAULT_RANGE;
		}
		if ($range === 'today') {
			return new static($today, $today, $dimensions);
		}
		if ($range === 'yesterday') {
			return new static($today - 1, $today - 1, $dimensions);
		}
		if (\preg_match('/^(\d{1,4})([dm])$/', $range, $match) === 1 && (int) $match[1] > 0) {
			$days = (int) $match[1] * ($match[2] === 'm' ? 30 : 1);
			return new static($today - $days + 1, $today, $dimensions);
		}
		if ($range === 'mtd' || $range === 'ytd') {
			$first = \gmdate($range === 'mtd' ? 'Y-m-01' : 'Y-01-01', $today * 86400);
			return new static((int) self::dayOf($first), $today, $dimensions);
		}
		if (\preg_match('/^(\d{4}-\d{2}-\d{2})(?:\.\.(\d{4}-\d{2}-\d{2}))?$/', $range, $match) === 1) {
			$from = self::dayOf($match[1]);
			$to = self::dayOf($match[2] ?? $match[1]);
			if ($from !== null && $to !== null) {
				return new static($from, $to, $dimensions);
			}
		}
		throw new TInvalidDataValueException('analytics_range_invalid', $range);
	}

	/**
	 * @param string $date a date as `YYYY-MM-DD`
	 * @return ?int its day number, or null when the text is no calendar date
	 */
	public static function dayOf(string $date): ?int
	{
		$parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date, new \DateTimeZone('UTC'));
		if ($parsed === false || $parsed->format('Y-m-d') !== $date) {
			return null;
		}
		return \intdiv($parsed->getTimestamp(), 86400);
	}

	/**
	 * @param int $day a day number
	 * @return string its date as `YYYY-MM-DD`
	 */
	public static function dateOf(int $day): string
	{
		return \gmdate('Y-m-d', $day * 86400);
	}

	/**
	 * @return int the first day
	 */
	public function getFrom(): int
	{
		return $this->from;
	}

	/**
	 * @return int the last day
	 */
	public function getTo(): int
	{
		return $this->to;
	}

	/**
	 * @return int the number of days in the range
	 */
	public function getLength(): int
	{
		return $this->to - $this->from + 1;
	}

	/**
	 * @return array<string, string> dimension => the value sessions must have
	 */
	public function getDimensions(): array
	{
		return $this->_dimensions;
	}

	/**
	 * @return static the range of the same length that ends the day before this one begins, with the same dimension values
	 */
	public function getPrevious(): static
	{
		return new static($this->from - $this->getLength(), $this->from - 1, $this->_dimensions);
	}

	/**
	 * @param string $dimension a dimension
	 * @param string $value the value sessions must have; empty removes the dimension
	 * @return static a filter over the same days with that dimension value
	 */
	public function with(string $dimension, string $value): static
	{
		$dimensions = $this->_dimensions;
		unset($dimensions[$dimension]);
		if ($value !== '') {
			$dimensions[$dimension] = $value;
		}
		return new static($this->from, $this->to, $dimensions);
	}
}
