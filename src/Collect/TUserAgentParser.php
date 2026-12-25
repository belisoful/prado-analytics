<?php

/**
 * TUserAgentParser class file
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/belisoful/prado-analytics
 * @license https://github.com/belisoful/prado-analytics/blob/main/LICENSE
 */

namespace belisoful\Analytics\Collect;

/**
 * TUserAgentParser class.
 *
 * TUserAgentParser reads a `User-Agent` header into a {@see TUserAgent}. It needs no `browscap`
 * file. The User-Agent Client Hints of the request refine the result where the header is frozen:
 *
 * | Hint | Refines |
 * |---|---|
 * | `Sec-CH-UA` | the browser, for brands the header does not name (`Brave`) |
 * | `Sec-CH-UA-Mobile` | `?1` makes a desktop result a phone |
 * | `Sec-CH-UA-Platform` | the operating system |
 * | `Sec-CH-UA-Platform-Version` | the version; Windows `13` and up is Windows `11` |
 *
 * ```php
 * $agent = (new TUserAgentParser())->parse($request->getUserAgent() ?? '', [
 *     'sec-ch-ua-mobile' => $request->getHeader('Sec-CH-UA-Mobile'),
 * ]);
 * ```
 *
 * The tables are constants, so a subclass extends them:
 *
 * | Constant | Holds |
 * |---|---|
 * | `BOTS` | name of an automated client => the text its user agent contains; the first match wins |
 * | `BOT_PATTERN` | the generic pattern of an automated client |
 * | `BROWSERS` | browser => the pattern whose first group is its version; the first match wins |
 * | `WINDOWS_VERSIONS` | Windows NT version => product version |
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @since 0.1.0
 */
class TUserAgentParser
{
	/** The longest user agent that is read; the rest is ignored. */
	public const MAX_LENGTH = 1024;

	/** The name of the automated client that sends no user agent. */
	public const NO_USER_AGENT = '(none)';

	/** @var array<string, string> name of an automated client => the lowercase text its user agent contains */
	public const BOTS = [
		'Googlebot' => 'googlebot',
		'Google-InspectionTool' => 'google-inspectiontool',
		'Google-Extended' => 'google-extended',
		'GoogleOther' => 'googleother',
		'AdsBot-Google' => 'adsbot-google',
		'Google Page Speed' => 'google page speed',
		'Lighthouse' => 'chrome-lighthouse',
		'Bingbot' => 'bingbot',
		'BingPreview' => 'bingpreview',
		'Slurp' => 'slurp',
		'DuckDuckBot' => 'duckduckbot',
		'Baiduspider' => 'baiduspider',
		'YandexBot' => 'yandexbot',
		'Sogou' => 'sogou',
		'Applebot' => 'applebot',
		'facebookexternalhit' => 'facebookexternalhit',
		'meta-externalagent' => 'meta-externalagent',
		// Telegram calls itself `TelegramBot (like TwitterBot)`, so it is read before Twitterbot.
		'TelegramBot' => 'telegrambot',
		'Twitterbot' => 'twitterbot',
		'LinkedInBot' => 'linkedinbot',
		'Pinterestbot' => 'pinterestbot',
		'Slackbot' => 'slackbot',
		'Discordbot' => 'discordbot',
		'WhatsApp' => 'whatsapp/',
		'GPTBot' => 'gptbot',
		'ChatGPT-User' => 'chatgpt-user',
		'OAI-SearchBot' => 'oai-searchbot',
		'ClaudeBot' => 'claudebot',
		'Claude-User' => 'claude-user',
		'anthropic-ai' => 'anthropic-ai',
		'PerplexityBot' => 'perplexitybot',
		'Perplexity-User' => 'perplexity-user',
		'CCBot' => 'ccbot',
		'Bytespider' => 'bytespider',
		'Amazonbot' => 'amazonbot',
		'AhrefsBot' => 'ahrefsbot',
		'SemrushBot' => 'semrushbot',
		'MJ12bot' => 'mj12bot',
		'DotBot' => 'dotbot',
		'PetalBot' => 'petalbot',
		'SeznamBot' => 'seznambot',
		'UptimeRobot' => 'uptimerobot',
		'Pingdom' => 'pingdom',
		'StatusCake' => 'statuscake',
		'HeadlessChrome' => 'headlesschrome',
		'PhantomJS' => 'phantomjs',
		'curl' => 'curl/',
		'Wget' => 'wget/',
		'python-requests' => 'python-requests',
		'Python-urllib' => 'python-urllib',
		'Go-http-client' => 'go-http-client',
		// Apache HttpClient names the Java it runs on, so it is read before Java.
		'Apache-HttpClient' => 'apache-httpclient',
		'Java' => 'java/',
		'okhttp' => 'okhttp',
		'axios' => 'axios/',
		'node-fetch' => 'node-fetch',
		'Scrapy' => 'scrapy',
		'libwww-perl' => 'libwww-perl',
		'PostmanRuntime' => 'postmanruntime',
	];

	/** The pattern of an automated client that {@see BOTS} does not name, matched on the lowercase user agent. `CUBOT`, a maker of phones, is no bot. */
	public const BOT_PATTERN = '/(?<!cu)bot\b|(?<!cu)bot[\/;) ]|crawl|spider|scrape|fetch|monitor|preview|validator|checker|archiver|feed|httpclient|http-client|headless/';

	/** @var array<string, string> browser => the pattern whose first group is its version; the first match wins */
	public const BROWSERS = [
		'Edge' => '/\b(?:Edg|EdgA|EdgiOS|Edge)\/(\d+)/',
		'Opera' => '/\b(?:OPR|OPT|Opera Mini|Opera)\/(\d+)/',
		'Samsung Internet' => '/\bSamsungBrowser\/(\d+)/',
		'UC Browser' => '/\bUCBrowser\/(\d+)/',
		'Yandex' => '/\bYaBrowser\/(\d+)/',
		'Vivaldi' => '/\bVivaldi\/(\d+)/',
		'DuckDuckGo' => '/\b(?:DuckDuckGo|Ddg)\/(\d+)/',
		'Facebook' => '/\bFBAV\/(\d+)/',
		'Instagram' => '/\bInstagram (\d+)/',
		'Silk' => '/\bSilk\/(\d+)/',
		'Firefox' => '/\b(?:Firefox|FxiOS)\/(\d+)/',
		'Chrome' => '/\b(?:Chrome|CriOS|Chromium)\/(\d+)/',
		'Internet Explorer' => '/\b(?:MSIE |Trident\/.*rv:)(\d+)/',
		'Safari' => '/\bVersion\/(\d+)[.\d]* (?:Mobile\/\w+ )?Safari\//',
	];

	/** @var array<string, string> the brand of a `Sec-CH-UA` hint => browser, for brands the header does not name */
	public const HINT_BRANDS = [
		'Brave' => 'Brave',
		'Microsoft Edge' => 'Edge',
		'Opera' => 'Opera',
		'Vivaldi' => 'Vivaldi',
		'YaBrowser' => 'Yandex',
		'Samsung Internet' => 'Samsung Internet',
	];

	/** @var array<string, string> Windows NT version => product version */
	public const WINDOWS_VERSIONS = [
		'10.0' => '10',
		'6.3' => '8.1',
		'6.2' => '8',
		'6.1' => '7',
		'6.0' => 'Vista',
		'5.2' => 'XP',
		'5.1' => 'XP',
	];

	/** @var array<string, string> the platform of a `Sec-CH-UA-Platform` hint => operating system */
	public const HINT_PLATFORMS = [
		'Windows' => 'Windows',
		'macOS' => 'macOS',
		'Android' => 'Android',
		'iOS' => 'iOS',
		'Linux' => 'Linux',
		'Chrome OS' => 'ChromeOS',
		'Chromium OS' => 'ChromeOS',
	];

	/**
	 * Reads a user agent.
	 * @param string $userAgent the `User-Agent` header
	 * @param array<string, mixed> $hints the client hints by header name, in any case; a value that is no string is ignored
	 * @return TUserAgent the browser, operating system, device type and automated client that were recognized
	 */
	public function parse(string $userAgent, array $hints = []): TUserAgent
	{
		$userAgent = \substr(\trim($userAgent), 0, static::MAX_LENGTH);
		$hints = $this->normalizeHints($hints);
		if ($userAgent === '') {
			// A browser a person uses always names itself.
			return new TUserAgent('', '', '', '', TAnalyticsDevice::Bot, static::NO_USER_AGENT);
		}
		$bot = $this->findBot($userAgent);
		if ($bot !== '') {
			return new TUserAgent('', '', '', '', TAnalyticsDevice::Bot, $bot);
		}
		[$os, $osVersion] = $this->findOs($userAgent, $hints);
		[$browser, $browserVersion] = $this->findBrowser($userAgent, $hints);
		return new TUserAgent($browser, $browserVersion, $os, $osVersion, $this->findDevice($userAgent, $os, $hints));
	}

	/**
	 * @param array<string, mixed> $hints the client hints by header name
	 * @return array<string, string> the hints that are strings and not empty, by lowercase name, each cut to {@see MAX_LENGTH}
	 */
	protected function normalizeHints(array $hints): array
	{
		$result = [];
		foreach ($hints as $name => $value) {
			if (\is_string($value) && $value !== '') {
				$result[\strtolower((string) $name)] = \substr($value, 0, static::MAX_LENGTH);
			}
		}
		return $result;
	}

	/**
	 * @param string $userAgent the user agent
	 * @return string the name of the automated client; empty for a browser a person uses
	 */
	protected function findBot(string $userAgent): string
	{
		$lower = \strtolower($userAgent);
		foreach (static::BOTS as $name => $needle) {
			if (\str_contains($lower, $needle)) {
				return $name;
			}
		}
		if (\preg_match(static::BOT_PATTERN, $lower) === 1) {
			if (\preg_match('/([A-Za-z][\w.-]*(?:bot|crawler|spider)[\w.-]*)/i', $userAgent, $match) === 1) {
				return \substr($match[1], 0, 32);
			}
			return 'Bot';
		}
		// A browser a person uses names its engine; a client that names none is a script.
		if (\preg_match('/Mozilla\/|Opera\/|Dalvik\/|CFNetwork\//', $userAgent) !== 1) {
			return 'Script';
		}
		return '';
	}

	/**
	 * @param string $userAgent the user agent
	 * @param array<string, string> $hints the client hints by lowercase name
	 * @return array{string, string} the browser and its major version
	 */
	protected function findBrowser(string $userAgent, array $hints): array
	{
		$browser = '';
		$version = '';
		foreach (static::BROWSERS as $name => $pattern) {
			if (\preg_match($pattern, $userAgent, $match) === 1) {
				$browser = $name;
				$version = $match[1];
				break;
			}
		}
		if ($browser === '' && \preg_match('/\bAppleWebKit\/\d+/', $userAgent) === 1) {
			// A web view of an application: WebKit with no browser token.
			$browser = \str_contains($userAgent, 'Android') ? 'Android WebView' : 'WebKit';
		}
		if ($browser === 'Chrome' && isset($hints['sec-ch-ua'])) {
			foreach (static::HINT_BRANDS as $brand => $name) {
				if (\preg_match('/"' . \preg_quote($brand, '/') . '";v="(\d+)/', $hints['sec-ch-ua'], $match) === 1) {
					return [$name, $match[1]];
				}
			}
		}
		return [$browser, $version];
	}

	/**
	 * @param string $userAgent the user agent
	 * @param array<string, string> $hints the client hints by lowercase name
	 * @return array{string, string} the operating system and its version
	 */
	protected function findOs(string $userAgent, array $hints): array
	{
		[$os, $version] = $this->findOsInUserAgent($userAgent);
		$platform = \trim($hints['sec-ch-ua-platform'] ?? '', '"');
		if (isset(static::HINT_PLATFORMS[$platform])) {
			$hinted = static::HINT_PLATFORMS[$platform];
			if ($hinted !== $os) {
				$os = $hinted;
				$version = '';
			}
			$platformVersion = \trim($hints['sec-ch-ua-platform-version'] ?? '', '"');
			if (\preg_match('/^(\d+)(?:\.(\d+))?/', $platformVersion, $match) === 1) {
				if ($os === 'Windows') {
					// Windows 11 reports platform version 13 and up; Windows 10 reports 1 to 10.
					$version = ((int) $match[1]) >= 13 ? '11' : (((int) $match[1]) > 0 ? '10' : $version);
				} else {
					$version = $match[1] . (isset($match[2]) && $match[2] !== '0' ? '.' . $match[2] : '');
				}
			}
		}
		return [$os, $version];
	}

	/**
	 * @param string $userAgent the user agent
	 * @return array{string, string} the operating system and its version, read from the user agent alone
	 */
	protected function findOsInUserAgent(string $userAgent): array
	{
		// An Xbox names Windows NT or Windows Phone too, so it is read before them.
		if (\preg_match('/\bXbox\b/', $userAgent) === 1) {
			return ['Xbox', ''];
		}
		if (\preg_match('/\bWindows Phone(?: OS)? ([\d.]+)/', $userAgent, $match) === 1) {
			return ['Windows Phone', $this->shortVersion($match[1])];
		}
		if (\preg_match('/\bWindows NT ([\d.]+)/', $userAgent, $match) === 1) {
			return ['Windows', static::WINDOWS_VERSIONS[$match[1]] ?? $match[1]];
		}
		if (\preg_match('/\b(?:iPhone|iPod).*? OS (\d+(?:_\d+)?)/', $userAgent, $match) === 1) {
			return ['iOS', \str_replace('_', '.', $match[1])];
		}
		if (\preg_match('/\biPad.*? OS (\d+(?:_\d+)?)/', $userAgent, $match) === 1) {
			return ['iPadOS', \str_replace('_', '.', $match[1])];
		}
		if (\preg_match('/\bMac OS X (\d+(?:[_.]\d+)?)/', $userAgent, $match) === 1) {
			return ['macOS', \str_replace('_', '.', $match[1])];
		}
		if (\preg_match('/\bHarmonyOS(?: ([\d.]+))?/', $userAgent, $match) === 1) {
			return ['HarmonyOS', $this->shortVersion($match[1] ?? '')];
		}
		if (\preg_match('/\bAndroid(?: ([\d.]+))?/', $userAgent, $match) === 1) {
			return ['Android', $this->shortVersion($match[1] ?? '')];
		}
		if (\preg_match('/\bCrOS\b/', $userAgent) === 1) {
			return ['ChromeOS', ''];
		}
		if (\preg_match('/\bTizen(?: ([\d.]+))?/', $userAgent, $match) === 1) {
			return ['Tizen', $this->shortVersion($match[1] ?? '')];
		}
		if (\preg_match('/\bWeb0S\b|\bwebOS\b/', $userAgent) === 1) {
			return ['webOS', ''];
		}
		if (\preg_match('/\bKAIOS\/([\d.]+)/', $userAgent, $match) === 1) {
			return ['KaiOS', $this->shortVersion($match[1])];
		}
		if (\preg_match('/\bPlayStation (?:Vita|Portable|\d)\b|\bPLAYSTATION \d\b/', $userAgent) === 1) {
			return ['PlayStation', ''];
		}
		if (\preg_match('/\bNintendo (?:Switch|WiiU|3DS)\b/', $userAgent) === 1) {
			return ['Nintendo', ''];
		}
		// A BSD desktop names X11 too, so it is read before Linux.
		if (\preg_match('/\b(?:FreeBSD|OpenBSD|NetBSD)\b/', $userAgent, $match) === 1) {
			return [$match[0], ''];
		}
		if (\preg_match('/\b(?:Ubuntu|Fedora|Debian|Linux|X11)\b/', $userAgent) === 1) {
			return ['Linux', ''];
		}
		return ['', ''];
	}

	/**
	 * @param string $userAgent the user agent
	 * @param string $os the operating system that was recognized
	 * @param array<string, string> $hints the client hints by lowercase name
	 * @return string the device type, a {@see TAnalyticsDevice} value
	 */
	protected function findDevice(string $userAgent, string $os, array $hints): string
	{
		if (\in_array($os, ['PlayStation', 'Xbox', 'Nintendo'], true)) {
			return TAnalyticsDevice::Console;
		}
		if (\preg_match('/\b(?:SMART-TV|SmartTV|Smart TV|GoogleTV|Google TV|AppleTV|Apple TV|CrKey|Roku|HbbTV|BRAVIA|NetCast|Web0S|AFT[A-Z0-9]+|TV Safari)\b|\bTizen.*\bTV\b/', $userAgent) === 1) {
			return TAnalyticsDevice::Tv;
		}
		if (\preg_match('/\b(?:iPad|Tablet|PlayBook|Kindle|Silk|Nexus (?:7|9|10)|SM-T\d+|Tab)\b/', $userAgent) === 1) {
			return TAnalyticsDevice::Tablet;
		}
		if (\preg_match('/\b(?:Mobi|Mobile|iPhone|iPod|Windows Phone|Opera Mini|IEMobile|BlackBerry|BB10|KAIOS)\b/', $userAgent) === 1) {
			return TAnalyticsDevice::Mobile;
		}
		// An Android phone says Mobile; an Android device that names no phone is a tablet.
		if ($os === 'Android') {
			return TAnalyticsDevice::Tablet;
		}
		if (($hints['sec-ch-ua-mobile'] ?? '') === '?1') {
			return TAnalyticsDevice::Mobile;
		}
		return TAnalyticsDevice::Desktop;
	}

	/**
	 * @param string $version a dotted version
	 * @return string its first two parts, without a trailing `.0`
	 */
	protected function shortVersion(string $version): string
	{
		$parts = \explode('.', $version);
		$short = $parts[0];
		if (isset($parts[1]) && $parts[1] !== '0' && $parts[1] !== '') {
			$short .= '.' . $parts[1];
		}
		return $short;
	}
}
