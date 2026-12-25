<?php

/**
 * TAnalyticsUserMode class file
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/belisoful/prado-analytics
 * @license https://github.com/belisoful/prado-analytics/blob/main/LICENSE
 */

namespace belisoful\Analytics;

use Prado\TEnumerable;

/**
 * TAnalyticsUserMode class.
 *
 * TAnalyticsUserMode lists what a session keeps of the user who is logged in.
 *
 * | Mode | The `user_id` column holds |
 * |---|---|
 * | `None` | nothing |
 * | `Hash` | an HMAC of the user name under the application's validation key |
 * | `Name` | the user name |
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @since 0.1.0
 */
class TAnalyticsUserMode extends TEnumerable
{
	public const None = 'None';

	public const Hash = 'Hash';

	public const Name = 'Name';
}
