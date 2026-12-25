<?php

/**
 * TTrafficSource class file
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/belisoful/prado-analytics
 * @license https://github.com/belisoful/prado-analytics/blob/main/LICENSE
 */

namespace belisoful\Analytics\Collect;

/**
 * TTrafficSource class.
 *
 * TTrafficSource is where a session came from, as {@see TTrafficClassifier} reads it from the
 * landing URL and the referrer.
 *
 * | Property | Example |
 * |---|---|
 * | `Source` | `google`, `newsletter`, `example.org`, `(direct)` |
 * | `Medium` | `organic`, `cpc`, `email`, `referral`, `(none)` |
 * | `Campaign` | `spring-sale`; empty without a campaign |
 * | `Term` | the paid keyword or the search phrase; empty when unknown |
 * | `Content` | the `utm_content` of the landing URL |
 * | `Channel` | a {@see TAnalyticsChannel} value |
 * | `ReferrerHost` | `www.example.org`; empty without an external referrer |
 * | `ReferrerPath` | `/articles/42`; the referrer's path without its query |
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @since 0.1.0
 */
class TTrafficSource
{
	public const DIRECT = '(direct)';

	public const NONE = '(none)';

	/**
	 * @param string $source the origin of the traffic
	 * @param string $medium the kind of traffic
	 * @param string $channel the channel group, a {@see TAnalyticsChannel} value
	 * @param string $campaign the campaign name
	 * @param string $term the keyword or search phrase
	 * @param string $content the campaign content
	 * @param string $referrerHost the host of the external referrer
	 * @param string $referrerPath the path of the external referrer
	 */
	public function __construct(
		private string $source = self::DIRECT,
		private string $medium = self::NONE,
		private string $channel = TAnalyticsChannel::Direct,
		private string $campaign = '',
		private string $term = '',
		private string $content = '',
		private string $referrerHost = '',
		private string $referrerPath = ''
	) {
	}

	/**
	 * @return string the origin of the traffic
	 */
	public function getSource(): string
	{
		return $this->source;
	}

	/**
	 * @return string the kind of traffic
	 */
	public function getMedium(): string
	{
		return $this->medium;
	}

	/**
	 * @return string the channel group, a {@see TAnalyticsChannel} value
	 */
	public function getChannel(): string
	{
		return $this->channel;
	}

	/**
	 * @return string the campaign name; empty without a campaign
	 */
	public function getCampaign(): string
	{
		return $this->campaign;
	}

	/**
	 * @return string the keyword or search phrase; empty when unknown
	 */
	public function getTerm(): string
	{
		return $this->term;
	}

	/**
	 * @return string the campaign content; empty without one
	 */
	public function getContent(): string
	{
		return $this->content;
	}

	/**
	 * @return string the host of the external referrer; empty without one
	 */
	public function getReferrerHost(): string
	{
		return $this->referrerHost;
	}

	/**
	 * @return string the path of the external referrer; empty without one
	 */
	public function getReferrerPath(): string
	{
		return $this->referrerPath;
	}

	/**
	 * @return bool whether the session arrived with no referrer and no campaign
	 */
	public function getIsDirect(): bool
	{
		return $this->channel === TAnalyticsChannel::Direct;
	}
}
