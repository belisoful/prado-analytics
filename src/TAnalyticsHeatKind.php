<?php

/**
 * TAnalyticsHeatKind class file
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/belisoful/prado-analytics
 * @license https://github.com/belisoful/prado-analytics/blob/main/LICENSE
 */

namespace belisoful\Analytics;

use Prado\TEnumerable;

/**
 * TAnalyticsHeatKind class.
 *
 * TAnalyticsHeatKind lists the kinds of heat-map cell the `kind` column of the heat table holds.
 *
 * | Kind | A cell counts | Its column and row |
 * |---|---|---|
 * | `Click` (1) | clicks and taps | a percent of the width and height of the element its selector names |
 * | `Move` (2) | pointer positions, sampled | a percent of the page width, and the page height in steps of 20 pixels |
 * | `Scroll` (3) | page views by the deepest point they scrolled to | column 0, and the depth in steps of 100 pixels |
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @since 0.1.0
 */
class TAnalyticsHeatKind extends TEnumerable
{
	public const Click = 1;

	public const Move = 2;

	public const Scroll = 3;
}
