<?php

/**
 * TAnalyticsIdentityMode class file
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/belisoful/prado-analytics
 * @license https://github.com/belisoful/prado-analytics/blob/main/LICENSE
 */

namespace belisoful\Analytics;

use Prado\TEnumerable;

/**
 * TAnalyticsIdentityMode class.
 *
 * TAnalyticsIdentityMode lists the ways a visitor is recognized.
 *
 * | Mode | The visitor id is | A visitor is recognized |
 * |---|---|---|
 * | `Cookie` | random, kept in a first-party cookie | until the cookie expires or is removed |
 * | `Cookieless` | an HMAC of the day, the address and the user agent | within one day; nothing is stored in the browser |
 *
 * In `Cookie` mode a request that may not set the cookie, for lack of consent, is recorded as
 * `Cookieless` or not at all.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @since 0.1.0
 */
class TAnalyticsIdentityMode extends TEnumerable
{
	public const Cookie = 'Cookie';

	public const Cookieless = 'Cookieless';
}
