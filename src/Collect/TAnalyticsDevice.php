<?php

/**
 * TAnalyticsDevice class file
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/belisoful/prado-analytics
 * @license https://github.com/belisoful/prado-analytics/blob/main/LICENSE
 */

namespace belisoful\Analytics\Collect;

use Prado\TEnumerable;

/**
 * TAnalyticsDevice class.
 *
 * TAnalyticsDevice lists the device types a session is recorded with.
 *
 * | Value | Client |
 * |---|---|
 * | `desktop` | a desktop or laptop browser |
 * | `mobile` | a phone |
 * | `tablet` | a tablet |
 * | `tv` | a television or a streaming device |
 * | `console` | a game console |
 * | `bot` | an automated client, or a client with no user agent |
 * | `unknown` | a client that was not parsed |
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @since 0.1.0
 */
class TAnalyticsDevice extends TEnumerable
{
	public const Desktop = 'desktop';

	public const Mobile = 'mobile';

	public const Tablet = 'tablet';

	public const Tv = 'tv';

	public const Console = 'console';

	public const Bot = 'bot';

	public const Unknown = 'unknown';
}
