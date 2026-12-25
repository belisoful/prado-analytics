<?php

/**
 * Fills the database of the end-to-end application with invented traffic.
 *
 * The rows are made from a fixed seed, so two runs over an empty database give the same
 * reports but for the dates, which end today. The script adds to what the database holds;
 * to start over, remove the database file and load a page of the application once.
 *
 * ```sh
 * php tests/playwright/seed.php        # 70 days
 * php tests/playwright/seed.php 30     # 30 days
 * ```
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/belisoful/prado-analytics
 * @license https://github.com/belisoful/prado-analytics/blob/main/LICENSE
 */

use belisoful\Analytics\Data\TAnalyticsSchema;
use belisoful\Analytics\Data\TAnalyticsStore;
use belisoful\Analytics\TAnalyticsHitKind;
use Prado\Data\TDbConnection;

require __DIR__ . '/../../vendor/autoload.php';

$days = max(1, (int) ($argv[1] ?? 70));
$files = glob(__DIR__ . '/app/protected/runtime/*/analytics.db');
$file = $files[0] ?? null;
if ($file === null) {
	fwrite(STDERR, "No database yet: load a page of the application once, then run this again.\n");
	exit(1);
}

$connection = new TDbConnection('sqlite:' . $file);
$connection->setActive(true);
$store = new TAnalyticsStore($connection);
mt_srand(20260101);

/**
 * @param array<string, int> $weights value => weight
 * @return string one value, drawn by weight
 */
function pick(array $weights): string
{
	$at = mt_rand(1, array_sum($weights));
	foreach ($weights as $value => $weight) {
		$at -= $weight;
		if ($at <= 0) {
			return (string) $value;
		}
	}
	return (string) array_key_last($weights);
}

$base = '/app/index.php?page=';
$titles = ['Home' => 'Northwind Tea', 'Pricing' => 'Northwind Tea — Pricing', 'Guide' => 'Northwind Tea — Brewing guide', 'Thanks' => 'Northwind Tea — Thank you'];
// source => [medium, channel, referrer host, weight]
$sources = [
	'(direct)' => ['(none)', 'Direct', '', 30],
	'google' => ['organic', 'Organic Search', 'www.google.com', 34],
	'bing' => ['organic', 'Organic Search', 'www.bing.com', 5],
	'duckduckgo' => ['organic', 'Organic Search', 'duckduckgo.com', 4],
	'newsletter' => ['email', 'Email', '', 8],
	'facebook' => ['social', 'Organic Social', 'www.facebook.com', 6],
	'reddit' => ['social', 'Organic Social', 'www.reddit.com', 4],
	'youtube' => ['video', 'Organic Video', 'www.youtube.com', 3],
	'chatgpt' => ['referral', 'AI Assistant', 'chatgpt.com', 3],
	'teablog.example' => ['referral', 'Referral', 'teablog.example', 5],
	'google-ads' => ['cpc', 'Paid Search', 'www.google.com', 6],
];
$sourceWeights = array_map(fn (array $source): int => $source[3], $sources);
$campaigns = ['newsletter' => ['december-box' => 3, 'welcome' => 1], 'google-ads' => ['brand' => 2, 'loose-leaf' => 3]];
// device => [weight, browsers, systems, screens]
$devices = [
	'desktop' => [52, ['Chrome' => 60, 'Safari' => 18, 'Firefox' => 12, 'Edge' => 10], ['Windows' => 55, 'macOS' => 38, 'Linux' => 7], ['1920x1080' => 5, '1440x900' => 3, '2560x1440' => 2]],
	'mobile' => [40, ['Chrome' => 48, 'Safari' => 46, 'Samsung Internet' => 6], ['iOS' => 50, 'Android' => 50], ['390x844' => 5, '412x915' => 4, '360x800' => 3]],
	'tablet' => [8, ['Safari' => 70, 'Chrome' => 30], ['iPadOS' => 70, 'Android' => 30], ['820x1180' => 3, '1024x1366' => 1]],
];
$deviceWeights = array_map(fn (array $device): int => $device[0], $devices);
$countries = ['US' => 46, 'GB' => 12, 'DE' => 9, 'CA' => 8, 'FR' => 6, 'AU' => 5, 'JP' => 4, 'NL' => 3, 'BR' => 3, 'IN' => 4];
$languages = ['US' => 'en', 'GB' => 'en', 'DE' => 'de', 'CA' => 'en', 'FR' => 'fr', 'AU' => 'en', 'JP' => 'ja', 'NL' => 'nl', 'BR' => 'pt', 'IN' => 'en'];

$today = intdiv(time(), 86400);
$visitors = [];
$sessions = 0;
$store->transaction(function () use ($store, $days, $today, $base, $titles, $sources, $sourceWeights, $campaigns, $devices, $deviceWeights, $countries, $languages, &$visitors, &$sessions): void {
	for ($day = $today - $days + 1; $day <= $today; $day++) {
		$weekend = in_array(gmdate('N', $day * 86400), ['6', '7'], true);
		$growth = 1 + ($day - ($today - $days)) / $days;
		$count = (int) round((40 + mt_rand(0, 25)) * $growth * ($weekend ? 0.6 : 1));
		for ($i = 0; $i < $count; $i++) {
			// A third of the sessions are a visitor of an earlier day who returns.
			$returning = $visitors !== [] && mt_rand(1, 100) <= 30;
			$visitor = $returning ? $visitors[mt_rand(0, count($visitors) - 1)] : md5('seed-' . $day . '-' . $i);
			if (!$returning && mt_rand(1, 100) <= 55) {
				$visitors[] = $visitor;
			}
			$source = pick($sourceWeights);
			[$medium, $channel, $referrer] = $sources[$source];
			$device = pick($deviceWeights);
			$country = pick($countries);
			$hour = (int) pick([8 => 2, 9 => 4, 10 => 6, 11 => 7, 12 => 8, 13 => 8, 14 => 7, 15 => 6, 16 => 6, 17 => 5, 18 => 5, 19 => 6, 20 => 7, 21 => 6, 22 => 3, 23 => 1, 2 => 1, 6 => 1]);
			$at = $day * 86400 + $hour * 3600 + mt_rand(0, 3599);
			if ($at > time()) {
				continue;
			}
			// The pages of the session: most leave from the first, some go on to buy.
			$pages = [pick(['Home' => 70, 'Guide' => 20, 'Pricing' => 10])];
			$depth = mt_rand(1, 100);
			if ($depth > 45) {
				$pages[] = $pages[0] === 'Pricing' ? 'Home' : pick(['Pricing' => 60, 'Guide' => 40]);
			}
			if ($depth > 72 && !in_array('Pricing', $pages, true)) {
				$pages[] = 'Pricing';
			}
			if ($depth > 88 || ($channel === 'Email' && $depth > 70)) {
				if (!in_array('Pricing', $pages, true)) {
					$pages[] = 'Pricing';
				}
				$pages[] = 'Thanks';
			}
			$slow = $device === 'mobile' ? 1.5 : 1.0;
			$session = [
				'visitor' => $visitor, 'user_id' => '', 'started_at' => $at, 'last_at' => $at, 'day' => $day, 'hour' => $hour,
				'is_new' => $returning ? 0 : 1, 'pageviews' => 0, 'hits' => 0, 'events' => 0, 'engaged_ms' => 0,
				'entry_path' => $base . $pages[0], 'exit_path' => $base . $pages[count($pages) - 1], 'host' => 'northwind.example',
				'referrer_host' => $referrer, 'referrer_path' => $referrer === '' ? '' : '/', 'source' => $source, 'medium' => $medium,
				'campaign' => isset($campaigns[$source]) ? pick($campaigns[$source]) : '', 'term' => '', 'content' => '', 'channel' => $channel,
				'device' => $device, 'browser' => pick($devices[$device][1]), 'browser_version' => '131', 'os' => pick($devices[$device][2]),
				'os_version' => '', 'language' => $languages[$country], 'country' => $country, 'ip' => '', 'screen' => pick($devices[$device][3]),
				'viewport' => '', 'timezone' => '',
			];
			$id = $store->insert(TAnalyticsSchema::SESSION, $session);
			$sessions++;
			$previous = '';
			$engagedAll = 0;
			$events = 0;
			foreach ($pages as $page) {
				$engaged = mt_rand(3000, $page === 'Guide' ? 120000 : 40000);
				$hit = $store->insert(TAnalyticsSchema::HIT, [
					'hit_key' => md5('hit-' . $id . '-' . $page . '-' . $at), 'session_id' => $id, 'visitor' => $visitor, 'at' => $at, 'day' => $day, 'hour' => $hour,
					'kind' => TAnalyticsHitKind::PageView, 'path' => $base . $page, 'page' => $page, 'title' => $titles[$page], 'prev_path' => $previous,
					'method' => 'GET', 'status' => 200, 'duration_ms' => mt_rand(8, 60), 'target' => '', 'parameter' => '', 'engaged_ms' => $engaged,
					'scroll' => mt_rand(20, 100), 'scroll_px' => mt_rand(400, 2600),
					'ttfb' => (int) (mt_rand(60, 700) * $slow), 'fcp' => (int) (mt_rand(500, 2200) * $slow), 'lcp' => (int) (mt_rand(900, 3200) * $slow),
					'inp' => (int) (mt_rand(40, 320) * $slow), 'cls' => mt_rand(0, 180), 'load_ms' => (int) (mt_rand(900, 4000) * $slow),
					'client_events' => 0, 'heat_points' => 0,
				]);
				$event = null;
				if ($page === 'Home' && mt_rand(1, 100) <= 9) {
					$event = ['newsletter_signup', 'engagement', 'home'];
				} elseif ($page === 'Guide' && mt_rand(1, 100) <= 25) {
					$event = ['file_download', 'download', 'brewing-chart.pdf'];
				} elseif ($page === 'Pricing' && mt_rand(1, 100) <= 12) {
					$event = ['outbound_click', 'outbound', 'teablog.example'];
				}
				if ($event !== null) {
					$store->insert(TAnalyticsSchema::EVENT, [
						'session_id' => $id, 'hit_id' => $hit, 'visitor' => $visitor, 'at' => $at + 5, 'day' => $day, 'hour' => $hour,
						'name' => $event[0], 'category' => $event[1], 'label' => $event[2], 'value' => 0, 'path' => $base . $page, 'params' => '',
					]);
					$events++;
				}
				$previous = $base . $page;
				$engagedAll += $engaged;
				$at += intdiv($engaged, 1000) + mt_rand(2, 30);
			}
			$store->update(TAnalyticsSchema::SESSION, $id, ['last_at' => $at, 'pageviews' => count($pages), 'hits' => count($pages), 'events' => $events, 'engaged_ms' => $engagedAll]);
		}
	}
});

echo 'Added ' . $sessions . ' sessions over ' . $days . " days to " . $file . "\n";
