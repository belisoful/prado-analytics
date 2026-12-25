<?php

/**
 * TTrafficClassifier class file
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/belisoful/prado-analytics
 * @license https://github.com/belisoful/prado-analytics/blob/main/LICENSE
 */

namespace belisoful\Analytics\Collect;

/**
 * TTrafficClassifier class.
 *
 * TTrafficClassifier reads where a session came from out of the query parameters of its landing
 * URL and its referrer, and groups the result into a channel.
 *
 * The first rule that applies decides:
 *
 * | Landing URL and referrer | Source | Medium |
 * |---|---|---|
 * | `utm_source` or `utm_medium` | `utm_source`, else the referrer's source | `utm_medium`, else `(not set)` |
 * | a click id (`gclid`, `msclkid`, `fbclid`, ...) | the network of the id | the medium of the id |
 * | a referrer on a host of the site | `(direct)` | `(none)` |
 * | a referrer on an assistant | the assistant (`chatgpt`) | `assistant` |
 * | a referrer on a search engine | the engine (`google`) | `organic` |
 * | a referrer on a social network | the network (`facebook`) | `social` |
 * | a referrer on a video site | the site (`youtube`) | `video` |
 * | a referrer on a mail client | the client (`gmail`) | `email` |
 * | any other referrer | its host without `www.` | `referral` |
 * | no referrer | `(direct)` | `(none)` |
 *
 * ```php
 * $source = (new TTrafficClassifier())->classify(
 *     ['utm_source' => 'newsletter', 'utm_medium' => 'email'],
 *     'https://mail.google.com/',
 *     ['www.example.com']
 * );
 * $source->getChannel();   // Email
 * ```
 *
 * The host tables are constants keyed by host suffix, so a subclass extends them. A key matches
 * the host itself and its subdomains.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @since 0.1.0
 */
class TTrafficClassifier
{
	/** The medium of a campaign that names a source and no medium. */
	public const NOT_SET = '(not set)';

	/** The longest value kept of a source, a campaign, a term or a host. */
	public const MAX_LENGTH = 128;

	/** @var array<string, array{string, string}> host suffix => [search engine, the query parameter of the phrase] */
	public const SEARCH_ENGINES = [
		'bing.com' => ['bing', 'q'],
		'search.yahoo.com' => ['yahoo', 'p'],
		'yahoo.com' => ['yahoo', 'p'],
		'yahoo.co.jp' => ['yahoo', 'p'],
		'duckduckgo.com' => ['duckduckgo', 'q'],
		'baidu.com' => ['baidu', 'wd'],
		'yandex.com' => ['yandex', 'text'],
		'yandex.ru' => ['yandex', 'text'],
		'ya.ru' => ['yandex', 'text'],
		'ecosia.org' => ['ecosia', 'q'],
		'search.brave.com' => ['brave', 'q'],
		'startpage.com' => ['startpage', 'query'],
		'qwant.com' => ['qwant', 'q'],
		'naver.com' => ['naver', 'query'],
		'seznam.cz' => ['seznam', 'q'],
		'ask.com' => ['ask', 'q'],
		'search.aol.com' => ['aol', 'q'],
		'sogou.com' => ['sogou', 'query'],
		'kagi.com' => ['kagi', 'q'],
		'mojeek.com' => ['mojeek', 'q'],
	];

	/** The pattern of a Google search host in any country. */
	public const GOOGLE_PATTERN = '/(?:^|\.)google\.(?:com?\.)?[a-z]{2,3}$/';

	/** @var array<string, string> host suffix => social network */
	public const SOCIAL_NETWORKS = [
		'facebook.com' => 'facebook',
		'fb.com' => 'facebook',
		'fb.me' => 'facebook',
		'messenger.com' => 'facebook',
		'instagram.com' => 'instagram',
		'threads.net' => 'threads',
		'threads.com' => 'threads',
		'twitter.com' => 'twitter',
		't.co' => 'twitter',
		'x.com' => 'twitter',
		'linkedin.com' => 'linkedin',
		'lnkd.in' => 'linkedin',
		'pinterest.com' => 'pinterest',
		'pin.it' => 'pinterest',
		'reddit.com' => 'reddit',
		'redd.it' => 'reddit',
		'tiktok.com' => 'tiktok',
		'snapchat.com' => 'snapchat',
		'bsky.app' => 'bluesky',
		'mastodon.social' => 'mastodon',
		'tumblr.com' => 'tumblr',
		'vk.com' => 'vk',
		'weibo.com' => 'weibo',
		'news.ycombinator.com' => 'hackernews',
		'quora.com' => 'quora',
		'discord.com' => 'discord',
		't.me' => 'telegram',
		'telegram.org' => 'telegram',
		'whatsapp.com' => 'whatsapp',
		'wa.me' => 'whatsapp',
		'nextdoor.com' => 'nextdoor',
	];

	/** @var array<string, string> host suffix => video site */
	public const VIDEO_SITES = [
		'youtube.com' => 'youtube',
		'youtu.be' => 'youtube',
		'vimeo.com' => 'vimeo',
		'twitch.tv' => 'twitch',
		'dailymotion.com' => 'dailymotion',
	];

	/** @var array<string, string> host suffix => assistant */
	public const ASSISTANTS = [
		'chatgpt.com' => 'chatgpt',
		'chat.openai.com' => 'chatgpt',
		'claude.ai' => 'claude',
		'perplexity.ai' => 'perplexity',
		'gemini.google.com' => 'gemini',
		'copilot.microsoft.com' => 'copilot',
		'chat.deepseek.com' => 'deepseek',
		'grok.com' => 'grok',
		'poe.com' => 'poe',
		'chat.mistral.ai' => 'mistral',
		'meta.ai' => 'meta-ai',
		'you.com' => 'you',
	];

	/** @var array<string, string> host suffix => mail client */
	public const MAIL_CLIENTS = [
		'mail.google.com' => 'gmail',
		'outlook.live.com' => 'outlook',
		'outlook.office.com' => 'outlook',
		'outlook.office365.com' => 'outlook',
		'mail.yahoo.com' => 'yahoo-mail',
		'mail.proton.me' => 'proton-mail',
		'mail.aol.com' => 'aol-mail',
		'mail.zoho.com' => 'zoho-mail',
		'icloud.com' => 'icloud-mail',
	];

	/** @var array<string, array{string, string}> query parameter of a click id => [source, medium] */
	public const CLICK_IDS = [
		'gclid' => ['google', 'cpc'],
		'gbraid' => ['google', 'cpc'],
		'wbraid' => ['google', 'cpc'],
		'dclid' => ['google', 'display'],
		'msclkid' => ['bing', 'cpc'],
		'ttclid' => ['tiktok', 'paid-social'],
		'twclid' => ['twitter', 'paid-social'],
		'li_fat_id' => ['linkedin', 'paid-social'],
		'fbclid' => ['facebook', 'social'],
		'igshid' => ['instagram', 'social'],
		'mc_cid' => ['mailchimp', 'email'],
	];

	/** The pattern of a paid medium. */
	public const PAID_PATTERN = '/^(?:.*cp[acmv].*|ppc|retargeting|paid.*)$/';

	/**
	 * Reads the source of a session.
	 * @param array<mixed> $query the query parameters of the landing URL; a value that is no string is ignored
	 * @param string $referrer the `Referer` header; empty without one
	 * @param string[] $ownHosts the hosts of the site, whose referrals are internal
	 * @return TTrafficSource the source, medium, campaign and channel
	 */
	public function classify(array $query, string $referrer = '', array $ownHosts = []): TTrafficSource
	{
		[$host, $path, $referrerQuery] = $this->parseReferrer($referrer);
		if ($host !== '' && $this->isOwnHost($host, $ownHosts)) {
			$host = $path = '';
			$referrerQuery = [];
		}
		[$source, $medium, $kind, $term] = $this->classifyReferrer($host, $referrerQuery);

		$utmSource = $this->parameter($query, 'utm_source');
		$utmMedium = $this->parameter($query, 'utm_medium');
		$campaign = $this->parameter($query, 'utm_campaign');
		if ($campaign === '') {
			$campaign = $this->parameter($query, 'utm_id');
		}
		if ($utmSource !== '' || $utmMedium !== '') {
			if ($utmSource !== '') {
				$source = \strtolower($utmSource);
				$kind = $this->kindOfSource($source, $kind);
			}
			$medium = $utmMedium !== '' ? \strtolower($utmMedium) : static::NOT_SET;
		} else {
			foreach (static::CLICK_IDS as $name => [$clickSource, $clickMedium]) {
				if ($this->parameter($query, $name) !== '') {
					$source = $clickSource;
					$medium = $clickMedium;
					$kind = $this->kindOfSource($source, $kind);
					break;
				}
			}
			if ($campaign !== '' && $medium === TTrafficSource::NONE) {
				$medium = static::NOT_SET;
			}
		}
		$utmTerm = $this->parameter($query, 'utm_term');
		return new TTrafficSource(
			$source,
			$medium,
			$this->channelOf($source, $medium, $kind),
			$campaign,
			$utmTerm !== '' ? $utmTerm : $term,
			$this->parameter($query, 'utm_content'),
			$host,
			$path
		);
	}

	/**
	 * @param string $referrer the `Referer` header
	 * @return array{string, string, array<mixed>} the lowercase host, the path and the query parameters; an empty host for a referrer that is no http(s) URL
	 */
	protected function parseReferrer(string $referrer): array
	{
		$referrer = \trim($referrer);
		if ($referrer === '' || \preg_match('/^https?:\/\//i', $referrer) !== 1) {
			// android-app://com.google.android.gm names an application; its package is the host.
			if (\preg_match('/^android-app:\/\/([\w.]+)/i', $referrer, $match) === 1) {
				return [$this->clean(\strtolower($match[1])), '', []];
			}
			return ['', '', []];
		}
		$parts = \parse_url($referrer);
		if (!\is_array($parts) || !isset($parts['host'])) {
			return ['', '', []];
		}
		$query = [];
		if (isset($parts['query'])) {
			\parse_str($parts['query'], $query);
		}
		return [
			$this->clean(\strtolower($parts['host'])),
			$this->clean($parts['path'] ?? '/', 255),
			$query,
		];
	}

	/**
	 * @param string $host the host of a referrer, lowercase
	 * @param string[] $ownHosts the hosts of the site
	 * @return bool whether the host is one of the site's, with or without `www.`
	 */
	protected function isOwnHost(string $host, array $ownHosts): bool
	{
		$bare = $this->stripWww($host);
		foreach ($ownHosts as $own) {
			$own = \strtolower(\trim((string) $own));
			// A host given with a port names the same site as the host alone.
			$own = (string) \preg_replace('/:\d+$/', '', $own);
			if ($own !== '' && $this->stripWww($own) === $bare) {
				return true;
			}
		}
		return false;
	}

	/**
	 * @param string $host the host of an external referrer, lowercase; empty without one
	 * @param array<mixed> $query the query parameters of the referrer
	 * @return array{string, string, string, string} the source, the medium, the kind of source (`search`, `social`, `video`, `assistant`, `email`, `referral`, or empty) and the search phrase
	 */
	protected function classifyReferrer(string $host, array $query): array
	{
		if ($host === '') {
			return [TTrafficSource::DIRECT, TTrafficSource::NONE, '', ''];
		}
		if (($name = $this->matchHost($host, static::ASSISTANTS)) !== null) {
			return [$name, 'assistant', 'assistant', ''];
		}
		if (($name = $this->matchHost($host, static::MAIL_CLIENTS)) !== null) {
			return [$name, 'email', 'email', ''];
		}
		if (\str_starts_with($host, 'com.google.android.gm')) {
			return ['gmail', 'email', 'email', ''];
		}
		if (\preg_match(static::GOOGLE_PATTERN, $host) === 1 || \str_starts_with($host, 'com.google.android.googlequicksearchbox')) {
			return ['google', 'organic', 'search', $this->parameter($query, 'q')];
		}
		if (($engine = $this->matchHost($host, static::SEARCH_ENGINES)) !== null) {
			return [$engine[0], 'organic', 'search', $this->parameter($query, $engine[1])];
		}
		if (($name = $this->matchHost($host, static::SOCIAL_NETWORKS)) !== null) {
			return [$name, 'social', 'social', ''];
		}
		if (($name = $this->matchHost($host, static::VIDEO_SITES)) !== null) {
			return [$name, 'video', 'video', ''];
		}
		return [$this->stripWww($host), 'referral', 'referral', ''];
	}

	/**
	 * @param string $source a source a campaign names
	 * @param string $kind the kind the referrer gave
	 * @return string the kind of the named source where a table knows it, else the given kind
	 */
	protected function kindOfSource(string $source, string $kind): string
	{
		if ($source === 'google' || \in_array($source, \array_column(static::SEARCH_ENGINES, 0), true)) {
			return 'search';
		}
		if (\in_array($source, static::SOCIAL_NETWORKS, true)) {
			return 'social';
		}
		if (\in_array($source, static::VIDEO_SITES, true)) {
			return 'video';
		}
		// An assistant names itself by its host: ChatGPT adds `utm_source=chatgpt.com` to the links it gives.
		if (\in_array($source, static::ASSISTANTS, true) || $this->matchHost($source, static::ASSISTANTS) !== null) {
			return 'assistant';
		}
		return $kind;
	}

	/**
	 * Groups a source and a medium into a channel.
	 * @param string $source the source, lowercase
	 * @param string $medium the medium, lowercase
	 * @param string $kind the kind of source: `search`, `social`, `video`, `assistant`, `email`, `referral`, or empty
	 * @return string the channel, a {@see TAnalyticsChannel} value
	 */
	public function channelOf(string $source, string $medium, string $kind = ''): string
	{
		if ($medium === TTrafficSource::NONE) {
			return TAnalyticsChannel::Direct;
		}
		$paid = \preg_match(static::PAID_PATTERN, $medium) === 1;
		if ($paid && $kind === 'search') {
			return TAnalyticsChannel::PaidSearch;
		}
		if ($paid && ($kind === 'social' || \str_contains($medium, 'social'))) {
			return TAnalyticsChannel::PaidSocial;
		}
		// `cpm` is a paid medium and a display medium: it is Display unless a search engine or a social network sells it.
		if (\in_array($medium, ['display', 'banner', 'expandable', 'interstitial', 'cpm'], true)) {
			return TAnalyticsChannel::Display;
		}
		if ($paid) {
			return TAnalyticsChannel::PaidOther;
		}
		if (\in_array($medium, ['email', 'e-mail', 'e_mail', 'e mail', 'newsletter'], true) || \in_array($source, ['email', 'e-mail', 'e_mail', 'e mail'], true)) {
			return TAnalyticsChannel::Email;
		}
		if ($medium === 'affiliate' || $medium === 'affiliates') {
			return TAnalyticsChannel::Affiliates;
		}
		if ($medium === 'sms' || $source === 'sms') {
			return TAnalyticsChannel::Sms;
		}
		if ($medium === 'audio' || $medium === 'podcast') {
			return TAnalyticsChannel::Audio;
		}
		if (\str_ends_with($medium, 'push') || \str_contains($medium, 'mobile') || \str_contains($medium, 'notification')) {
			return TAnalyticsChannel::Push;
		}
		if ($medium === 'assistant' || $kind === 'assistant') {
			return TAnalyticsChannel::Assistant;
		}
		if ($medium === 'organic' || $kind === 'search') {
			return TAnalyticsChannel::OrganicSearch;
		}
		if (\in_array($medium, ['social', 'social-network', 'social-media', 'sm', 'social network', 'social media'], true) || $kind === 'social') {
			return TAnalyticsChannel::OrganicSocial;
		}
		if ($medium === 'video' || $kind === 'video') {
			return TAnalyticsChannel::OrganicVideo;
		}
		if (\in_array($medium, ['referral', 'app', 'link'], true)) {
			return TAnalyticsChannel::Referral;
		}
		return TAnalyticsChannel::Other;
	}

	/**
	 * @template T
	 * @param string $host a lowercase host
	 * @param array<string, T> $table host suffix => value
	 * @return ?T the value of the first key that is the host or a parent domain of it
	 */
	protected function matchHost(string $host, array $table): mixed
	{
		foreach ($table as $suffix => $value) {
			if ($host === $suffix || \str_ends_with($host, '.' . $suffix)) {
				return $value;
			}
		}
		return null;
	}

	/**
	 * @param array<mixed> $query query parameters
	 * @param string $name a parameter name
	 * @return string the parameter as trimmed text without control characters, cut to {@see MAX_LENGTH}; empty when absent or no string
	 */
	protected function parameter(array $query, string $name): string
	{
		$value = $query[$name] ?? '';
		return \is_string($value) ? $this->clean($value) : '';
	}

	/**
	 * @param string $value text from a request
	 * @param ?int $length the longest result, in bytes; null for {@see MAX_LENGTH}
	 * @return string the text as {@see TAnalyticsText::clean()} prepares it
	 */
	protected function clean(string $value, ?int $length = null): string
	{
		return TAnalyticsText::clean($value, $length ?? static::MAX_LENGTH);
	}

	/**
	 * @param string $host a host
	 * @return string the host without a leading `www.`
	 */
	protected function stripWww(string $host): string
	{
		return \str_starts_with($host, 'www.') ? \substr($host, 4) : $host;
	}
}
