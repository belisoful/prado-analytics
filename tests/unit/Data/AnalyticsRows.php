<?php

namespace belisoful\Analytics\Test\Unit\Data;

/**
 * Whole rows of the analytics tables for tests: every column a table requires has a plain
 * value, a test names the ones it is about, and `day` and `hour` follow the time in UTC unless given.
 */
class AnalyticsRows
{
	/**
	 * @param array<string, null|float|int|string> $row the columns a test is about
	 * @return array<string, null|float|int|string> a row of the session table
	 */
	public static function session(array $row = []): array
	{
		$started = (int) ($row['started_at'] ?? 0);
		return $row + [
			'visitor' => 'visitor-a',
			'user_id' => null,
			'started_at' => $started,
			'last_at' => $started,
			'day' => \intdiv($started, 86400),
			'hour' => \intdiv($started % 86400, 3600),
			'is_new' => 0,
			'pageviews' => 0,
			'hits' => 0,
			'events' => 0,
			'engaged_ms' => 0,
			'entry_path' => '/',
			'exit_path' => '/',
			'host' => 'www.example.com',
			'referrer_host' => '',
			'referrer_path' => '',
			'source' => '(direct)',
			'medium' => '(none)',
			'campaign' => '',
			'term' => '',
			'content' => '',
			'channel' => 'Direct',
			'device' => 'desktop',
			'browser' => 'Chrome',
			'browser_version' => '126',
			'os' => 'Windows',
			'os_version' => '10',
			'language' => 'en-US',
			'country' => 'US',
			'ip' => null,
			'screen' => '',
			'viewport' => '',
			'timezone' => '',
		];
	}

	/**
	 * @param array<string, null|float|int|string> $row the columns a test is about
	 * @return array<string, null|float|int|string> a row of the hit table
	 */
	public static function hit(array $row = []): array
	{
		$at = (int) ($row['at'] ?? 0);
		return $row + [
			'hit_key' => \md5(\json_encode($row, JSON_THROW_ON_ERROR)),
			'session_id' => 1,
			'visitor' => 'visitor-a',
			'at' => $at,
			'day' => \intdiv($at, 86400),
			'hour' => \intdiv($at % 86400, 3600),
			'kind' => 0,
			'path' => '/',
			'page' => 'Home',
			'title' => 'Home',
			'prev_path' => '',
			'method' => 'GET',
			'status' => 200,
			'duration_ms' => 0,
			'target' => '',
			'parameter' => '',
		];
	}

	/**
	 * @param array<string, null|float|int|string> $row the columns a test is about
	 * @return array<string, null|float|int|string> a row of the event table
	 */
	public static function event(array $row = []): array
	{
		$at = (int) ($row['at'] ?? 0);
		return $row + [
			'session_id' => 1,
			'hit_id' => null,
			'visitor' => 'visitor-a',
			'at' => $at,
			'day' => \intdiv($at, 86400),
			'hour' => \intdiv($at % 86400, 3600),
			'name' => 'click',
			'category' => '',
			'label' => '',
			'value' => null,
			'path' => '/',
			'params' => null,
		];
	}
}
