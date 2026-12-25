<?php

/**
 * TAnalyticsIpMode class file
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/belisoful/prado-analytics
 * @license https://github.com/belisoful/prado-analytics/blob/main/LICENSE
 */

namespace belisoful\Analytics;

use Prado\TEnumerable;

/**
 * TAnalyticsIpMode class.
 *
 * TAnalyticsIpMode lists what a session keeps of the address of its visitor.
 *
 * | Mode | The `ip` column holds |
 * |---|---|
 * | `None` | nothing |
 * | `Masked` | the address without its last octet (IPv4) or its last 80 bits (IPv6) |
 * | `Full` | the address |
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @since 0.1.0
 */
class TAnalyticsIpMode extends TEnumerable
{
	public const None = 'None';

	public const Masked = 'Masked';

	public const Full = 'Full';
}
