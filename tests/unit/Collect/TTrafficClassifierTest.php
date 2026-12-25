<?php

namespace belisoful\Analytics\Test\Unit\Collect;

use belisoful\Analytics\Collect\TAnalyticsChannel;
use belisoful\Analytics\Collect\TTrafficClassifier;
use belisoful\Analytics\Collect\TTrafficSource;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class TTrafficClassifierTest extends TestCase
{
	private const OWN = ['www.example.com'];

	/**
	 * @return array<string, array{array<mixed>, string, string, string, string}> query, referrer, source, medium, channel
	 */
	public static function provideSources(): array
	{
		return [
			// Direct
			'no referrer and no campaign' => [[], '', '(direct)', '(none)', 'Direct'],
			'parameters that are no campaign' => [['page' => '2', 'q' => 'shoes'], '', '(direct)', '(none)', 'Direct'],
			'a referrer on the site' => [[], 'https://www.example.com/pricing', '(direct)', '(none)', 'Direct'],
			'a referrer on the site without www' => [[], 'https://example.com/pricing?x=1', '(direct)', '(none)', 'Direct'],
			'a referrer on the site in capitals' => [[], 'HTTPS://WWW.EXAMPLE.COM/Pricing', '(direct)', '(none)', 'Direct'],
			'a referrer that is no URL' => [[], 'not a url', '(direct)', '(none)', 'Direct'],
			'a referrer of another scheme' => [[], 'ftp://files.example.org/a', '(direct)', '(none)', 'Direct'],
			'a referrer with no host' => [[], 'https:///path', '(direct)', '(none)', 'Direct'],
			'a referrer of an application of another system' => [[], 'ios-app://544007664/vnd.youtube', '(direct)', '(none)', 'Direct'],
			// Organic Search
			'Google' => [[], 'https://www.google.com/', 'google', 'organic', 'Organic Search'],
			'Google with a phrase' => [[], 'https://www.google.com/search?q=prado+php&hl=en', 'google', 'organic', 'Organic Search'],
			'Google in the United Kingdom' => [[], 'https://www.google.co.uk/', 'google', 'organic', 'Organic Search'],
			'Google in Brazil' => [[], 'https://www.google.com.br/', 'google', 'organic', 'Organic Search'],
			'Google in Germany' => [[], 'https://google.de/', 'google', 'organic', 'Organic Search'],
			'the Google application on Android' => [[], 'android-app://com.google.android.googlequicksearchbox/', 'google', 'organic', 'Organic Search'],
			'Bing' => [[], 'https://www.bing.com/search?q=prado', 'bing', 'organic', 'Organic Search'],
			'Yahoo' => [[], 'https://search.yahoo.com/search?p=prado', 'yahoo', 'organic', 'Organic Search'],
			'Yahoo in Japan' => [[], 'https://search.yahoo.co.jp/search?p=prado', 'yahoo', 'organic', 'Organic Search'],
			'Yahoo in the United Kingdom' => [[], 'https://uk.search.yahoo.com/search?p=prado', 'yahoo', 'organic', 'Organic Search'],
			'DuckDuckGo' => [[], 'https://duckduckgo.com/', 'duckduckgo', 'organic', 'Organic Search'],
			'Baidu' => [[], 'https://www.baidu.com/s?wd=prado', 'baidu', 'organic', 'Organic Search'],
			'Yandex' => [[], 'https://yandex.ru/search/?text=prado', 'yandex', 'organic', 'Organic Search'],
			'Ecosia' => [[], 'https://www.ecosia.org/search?q=prado', 'ecosia', 'organic', 'Organic Search'],
			'Brave Search' => [[], 'https://search.brave.com/search?q=prado', 'brave', 'organic', 'Organic Search'],
			'Startpage' => [[], 'https://www.startpage.com/do/search?query=prado', 'startpage', 'organic', 'Organic Search'],
			'Qwant' => [[], 'https://www.qwant.com/?q=prado', 'qwant', 'organic', 'Organic Search'],
			'Naver' => [[], 'https://search.naver.com/search.naver?query=prado', 'naver', 'organic', 'Organic Search'],
			'Kagi' => [[], 'https://kagi.com/search?q=prado', 'kagi', 'organic', 'Organic Search'],
			'a campaign that names a search engine and the medium organic' => [['utm_source' => 'google', 'utm_medium' => 'organic'], '', 'google', 'organic', 'Organic Search'],
			'the medium organic from an unknown source' => [['utm_source' => 'partner', 'utm_medium' => 'organic'], '', 'partner', 'organic', 'Organic Search'],
			'a campaign that names a search engine and no medium' => [['utm_source' => 'bing'], '', 'bing', '(not set)', 'Organic Search'],
			// Paid Search
			'a Google Ads click id' => [['gclid' => 'EAIaIQobChMI'], 'https://www.google.com/', 'google', 'cpc', 'Paid Search'],
			'a Google Ads click id without a referrer' => [['gclid' => 'EAIaIQobChMI'], '', 'google', 'cpc', 'Paid Search'],
			'a Google Ads app click id' => [['gbraid' => '0AAAAAD'], '', 'google', 'cpc', 'Paid Search'],
			'a Google Ads web click id' => [['wbraid' => '0AAAAAD'], '', 'google', 'cpc', 'Paid Search'],
			'a Microsoft Advertising click id' => [['msclkid' => 'abc123'], 'https://www.bing.com/', 'bing', 'cpc', 'Paid Search'],
			'Google with the medium cpc' => [['utm_source' => 'google', 'utm_medium' => 'cpc', 'utm_campaign' => 'brand'], '', 'google', 'cpc', 'Paid Search'],
			'Bing with the medium ppc' => [['utm_source' => 'bing', 'utm_medium' => 'ppc'], '', 'bing', 'ppc', 'Paid Search'],
			'DuckDuckGo with the medium paid-search' => [['utm_source' => 'duckduckgo', 'utm_medium' => 'paid-search'], '', 'duckduckgo', 'paid-search', 'Paid Search'],
			'the medium cpc and a referrer on a search engine' => [['utm_medium' => 'cpc'], 'https://www.google.com/', 'google', 'cpc', 'Paid Search'],
			'Google with the medium cpm' => [['utm_source' => 'google', 'utm_medium' => 'cpm'], '', 'google', 'cpm', 'Paid Search'],
			'a source and medium in capitals' => [['utm_source' => 'Google', 'utm_medium' => 'CPC'], '', 'google', 'cpc', 'Paid Search'],
			// Organic Social
			'Facebook' => [[], 'https://www.facebook.com/', 'facebook', 'social', 'Organic Social'],
			'the Facebook link shim' => [[], 'https://l.facebook.com/l.php?u=https%3A%2F%2Fwww.example.com', 'facebook', 'social', 'Organic Social'],
			'the mobile Facebook site' => [[], 'https://m.facebook.com/', 'facebook', 'social', 'Organic Social'],
			'Instagram' => [[], 'https://l.instagram.com/', 'instagram', 'social', 'Organic Social'],
			'the link shortener of X' => [[], 'https://t.co/AbCdEf', 'twitter', 'social', 'Organic Social'],
			'X' => [[], 'https://x.com/', 'twitter', 'social', 'Organic Social'],
			'LinkedIn' => [[], 'https://www.linkedin.com/feed/', 'linkedin', 'social', 'Organic Social'],
			'the link shortener of LinkedIn' => [[], 'https://lnkd.in/abc', 'linkedin', 'social', 'Organic Social'],
			'Reddit' => [[], 'https://old.reddit.com/r/php/', 'reddit', 'social', 'Organic Social'],
			'Pinterest' => [[], 'https://www.pinterest.com/pin/1/', 'pinterest', 'social', 'Organic Social'],
			'TikTok' => [[], 'https://www.tiktok.com/', 'tiktok', 'social', 'Organic Social'],
			'Bluesky' => [[], 'https://bsky.app/', 'bluesky', 'social', 'Organic Social'],
			'Hacker News' => [[], 'https://news.ycombinator.com/item?id=1', 'hackernews', 'social', 'Organic Social'],
			'Telegram' => [[], 'https://t.me/channel', 'telegram', 'social', 'Organic Social'],
			'a Facebook click id' => [['fbclid' => 'IwAR0abc'], '', 'facebook', 'social', 'Organic Social'],
			'an Instagram share id' => [['igshid' => 'abc'], '', 'instagram', 'social', 'Organic Social'],
			'a campaign that names a social network' => [['utm_source' => 'facebook', 'utm_medium' => 'social'], '', 'facebook', 'social', 'Organic Social'],
			'a social network with a medium of its own' => [['utm_source' => 'linkedin', 'utm_medium' => 'post'], '', 'linkedin', 'post', 'Organic Social'],
			'the medium social-media from an unknown source' => [['utm_source' => 'buffer', 'utm_medium' => 'social-media'], '', 'buffer', 'social-media', 'Organic Social'],
			// Paid Social
			'Facebook with the medium paid' => [['utm_source' => 'facebook', 'utm_medium' => 'paid'], '', 'facebook', 'paid', 'Paid Social'],
			'Facebook with the medium cpc' => [['utm_source' => 'facebook', 'utm_medium' => 'cpc'], 'https://l.facebook.com/', 'facebook', 'cpc', 'Paid Social'],
			'LinkedIn with the medium paid_social' => [['utm_source' => 'linkedin', 'utm_medium' => 'paid_social'], '', 'linkedin', 'paid_social', 'Paid Social'],
			'the medium paid-social from an unknown source' => [['utm_source' => 'adroll', 'utm_medium' => 'paid-social'], '', 'adroll', 'paid-social', 'Paid Social'],
			'a TikTok click id' => [['ttclid' => 'E.C.P.abc'], '', 'tiktok', 'paid-social', 'Paid Social'],
			'an X click id' => [['twclid' => '2-abc'], 'https://t.co/', 'twitter', 'paid-social', 'Paid Social'],
			'a LinkedIn click id' => [['li_fat_id' => 'abc-def'], '', 'linkedin', 'paid-social', 'Paid Social'],
			'the medium cpc and a referrer on a social network' => [['utm_medium' => 'cpc'], 'https://www.facebook.com/', 'facebook', 'cpc', 'Paid Social'],
			// Organic Video
			'YouTube' => [[], 'https://www.youtube.com/watch?v=abc', 'youtube', 'video', 'Organic Video'],
			'the link shortener of YouTube' => [[], 'https://youtu.be/abc', 'youtube', 'video', 'Organic Video'],
			'Vimeo' => [[], 'https://vimeo.com/1234', 'vimeo', 'video', 'Organic Video'],
			'Twitch' => [[], 'https://www.twitch.tv/somebody', 'twitch', 'video', 'Organic Video'],
			'a campaign that names a video site' => [['utm_source' => 'youtube', 'utm_medium' => 'description'], '', 'youtube', 'description', 'Organic Video'],
			'the medium video from an unknown source' => [['utm_source' => 'partner', 'utm_medium' => 'video'], '', 'partner', 'video', 'Organic Video'],
			// AI Assistant
			'ChatGPT' => [[], 'https://chatgpt.com/', 'chatgpt', 'assistant', 'AI Assistant'],
			'the first host of ChatGPT' => [[], 'https://chat.openai.com/', 'chatgpt', 'assistant', 'AI Assistant'],
			'Claude' => [[], 'https://claude.ai/chat/abc', 'claude', 'assistant', 'AI Assistant'],
			'Perplexity' => [[], 'https://www.perplexity.ai/search/abc', 'perplexity', 'assistant', 'AI Assistant'],
			'Gemini, which is on a host of Google' => [[], 'https://gemini.google.com/app', 'gemini', 'assistant', 'AI Assistant'],
			'Copilot' => [[], 'https://copilot.microsoft.com/', 'copilot', 'assistant', 'AI Assistant'],
			'the source ChatGPT adds to its links' => [['utm_source' => 'chatgpt.com'], '', 'chatgpt.com', '(not set)', 'AI Assistant'],
			'the source ChatGPT adds, with its referrer' => [['utm_source' => 'chatgpt.com'], 'https://chatgpt.com/', 'chatgpt.com', '(not set)', 'AI Assistant'],
			'a campaign that names an assistant' => [['utm_source' => 'perplexity', 'utm_medium' => 'referral'], '', 'perplexity', 'referral', 'AI Assistant'],
			'the medium assistant from an unknown source' => [['utm_source' => 'acme-ai', 'utm_medium' => 'assistant'], '', 'acme-ai', 'assistant', 'AI Assistant'],
			// Email
			'Gmail' => [[], 'https://mail.google.com/mail/u/0/', 'gmail', 'email', 'Email'],
			'the Gmail application on Android' => [[], 'android-app://com.google.android.gm/', 'gmail', 'email', 'Email'],
			'Outlook' => [[], 'https://outlook.live.com/mail/0/', 'outlook', 'email', 'Email'],
			'Outlook of an organization' => [[], 'https://outlook.office365.com/', 'outlook', 'email', 'Email'],
			'Yahoo Mail, which is on a host of Yahoo' => [[], 'https://mail.yahoo.com/d/folders/1', 'yahoo-mail', 'email', 'Email'],
			'Proton Mail' => [[], 'https://mail.proton.me/', 'proton-mail', 'email', 'Email'],
			'a newsletter' => [['utm_source' => 'newsletter', 'utm_medium' => 'email', 'utm_campaign' => 'spring-sale'], '', 'newsletter', 'email', 'Email'],
			'a newsletter opened in Gmail' => [['utm_source' => 'newsletter', 'utm_medium' => 'email'], 'https://mail.google.com/', 'newsletter', 'email', 'Email'],
			'the medium e-mail' => [['utm_source' => 'crm', 'utm_medium' => 'e-mail'], '', 'crm', 'e-mail', 'Email'],
			'the medium newsletter' => [['utm_source' => 'weekly', 'utm_medium' => 'newsletter'], '', 'weekly', 'newsletter', 'Email'],
			'the source email' => [['utm_source' => 'email', 'utm_medium' => 'weekly'], '', 'email', 'weekly', 'Email'],
			'the medium email and no source' => [['utm_medium' => 'email'], '', '(direct)', 'email', 'Email'],
			'a Mailchimp campaign id' => [['mc_cid' => 'abc123', 'mc_eid' => 'def456'], '', 'mailchimp', 'email', 'Email'],
			// Display
			'the medium display' => [['utm_source' => 'adnetwork', 'utm_medium' => 'display'], '', 'adnetwork', 'display', 'Display'],
			'the medium banner' => [['utm_source' => 'partner', 'utm_medium' => 'banner'], '', 'partner', 'banner', 'Display'],
			'the medium cpm' => [['utm_source' => 'adnetwork', 'utm_medium' => 'cpm'], '', 'adnetwork', 'cpm', 'Display'],
			'the medium interstitial' => [['utm_source' => 'app', 'utm_medium' => 'interstitial'], '', 'app', 'interstitial', 'Display'],
			'a Google display click id' => [['dclid' => 'CJ-abc'], '', 'google', 'display', 'Display'],
			// Affiliates
			'the medium affiliate' => [['utm_source' => 'partnerize', 'utm_medium' => 'affiliate'], '', 'partnerize', 'affiliate', 'Affiliates'],
			'the medium affiliates' => [['utm_source' => 'awin', 'utm_medium' => 'affiliates'], '', 'awin', 'affiliates', 'Affiliates'],
			// SMS
			'the medium sms' => [['utm_source' => 'twilio', 'utm_medium' => 'sms'], '', 'twilio', 'sms', 'SMS'],
			'the source sms' => [['utm_source' => 'sms', 'utm_medium' => 'text'], '', 'sms', 'text', 'SMS'],
			// Push
			'the medium push' => [['utm_source' => 'onesignal', 'utm_medium' => 'push'], '', 'onesignal', 'push', 'Push'],
			'the medium web-push' => [['utm_source' => 'onesignal', 'utm_medium' => 'web-push'], '', 'onesignal', 'web-push', 'Push'],
			'the medium notification' => [['utm_source' => 'app', 'utm_medium' => 'notification'], '', 'app', 'notification', 'Push'],
			'the medium mobile' => [['utm_source' => 'app', 'utm_medium' => 'mobile'], '', 'app', 'mobile', 'Push'],
			// Audio
			'the medium podcast' => [['utm_source' => 'spotify', 'utm_medium' => 'podcast'], '', 'spotify', 'podcast', 'Audio'],
			'the medium audio' => [['utm_source' => 'spotify', 'utm_medium' => 'audio'], '', 'spotify', 'audio', 'Audio'],
			// Paid Other
			'the medium cpc from an unknown source' => [['utm_source' => 'adnetwork', 'utm_medium' => 'cpc'], '', 'adnetwork', 'cpc', 'Paid Other'],
			'the medium paid from an unknown source' => [['utm_source' => 'sponsor', 'utm_medium' => 'paid'], '', 'sponsor', 'paid', 'Paid Other'],
			'the medium retargeting' => [['utm_source' => 'criteo', 'utm_medium' => 'retargeting'], '', 'criteo', 'retargeting', 'Paid Other'],
			'the medium cpv on a video site' => [['utm_source' => 'youtube', 'utm_medium' => 'cpv'], '', 'youtube', 'cpv', 'Paid Other'],
			'the medium cpa and a referrer on another site' => [['utm_medium' => 'cpa'], 'https://deals.example.org/', 'deals.example.org', 'cpa', 'Paid Other'],
			// Referral
			'a link on another site' => [[], 'https://www.example.org/articles/42?ref=1#top', 'example.org', 'referral', 'Referral'],
			'a link on a subdomain of another site' => [[], 'http://blog.example.org/', 'blog.example.org', 'referral', 'Referral'],
			'a link on a subdomain of the site' => [[], 'https://blog.example.com/post', 'blog.example.com', 'referral', 'Referral'],
			'a host that only ends like a social network' => [[], 'https://notfacebook.com/', 'notfacebook.com', 'referral', 'Referral'],
			'a host that only ends like the link shortener of X' => [[], 'https://reddit.co/', 'reddit.co', 'referral', 'Referral'],
			'a host that only begins like Google' => [[], 'https://google.example.org/', 'google.example.org', 'referral', 'Referral'],
			'an application on Android' => [[], 'android-app://com.slack/', 'com.slack', 'referral', 'Referral'],
			'the medium referral' => [['utm_source' => 'partner', 'utm_medium' => 'referral'], '', 'partner', 'referral', 'Referral'],
			'the medium link' => [['utm_source' => 'partner', 'utm_medium' => 'link'], '', 'partner', 'link', 'Referral'],
			'the medium app' => [['utm_source' => 'partner', 'utm_medium' => 'app'], '', 'partner', 'app', 'Referral'],
			// Other
			'a medium no channel covers' => [['utm_source' => 'partner', 'utm_medium' => 'qr-code'], '', 'partner', 'qr-code', 'Other'],
			'a source and no medium' => [['utm_source' => 'partner'], '', 'partner', '(not set)', 'Other'],
			'a campaign and nothing else' => [['utm_campaign' => 'spring-sale'], '', '(direct)', '(not set)', 'Other'],
			'a campaign id and nothing else' => [['utm_id' => 'c-42'], '', '(direct)', '(not set)', 'Other'],
			'a medium and no source, from another site' => [['utm_medium' => 'qr-code'], 'https://www.example.org/', 'example.org', 'qr-code', 'Other'],
		];
	}

	/**
	 * @param array<mixed> $query
	 */
	#[DataProvider('provideSources')]
	public function testASessionIsClassified(array $query, string $referrer, string $source, string $medium, string $channel): void
	{
		$result = (new TTrafficClassifier())->classify($query, $referrer, self::OWN);
		$this->assertSame(
			['source' => $source, 'medium' => $medium, 'channel' => $channel],
			['source' => $result->getSource(), 'medium' => $result->getMedium(), 'channel' => $result->getChannel()]
		);
		$this->assertSame($channel === 'Direct', $result->getIsDirect());
	}

	public function testTheProviderReachesEveryChannel(): void
	{
		$reached = \array_unique(\array_column(self::provideSources(), 4));
		$channels = \array_values((new \ReflectionClass(TAnalyticsChannel::class))->getConstants());
		\sort($reached);
		\sort($channels);
		$this->assertSame($channels, $reached);
	}

	public function testTheExampleOfTheClassDocblock(): void
	{
		$source = (new TTrafficClassifier())->classify(
			['utm_source' => 'newsletter', 'utm_medium' => 'email'],
			'https://mail.google.com/',
			['www.example.com']
		);
		$this->assertSame('Email', $source->getChannel());
		$this->assertSame('newsletter', $source->getSource());
		$this->assertSame('email', $source->getMedium());
	}

	public function testClassifyTakesAQueryAlone(): void
	{
		$source = (new TTrafficClassifier())->classify([]);
		$this->assertTrue($source->getIsDirect());
		$this->assertSame(TTrafficSource::DIRECT, $source->getSource());
		$this->assertSame(TTrafficSource::NONE, $source->getMedium());
		$this->assertSame('', $source->getReferrerHost());
		$this->assertSame('', $source->getReferrerPath());
	}

	public function testTheReferrerIsKeptAsItsHostAndItsPathWithoutTheQuery(): void
	{
		$classifier = new TTrafficClassifier();
		$source = $classifier->classify([], 'https://WWW.Example.org/articles/42?ref=1&x=2#top', self::OWN);
		$this->assertSame('www.example.org', $source->getReferrerHost());
		$this->assertSame('/articles/42', $source->getReferrerPath());
		$this->assertSame('example.org', $source->getSource());

		$source = $classifier->classify([], 'https://www.example.org', self::OWN);
		$this->assertSame('www.example.org', $source->getReferrerHost());
		$this->assertSame('/', $source->getReferrerPath());

		$source = $classifier->classify([], '  https://user:secret@www.example.org:8443/a  ', self::OWN);
		$this->assertSame('www.example.org', $source->getReferrerHost());
		$this->assertSame('/a', $source->getReferrerPath());

		$source = $classifier->classify([], 'android-app://com.google.android.gm/', self::OWN);
		$this->assertSame('com.google.android.gm', $source->getReferrerHost());
		$this->assertSame('', $source->getReferrerPath());
	}

	public function testACampaignKeepsTheReferrerItCameThrough(): void
	{
		$source = (new TTrafficClassifier())->classify(['utm_source' => 'newsletter', 'utm_medium' => 'email'], 'https://mail.google.com/mail/u/0/', self::OWN);
		$this->assertSame('mail.google.com', $source->getReferrerHost());
		$this->assertSame('/mail/u/0/', $source->getReferrerPath());
	}

	public function testAReferrerOnTheSiteIsNotKept(): void
	{
		$classifier = new TTrafficClassifier();
		foreach (['https://www.example.com/pricing', 'https://example.com/pricing', 'http://EXAMPLE.com:8080/pricing'] as $referrer) {
			$source = $classifier->classify([], $referrer, self::OWN);
			$this->assertSame('', $source->getReferrerHost(), $referrer);
			$this->assertSame('', $source->getReferrerPath(), $referrer);
			$this->assertTrue($source->getIsDirect(), $referrer);
		}
	}

	public function testTheHostsOfTheSiteAreReadWithOrWithoutWwwPortAndCapitals(): void
	{
		$classifier = new TTrafficClassifier();
		foreach ([['example.com'], ['WWW.Example.COM'], [' www.example.com '], ['www.example.com:8443'], ['other.test', '', 'example.com:80']] as $own) {
			$this->assertTrue($classifier->classify([], 'https://www.example.com/a', $own)->getIsDirect(), \implode(',', $own));
			$this->assertTrue($classifier->classify([], 'https://example.com/a', $own)->getIsDirect(), \implode(',', $own));
		}
		$this->assertFalse($classifier->classify([], 'https://www.example.com/a', [])->getIsDirect());
		$this->assertFalse($classifier->classify([], 'https://www.example.com/a', ['', 'example.org'])->getIsDirect());
		$this->assertFalse($classifier->classify([], 'https://example.com.evil.test/a', ['example.com'])->getIsDirect());
	}

	public function testACampaignOnALinkWithinTheSiteStillCounts(): void
	{
		$source = (new TTrafficClassifier())->classify(['utm_source' => 'banner', 'utm_medium' => 'display'], 'https://www.example.com/', self::OWN);
		$this->assertSame('banner', $source->getSource());
		$this->assertSame('Display', $source->getChannel());
		$this->assertSame('', $source->getReferrerHost());
	}

	public function testAClickIdAfterALinkWithinTheSiteStillCounts(): void
	{
		$source = (new TTrafficClassifier())->classify(['gclid' => 'abc'], 'https://www.example.com/', self::OWN);
		$this->assertSame('google', $source->getSource());
		$this->assertSame('cpc', $source->getMedium());
		$this->assertSame('Paid Search', $source->getChannel());
	}

	public function testACampaignDecidesBeforeAClickId(): void
	{
		$source = (new TTrafficClassifier())->classify(['utm_source' => 'newsletter', 'utm_medium' => 'email', 'gclid' => 'abc', 'fbclid' => 'def'], '', self::OWN);
		$this->assertSame('newsletter', $source->getSource());
		$this->assertSame('email', $source->getMedium());
		$this->assertSame('Email', $source->getChannel());
	}

	public function testAClickIdDecidesBeforeTheReferrer(): void
	{
		$source = (new TTrafficClassifier())->classify(['msclkid' => 'abc'], 'https://www.example.org/deals', self::OWN);
		$this->assertSame('bing', $source->getSource());
		$this->assertSame('cpc', $source->getMedium());
		$this->assertSame('Paid Search', $source->getChannel());
		$this->assertSame('www.example.org', $source->getReferrerHost());
	}

	public function testTheFirstClickIdOfTheTableDecides(): void
	{
		$source = (new TTrafficClassifier())->classify(['fbclid' => 'def', 'gclid' => 'abc'], '', self::OWN);
		$this->assertSame('google', $source->getSource());
	}

	public function testEveryClickIdOfTheTableNamesItsSourceAndMedium(): void
	{
		$classifier = new TTrafficClassifier();
		$read = [];
		foreach (TTrafficClassifier::CLICK_IDS as $name => $expected) {
			$source = $classifier->classify([$name => 'x1']);
			$read[$name] = [$source->getSource(), $source->getMedium()];
			$this->assertFalse($source->getIsDirect(), $name);
		}
		$this->assertSame(TTrafficClassifier::CLICK_IDS, $read);
	}

	public function testTheCampaignTermAndContentAreRead(): void
	{
		$source = (new TTrafficClassifier())->classify([
			'utm_source' => 'google',
			'utm_medium' => 'cpc',
			'utm_campaign' => 'Spring Sale',
			'utm_term' => 'Running Shoes',
			'utm_content' => 'Banner-A',
			'utm_id' => 'c-42',
		]);
		$this->assertSame('Spring Sale', $source->getCampaign());
		$this->assertSame('Running Shoes', $source->getTerm());
		$this->assertSame('Banner-A', $source->getContent());
	}

	public function testTheCampaignIdIsTheCampaignWhenNoNameIsGiven(): void
	{
		$classifier = new TTrafficClassifier();
		$this->assertSame('c-42', $classifier->classify(['utm_source' => 'google', 'utm_id' => 'c-42'])->getCampaign());
		$this->assertSame('', $classifier->classify(['utm_source' => 'google'])->getCampaign());
	}

	public function testACampaignWithAClickIdKeepsTheMediumOfTheClickId(): void
	{
		$source = (new TTrafficClassifier())->classify(['utm_campaign' => 'brand', 'gclid' => 'abc']);
		$this->assertSame('cpc', $source->getMedium());
		$this->assertSame('brand', $source->getCampaign());
	}

	public function testACampaignWithAReferrerKeepsTheMediumOfTheReferrer(): void
	{
		$source = (new TTrafficClassifier())->classify(['utm_campaign' => 'brand'], 'https://www.example.org/');
		$this->assertSame('example.org', $source->getSource());
		$this->assertSame('referral', $source->getMedium());
		$this->assertSame('brand', $source->getCampaign());
		$this->assertSame('Referral', $source->getChannel());
	}

	/**
	 * @return array<string, array{string, string}> referrer, the phrase
	 */
	public static function provideSearchPhrases(): array
	{
		return [
			'Google' => ['https://www.google.com/search?q=prado+php+framework&hl=en', 'prado php framework'],
			'Google without a phrase' => ['https://www.google.com/', ''],
			'Bing' => ['https://www.bing.com/search?q=web+analytics', 'web analytics'],
			'Yahoo' => ['https://search.yahoo.com/search?p=heat+map', 'heat map'],
			'DuckDuckGo' => ['https://duckduckgo.com/?q=caf%C3%A9', 'café'],
			'Baidu' => ['https://www.baidu.com/s?wd=%E5%88%86%E6%9E%90', '分析'],
			'Yandex' => ['https://yandex.com/search/?text=analytics', 'analytics'],
			'Startpage' => ['https://www.startpage.com/do/search?query=prado', 'prado'],
			'Naver' => ['https://search.naver.com/search.naver?query=prado', 'prado'],
			'the parameter of another engine is no phrase' => ['https://www.bing.com/search?p=prado', ''],
			'a phrase that is a list is no phrase' => ['https://www.google.com/search?q[]=prado', ''],
			'a phrase in bytes that are no UTF-8 is no phrase' => ['https://www.google.com/search?q=caf%E9', ''],
			'a phrase with control characters' => ['https://www.google.com/search?q=a%0D%0Ab', 'a b'],
			'a site that is no search engine has no phrase' => ['https://www.example.org/search?q=prado', ''],
		];
	}

	#[DataProvider('provideSearchPhrases')]
	public function testTheSearchPhraseOfTheReferrerIsTheTerm(string $referrer, string $phrase): void
	{
		$this->assertSame($phrase, (new TTrafficClassifier())->classify([], $referrer)->getTerm());
	}

	public function testTheTermOfTheCampaignDecidesBeforeTheSearchPhrase(): void
	{
		$classifier = new TTrafficClassifier();
		$referrer = 'https://www.google.com/search?q=prado';
		$this->assertSame('paid keyword', $classifier->classify(['gclid' => 'a', 'utm_term' => 'paid keyword'], $referrer)->getTerm());
		$this->assertSame('prado', $classifier->classify(['gclid' => 'a'], $referrer)->getTerm());
	}

	public function testAParameterThatIsNoTextIsIgnored(): void
	{
		$source = (new TTrafficClassifier())->classify([
			'utm_source' => ['google'],
			'utm_medium' => 7,
			'utm_campaign' => null,
			'utm_term' => 1.5,
			'utm_content' => true,
			'gclid' => ['abc'],
		]);
		$this->assertSame('(direct)', $source->getSource());
		$this->assertSame('(none)', $source->getMedium());
		$this->assertSame('', $source->getCampaign());
		$this->assertSame('', $source->getTerm());
		$this->assertSame('', $source->getContent());
		$this->assertTrue($source->getIsDirect());
	}

	public function testAnEmptyParameterIsIgnored(): void
	{
		$source = (new TTrafficClassifier())->classify(['utm_source' => '', 'utm_medium' => '  ', 'gclid' => '', 'utm_campaign' => "\t"]);
		$this->assertTrue($source->getIsDirect());
		$this->assertSame('', $source->getCampaign());
	}

	public function testParametersAreCleanedAndCutTo128Bytes(): void
	{
		$this->assertSame(128, TTrafficClassifier::MAX_LENGTH);
		$source = (new TTrafficClassifier())->classify([
			'utm_source' => "  News\x00letter  ",
			'utm_medium' => "E\tMail",
			'utm_campaign' => \str_repeat('é', 100),
			'utm_term' => \str_repeat('t', 200),
			'utm_content' => "bad\xFFbytes",
		]);
		$this->assertSame('news letter', $source->getSource());
		$this->assertSame('e mail', $source->getMedium());
		$this->assertSame('Email', $source->getChannel());
		$this->assertSame(\str_repeat('é', 64), $source->getCampaign());
		$this->assertSame(\str_repeat('t', 128), $source->getTerm());
		$this->assertSame('', $source->getContent());
	}

	public function testALongReferrerIsCutToItsColumns(): void
	{
		$host = \str_repeat('a', 60) . '.' . \str_repeat('b', 60) . '.' . \str_repeat('c', 60) . '.example.org';
		$source = (new TTrafficClassifier())->classify([], 'https://' . $host . '/' . \str_repeat('p', 400));
		$this->assertSame(\substr($host, 0, 128), $source->getReferrerHost());
		$this->assertSame('/' . \str_repeat('p', 254), $source->getReferrerPath());
		$this->assertLessThanOrEqual(128, \strlen($source->getSource()));
	}

	/**
	 * @return array<string, array{string, string, string, string}> source, medium, kind, channel
	 */
	public static function provideChannels(): array
	{
		return [
			'the medium (none) is direct whatever the source' => ['google', '(none)', 'search', 'Direct'],
			'paid from a search engine' => ['google', 'cpc', 'search', 'Paid Search'],
			'paid from a social network' => ['facebook', 'cpc', 'social', 'Paid Social'],
			'a paid medium that names social' => ['x', 'paidsocial', '', 'Paid Social'],
			'paid from a video site' => ['youtube', 'cpv', 'video', 'Paid Other'],
			'paid from an assistant' => ['chatgpt', 'paid', 'assistant', 'Paid Other'],
			'paid with no kind' => ['x', 'ppc', '', 'Paid Other'],
			'cpm with no kind' => ['x', 'cpm', '', 'Display'],
			'cpm from a search engine' => ['google', 'cpm', 'search', 'Paid Search'],
			'cpm from a social network' => ['facebook', 'cpm', 'social', 'Paid Social'],
			'display from a search engine' => ['google', 'display', 'search', 'Display'],
			'expandable' => ['x', 'expandable', '', 'Display'],
			'email from a search engine' => ['google', 'email', 'search', 'Email'],
			'the source e_mail' => ['e_mail', 'x', '', 'Email'],
			'the medium e mail' => ['x', 'e mail', '', 'Email'],
			'affiliate from a social network' => ['facebook', 'affiliate', 'social', 'Affiliates'],
			'sms' => ['x', 'sms', '', 'SMS'],
			'audio' => ['x', 'audio', '', 'Audio'],
			'a medium that ends in push' => ['x', 'app-push', '', 'Push'],
			'a medium that only begins with push' => ['x', 'pushy', '', 'Other'],
			'a medium that names mobile' => ['x', 'mobile-app', '', 'Push'],
			'a medium that names notification' => ['x', 'in-app-notification', '', 'Push'],
			'the medium assistant' => ['x', 'assistant', '', 'AI Assistant'],
			'the kind assistant' => ['chatgpt', 'referral', 'assistant', 'AI Assistant'],
			'the medium organic' => ['x', 'organic', '', 'Organic Search'],
			'the kind search' => ['google', 'referral', 'search', 'Organic Search'],
			'the medium social' => ['x', 'social', '', 'Organic Social'],
			'the medium sm' => ['x', 'sm', '', 'Organic Social'],
			'the medium social network' => ['x', 'social network', '', 'Organic Social'],
			'the kind social' => ['facebook', 'referral', 'social', 'Organic Social'],
			'the medium video' => ['x', 'video', '', 'Organic Video'],
			'the kind video' => ['youtube', 'referral', 'video', 'Organic Video'],
			'the medium referral' => ['example.org', 'referral', 'referral', 'Referral'],
			'the medium referral with no kind' => ['example.org', 'referral', '', 'Referral'],
			'the medium app' => ['x', 'app', '', 'Referral'],
			'the medium link' => ['x', 'link', '', 'Referral'],
			'the medium (not set)' => ['x', '(not set)', '', 'Other'],
			'a medium of its own from a mail client' => ['gmail', 'x', 'email', 'Other'],
			'an empty medium' => ['x', '', '', 'Other'],
		];
	}

	#[DataProvider('provideChannels')]
	public function testChannelOfGroupsASourceAndAMedium(string $source, string $medium, string $kind, string $channel): void
	{
		$this->assertSame($channel, (new TTrafficClassifier())->channelOf($source, $medium, $kind));
	}

	public function testChannelOfTakesNoKind(): void
	{
		$classifier = new TTrafficClassifier();
		$this->assertSame('Paid Other', $classifier->channelOf('google', 'cpc'));
		$this->assertSame('Other', $classifier->channelOf('google', 'x'));
		$this->assertSame('Direct', $classifier->channelOf('(direct)', '(none)'));
	}

	public function testEveryHostOfTheTablesIsReadWithItsSubdomains(): void
	{
		$classifier = new TTrafficClassifier();
		$tables = [
			'assistant' => TTrafficClassifier::ASSISTANTS,
			'email' => TTrafficClassifier::MAIL_CLIENTS,
			'organic' => \array_map(fn (array $engine): string => $engine[0], TTrafficClassifier::SEARCH_ENGINES),
			'social' => TTrafficClassifier::SOCIAL_NETWORKS,
			'video' => TTrafficClassifier::VIDEO_SITES,
		];
		$expected = [];
		$read = [];
		foreach ($tables as $medium => $table) {
			foreach ($table as $host => $name) {
				foreach ([$host, 'sub.' . $host] as $referrerHost) {
					$expected[$referrerHost] = [$name, $medium];
					$source = $classifier->classify([], 'https://' . $referrerHost . '/');
					$read[$referrerHost] = [$source->getSource(), $source->getMedium()];
				}
			}
		}
		$this->assertSame($expected, $read);
	}

	public function testASubclassExtendsTheTables(): void
	{
		$classifier = new ExtendedTrafficClassifier();
		$read = fn (TTrafficSource $source): array => [$source->getSource(), $source->getMedium(), $source->getChannel()];

		$source = $classifier->classify([], 'https://search.acme.test/?find=prado');
		$this->assertSame(['acme', 'organic', 'Organic Search'], $read($source));
		$this->assertSame('prado', $source->getTerm());
		$this->assertSame(['acmebook', 'social', 'Organic Social'], $read($classifier->classify([], 'https://social.acme.test/')));
		$this->assertSame(['acmetube', 'video', 'Organic Video'], $read($classifier->classify([], 'https://video.acme.test/')));
		$this->assertSame(['acmegpt', 'assistant', 'AI Assistant'], $read($classifier->classify([], 'https://ai.acme.test/')));
		$this->assertSame(['acmemail', 'email', 'Email'], $read($classifier->classify([], 'https://mail.acme.test/')));
		$this->assertSame(['acmebook', 'cpc', 'Paid Social'], $read($classifier->classify(['acmeclid' => '1'])));
		$this->assertSame(['acme', 'sponsored', 'Paid Search'], $read($classifier->classify(['utm_source' => 'acme', 'utm_medium' => 'sponsored'])));
		$this->assertSame(['acmetube', '(unknown)', 'Organic Video'], $read($classifier->classify(['utm_source' => 'acmetube'])));
		$this->assertSame(['(direct)', '(unknown)', 'Other'], $read($classifier->classify(['utm_campaign' => 'x'])));
		$this->assertSame(['ai.acme.test', '(unknown)', 'AI Assistant'], $read($classifier->classify(['utm_source' => 'ai.acme.test'])));
		// The tables of the parent still apply.
		$this->assertSame(['google', 'organic', 'Organic Search'], $read($classifier->classify([], 'https://www.google.com/')));
	}

	public function testASubclassSetsTheLengthValuesAreCutTo(): void
	{
		$source = (new ShortTrafficClassifier())->classify(['utm_source' => 'newsletter-spring', 'utm_medium' => 'email', 'utm_campaign' => 'a-long-campaign'], '', []);
		$this->assertSame('newslett', $source->getSource());
		$this->assertSame('a-long-c', $source->getCampaign());
	}
}
