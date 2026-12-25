<?php

/**
 * TAnalyticsChannel class file
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/belisoful/prado-analytics
 * @license https://github.com/belisoful/prado-analytics/blob/main/LICENSE
 */

namespace belisoful\Analytics\Collect;

use Prado\TEnumerable;

/**
 * TAnalyticsChannel class.
 *
 * TAnalyticsChannel lists the channels {@see TTrafficClassifier} groups the source of a session
 * into.
 *
 * | Channel | A session that arrives |
 * |---|---|
 * | `Direct` | with no referrer and no campaign |
 * | `Organic Search` | from a search engine |
 * | `Paid Search` | from a search engine through a paid medium or a click id |
 * | `Organic Social` | from a social network |
 * | `Paid Social` | from a social network through a paid medium |
 * | `Organic Video` | from a video site |
 * | `AI Assistant` | from an assistant such as ChatGPT, Claude or Perplexity |
 * | `Email` | from a mail client or with the medium `email` |
 * | `Display` | with a display medium (`display`, `banner`, `cpm`) |
 * | `Affiliates` | with the medium `affiliate` |
 * | `SMS` | with the medium or source `sms` |
 * | `Push` | with a push notification medium |
 * | `Audio` | with the medium `audio` or `podcast` |
 * | `Paid Other` | through a paid medium from any other source |
 * | `Referral` | from a link on another site |
 * | `Other` | with a campaign medium none of the above covers |
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @since 0.1.0
 */
class TAnalyticsChannel extends TEnumerable
{
	public const Direct = 'Direct';

	public const OrganicSearch = 'Organic Search';

	public const PaidSearch = 'Paid Search';

	public const OrganicSocial = 'Organic Social';

	public const PaidSocial = 'Paid Social';

	public const OrganicVideo = 'Organic Video';

	public const Assistant = 'AI Assistant';

	public const Email = 'Email';

	public const Display = 'Display';

	public const Affiliates = 'Affiliates';

	public const Sms = 'SMS';

	public const Push = 'Push';

	public const Audio = 'Audio';

	public const PaidOther = 'Paid Other';

	public const Referral = 'Referral';

	public const Other = 'Other';
}
