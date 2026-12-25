<?php

namespace belisoful\Analytics\Test\Unit\Report;

use belisoful\Analytics\Data\TAnalyticsStore;
use belisoful\Analytics\Test\Unit\Data\AnalyticsRows;

/**
 * The data set the report tests compute their expected numbers from by hand.
 *
 * `T` is day 20725 (2026-09-29). The last seven days hold six sessions of five visitors, the
 * seven days before hold two sessions. Times are UTC.
 *
 * | Session | Visitor | Day | Time | New | Views | Events | Engaged | Entry → exit | Source / medium | Device |
 * |---|---|---|---|---|---|---|---|---|---|---|
 * | 1 | A (alice) | T | 09:00–10:00 | no | 3 | 2 | 45000 | `/` → `/thanks` | google / organic | desktop |
 * | 2 | B | T | 09:30 | yes | 1 | 0 | 2000 | `/` → `/` | (direct) / (none) | mobile |
 * | 3 | A (alice) | T-1 | 14:00–14:05 | no | 2 | 0 | 20000 | `/pricing` → `/` | newsletter / email | desktop |
 * | 4 | C | T-1 | 20:00–20:00:30 | yes | 2 | 1 | 12000 | `/guide` → `/guide#install` | facebook / social | tablet |
 * | 5 | D | T-3 | 00:10–00:10:05 | yes | 1 | 1 | 0 | `/` → `/` | google / organic | mobile |
 * | 6 | E | T-6 | 23:50–23:59 | yes | 0 | 0 | 0 | `/` → `/` | (direct) / (none) | desktop |
 * | 7 | A (alice) | T-7 | 10:00–10:02 | yes | 2 | 0 | 30000 | `/` → `/pricing` | google / organic | desktop |
 * | 8 | F | T-10 | 08:00 | yes | 1 | 0 | 1000 | `/` → `/` | bing / organic | mobile |
 *
 * | Hit | Session | Time | Path | Kind | Previous | Server ms | Engaged | Scroll | Vitals (lcp, inp, cls, fcp, ttfb) |
 * |---|---|---|---|---|---|---|---|---|---|
 * | 1 | 1 | T 09:00 | `/` | view | | 40 | 10000 | 50 | 2000, 150, 50, 1500, 500 |
 * | 2 | 1 | T 09:02 | `/pricing` | view | `/` | 60 | 20000 | 100 | 3000, 300, 120, 2000, 900 |
 * | 3 | 1 | T 09:05 | `/pricing` | postback `ctl0$buy` | | 30 | 0 | 80 | |
 * | 4 | 1 | T 10:00 | `/thanks` | view | `/pricing` | 20 | 15000 | 0 | 5000 |
 * | 5 | 2 | T 09:30 | `/` | view | | 50 | 2000 | 25 | 2500, 200, 100, 1800, 800 |
 * | 6 | 3 | T-1 14:00 | `/pricing` | view | | 80 | 12000 | 75 | 4000 |
 * | 7 | 3 | T-1 14:05 | `/` | view | `/pricing` | 30 | 8000 | 0 | |
 * | 8 | 4 | T-1 20:00 | `/guide` | view | | 100 | 12000 | 100 | |
 * | 9 | 4 | T-1 20:00:20 | `/guide#install` | virtual | `/guide` | 0 | 0 | 0 | |
 * | 10 | 5 | T-3 00:10 | `/` | view, status 404 | | 10 | 0 | 0 | |
 * | 11 | 5 | T-3 00:10:05 | `/` | callback `ctl0$search` | | 5 | 0 | 0 | |
 * | 12 | 6 | T-6 23:50 | `/` | postback `ctl0$buy` | | 10 | 0 | 0 | |
 * | 13 | 7 | T-7 10:00 | `/` | view | | 10 | 0 | 0 | |
 * | 14 | 7 | T-7 10:02 | `/pricing` | view | `/` | 10 | 0 | 0 | |
 * | 15 | 8 | T-10 08:00 | `/` | view | | 10 | 0 | 0 | |
 *
 * | Event | Session | Time | Name | Category | Label | Value | Path |
 * |---|---|---|---|---|---|---|---|
 * | 1 | 1 | T 10:00 | purchase | shop | pro | 49.5 | `/thanks` |
 * | 2 | 5 | T-3 00:10:05 | search | site | prado | | `/` |
 * | 3 | 1 | T 09:05 | signup | account | | 1 | `/pricing` |
 * | 4 | 4 | T-1 20:00:10 | signup | account | | 1 | `/guide` |
 */
class ReportData
{
	/** 2026-09-29. */
	public const T = 20725;

	private const DESKTOP = ['device' => 'desktop', 'browser' => 'Chrome', 'browser_version' => '126', 'os' => 'Windows', 'os_version' => '10', 'language' => 'en-US', 'country' => 'US'];

	/** @var array<int, array<string, null|float|int|string>> the session rows by id */
	public array $sessions = [];

	public function __construct(private TAnalyticsStore $store)
	{
	}

	/**
	 * @param int $day a day number
	 * @param int $hour the hour of the day
	 * @param int $minute the minute of the hour
	 * @param int $second the second of the minute
	 * @return int the Unix time
	 */
	public static function at(int $day, int $hour = 0, int $minute = 0, int $second = 0): int
	{
		return $day * 86400 + $hour * 3600 + $minute * 60 + $second;
	}

	/**
	 * @param array<string, null|float|int|string> $row the columns that are not the defaults of AnalyticsRows
	 * @return int the id of the session
	 */
	public function session(array $row): int
	{
		$row = AnalyticsRows::session($row);
		$id = $this->store->insert('session', $row);
		$this->sessions[$id] = $row;
		return $id;
	}

	/**
	 * @param int $session the id of the session of the hit
	 * @param int $at the time
	 * @param string $path the page
	 * @param array<string, null|float|int|string> $row the other columns that are not the defaults of AnalyticsRows
	 * @return int the id of the hit
	 */
	public function hit(int $session, int $at, string $path, array $row = []): int
	{
		$row += ['session_id' => $session, 'at' => $at, 'path' => $path, 'visitor' => (string) $this->sessions[$session]['visitor']];
		$row += ['hit_key' => \md5($session . ' ' . $at . ' ' . $path . ' ' . \json_encode($row, JSON_THROW_ON_ERROR))];
		return $this->store->insert('hit', AnalyticsRows::hit($row));
	}

	/**
	 * @param int $session the id of the session of the event
	 * @param int $at the time
	 * @param string $name the event name
	 * @param array<string, null|float|int|string> $row the other columns that are not the defaults of AnalyticsRows
	 * @return int the id of the event
	 */
	public function event(int $session, int $at, string $name, array $row = []): int
	{
		$row += ['session_id' => $session, 'at' => $at, 'name' => $name, 'visitor' => (string) $this->sessions[$session]['visitor']];
		return $this->store->insert('event', AnalyticsRows::event($row));
	}

	/**
	 * Inserts the data set of the class docblock.
	 */
	public function insertAll(): void
	{
		$t = self::T;
		$s1 = $this->session(self::DESKTOP + [
			'visitor' => 'A', 'user_id' => 'alice', 'started_at' => self::at($t, 9), 'last_at' => self::at($t, 10),
			'pageviews' => 3, 'hits' => 4, 'events' => 2, 'engaged_ms' => 45000, 'entry_path' => '/', 'exit_path' => '/thanks',
			'referrer_host' => 'www.google.com', 'referrer_path' => '/', 'source' => 'google', 'medium' => 'organic', 'term' => 'prado',
			'channel' => 'Organic Search', 'screen' => '1920x1080', 'viewport' => '1280x720', 'timezone' => 'America/New_York',
		]);
		$s2 = $this->session([
			'visitor' => 'B', 'started_at' => self::at($t, 9, 30), 'is_new' => 1, 'pageviews' => 1, 'hits' => 1, 'engaged_ms' => 2000,
			'device' => 'mobile', 'browser' => 'Safari', 'browser_version' => '17', 'os' => 'iOS', 'os_version' => '17.5',
			'language' => 'fr-FR', 'country' => 'FR', 'screen' => '390x844', 'viewport' => '390x664', 'timezone' => 'Europe/Paris',
		]);
		$s3 = $this->session(self::DESKTOP + [
			'visitor' => 'A', 'user_id' => 'alice', 'started_at' => self::at($t - 1, 14), 'last_at' => self::at($t - 1, 14, 5),
			'pageviews' => 2, 'hits' => 2, 'engaged_ms' => 20000, 'entry_path' => '/pricing', 'exit_path' => '/',
			'source' => 'newsletter', 'medium' => 'email', 'campaign' => 'spring', 'content' => 'button', 'channel' => 'Email',
		]);
		$s4 = $this->session([
			'visitor' => 'C', 'started_at' => self::at($t - 1, 20), 'last_at' => self::at($t - 1, 20, 0, 30), 'is_new' => 1,
			'pageviews' => 2, 'hits' => 2, 'events' => 1, 'engaged_ms' => 12000, 'entry_path' => '/guide', 'exit_path' => '/guide#install',
			'referrer_host' => 'l.facebook.com', 'referrer_path' => '/l.php', 'source' => 'facebook', 'medium' => 'social', 'channel' => 'Organic Social',
			'device' => 'tablet', 'browser' => 'Safari', 'browser_version' => '16', 'os' => 'iPadOS', 'os_version' => '16.6',
			'language' => 'en-GB', 'country' => 'GB',
		]);
		$s5 = $this->session([
			'visitor' => 'D', 'started_at' => self::at($t - 3, 0, 10), 'last_at' => self::at($t - 3, 0, 10, 5), 'is_new' => 1,
			'pageviews' => 1, 'hits' => 2, 'events' => 1, 'referrer_host' => 'www.google.de', 'referrer_path' => '/',
			'source' => 'google', 'medium' => 'organic', 'channel' => 'Organic Search',
			'device' => 'mobile', 'browser' => 'Chrome', 'browser_version' => '126', 'os' => 'Android', 'os_version' => '14',
			'language' => 'de-DE', 'country' => 'DE',
		]);
		$s6 = $this->session([
			'visitor' => 'E', 'started_at' => self::at($t - 6, 23, 50), 'last_at' => self::at($t - 6, 23, 59), 'is_new' => 1, 'hits' => 1,
			'device' => 'desktop', 'browser' => 'Firefox', 'browser_version' => '127', 'os' => 'Linux', 'os_version' => '',
		]);
		$s7 = $this->session(self::DESKTOP + [
			'visitor' => 'A', 'user_id' => 'alice', 'started_at' => self::at($t - 7, 10), 'last_at' => self::at($t - 7, 10, 2), 'is_new' => 1,
			'pageviews' => 2, 'hits' => 2, 'engaged_ms' => 30000, 'exit_path' => '/pricing',
			'referrer_host' => 'www.google.com', 'referrer_path' => '/', 'source' => 'google', 'medium' => 'organic', 'channel' => 'Organic Search',
		]);
		$s8 = $this->session([
			'visitor' => 'F', 'started_at' => self::at($t - 10, 8), 'is_new' => 1, 'pageviews' => 1, 'hits' => 1, 'engaged_ms' => 1000,
			'referrer_host' => 'www.bing.com', 'referrer_path' => '/search', 'source' => 'bing', 'medium' => 'organic', 'channel' => 'Organic Search',
			'device' => 'mobile', 'browser' => 'Chrome', 'browser_version' => '126', 'os' => 'Android', 'os_version' => '14',
		]);

		$this->hit($s1, self::at($t, 9), '/', ['duration_ms' => 40, 'engaged_ms' => 10000, 'scroll' => 50, 'lcp' => 2000, 'inp' => 150, 'cls' => 50, 'fcp' => 1500, 'ttfb' => 500]);
		$pricing = $this->hit($s1, self::at($t, 9, 2), '/pricing', ['page' => 'Pricing', 'title' => 'Pricing', 'prev_path' => '/', 'duration_ms' => 60, 'engaged_ms' => 20000, 'scroll' => 100, 'lcp' => 3000, 'inp' => 300, 'cls' => 120, 'fcp' => 2000, 'ttfb' => 900]);
		$this->hit($s1, self::at($t, 9, 5), '/pricing', ['kind' => 1, 'page' => 'Pricing', 'title' => 'Pricing', 'method' => 'POST', 'target' => 'ctl0$buy', 'duration_ms' => 30, 'scroll' => 80]);
		$thanks = $this->hit($s1, self::at($t, 10), '/thanks', ['page' => 'Thanks', 'title' => 'Thanks', 'prev_path' => '/pricing', 'duration_ms' => 20, 'engaged_ms' => 15000, 'lcp' => 5000]);
		$this->hit($s2, self::at($t, 9, 30), '/', ['duration_ms' => 50, 'engaged_ms' => 2000, 'scroll' => 25, 'lcp' => 2500, 'inp' => 200, 'cls' => 100, 'fcp' => 1800, 'ttfb' => 800]);
		$this->hit($s3, self::at($t - 1, 14), '/pricing', ['page' => 'Pricing', 'title' => 'Pricing', 'duration_ms' => 80, 'engaged_ms' => 12000, 'scroll' => 75, 'lcp' => 4000]);
		$this->hit($s3, self::at($t - 1, 14, 5), '/', ['prev_path' => '/pricing', 'duration_ms' => 30, 'engaged_ms' => 8000]);
		$this->hit($s4, self::at($t - 1, 20), '/guide', ['page' => 'Guide', 'title' => 'Guide', 'duration_ms' => 100, 'engaged_ms' => 12000, 'scroll' => 100]);
		$this->hit($s4, self::at($t - 1, 20, 0, 20), '/guide#install', ['kind' => 3, 'page' => 'Guide', 'title' => 'Guide', 'prev_path' => '/guide']);
		$this->hit($s5, self::at($t - 3, 0, 10), '/', ['status' => 404, 'duration_ms' => 10]);
		$this->hit($s5, self::at($t - 3, 0, 10, 5), '/', ['kind' => 2, 'method' => 'POST', 'target' => 'ctl0$search', 'parameter' => 'q', 'duration_ms' => 5]);
		$this->hit($s6, self::at($t - 6, 23, 50), '/', ['kind' => 1, 'method' => 'POST', 'target' => 'ctl0$buy', 'duration_ms' => 10]);
		$this->hit($s7, self::at($t - 7, 10), '/', ['duration_ms' => 10]);
		$this->hit($s7, self::at($t - 7, 10, 2), '/pricing', ['page' => 'Pricing', 'title' => 'Pricing', 'prev_path' => '/', 'duration_ms' => 10]);
		$this->hit($s8, self::at($t - 10, 8), '/', ['duration_ms' => 10]);

		$this->event($s1, self::at($t, 10), 'purchase', ['hit_id' => $thanks, 'category' => 'shop', 'label' => 'pro', 'value' => 49.5, 'path' => '/thanks']);
		$this->event($s5, self::at($t - 3, 0, 10, 5), 'search', ['category' => 'site', 'label' => 'prado', 'path' => '/']);
		$this->event($s1, self::at($t, 9, 5), 'signup', ['hit_id' => $pricing, 'category' => 'account', 'value' => 1, 'path' => '/pricing']);
		$this->event($s4, self::at($t - 1, 20, 0, 10), 'signup', ['category' => 'account', 'value' => 1, 'path' => '/guide']);
	}
}
