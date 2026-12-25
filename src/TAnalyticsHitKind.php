<?php

/**
 * TAnalyticsHitKind class file
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/belisoful/prado-analytics
 * @license https://github.com/belisoful/prado-analytics/blob/main/LICENSE
 */

namespace belisoful\Analytics;

use Prado\TEnumerable;

/**
 * TAnalyticsHitKind class.
 *
 * TAnalyticsHitKind lists the kinds of hit the `kind` column of the hit table holds.
 *
 * | Kind | A request |
 * |---|---|
 * | `PageView` (0) | that renders a page |
 * | `PostBack` (1) | that posts a page back to itself |
 * | `Callback` (2) | of an active control |
 * | `Virtual` (3) | none: a page view the browser reports, as a single-page application does |
 *
 * Reports count `PageView` and `Virtual` as page views.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @since 0.1.0
 */
class TAnalyticsHitKind extends TEnumerable
{
	public const PageView = 0;

	public const PostBack = 1;

	public const Callback = 2;

	public const Virtual = 3;
}
