<?php

/**
 * TAnalyticsText class file
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/belisoful/prado-analytics
 * @license https://github.com/belisoful/prado-analytics/blob/main/LICENSE
 */

namespace belisoful\Analytics\Collect;

use Prado\Util\TMultibyteString;

/**
 * TAnalyticsText class.
 *
 * TAnalyticsText prepares text that came from a request for a table column. Every value a
 * browser sends passes through {@see clean()} before it is stored.
 *
 * | Input | Result |
 * |---|---|
 * | a value that is no string, integer or float | empty |
 * | bytes that are not valid UTF-8 | empty |
 * | control characters | one space for each run |
 * | leading and trailing white space | removed |
 * | more bytes than the column holds | cut after the last whole character that fits |
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @since 0.1.0
 */
class TAnalyticsText
{
	/**
	 * Prepares text for a column.
	 * @param mixed $value the value from a request
	 * @param int $length the longest result, in bytes
	 * @return string the text, per the table of the class docblock
	 */
	public static function clean(mixed $value, int $length = 255): string
	{
		if (!\is_string($value) && !\is_int($value) && !\is_float($value)) {
			return '';
		}
		$value = (string) $value;
		if (\preg_match('//u', $value) !== 1) {
			return '';
		}
		$value = \trim((string) \preg_replace('/[\x00-\x1F\x7F]+/', ' ', $value));
		if (\strlen($value) > $length) {
			// A cut that ends on a space leaves it trailing.
			$value = \rtrim(TMultibyteString::cut($value, 0, $length));
		}
		return $value;
	}

	/**
	 * Reads a whole number from a request value.
	 * @param mixed $value the value from a request
	 * @param int $min the least result
	 * @param int $max the greatest result
	 * @return ?int the number held to the bounds, or null when the value is no finite number
	 */
	public static function integer(mixed $value, int $min, int $max): ?int
	{
		if (\is_string($value) && \is_numeric($value)) {
			$value = (float) $value;
		}
		if (\is_int($value)) {
			return \max($min, \min($max, $value));
		}
		if (\is_float($value) && \is_finite($value)) {
			return (int) \max($min, \min($max, \round($value)));
		}
		return null;
	}
}
