<?php

namespace belisoful\Analytics\Test\Unit\Collect;

use belisoful\Analytics\Collect\TAnalyticsDevice;
use belisoful\Analytics\Collect\TUserAgent;
use belisoful\Analytics\Collect\TUserAgentParser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class TUserAgentParserTest extends TestCase
{
	private const CHROME_WINDOWS = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.0.0 Safari/537.36';

	private const CHROME_MAC = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.0.0 Safari/537.36';

	private const CHROME_LINUX = 'Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.0.0 Safari/537.36';

	private const CHROME_ANDROID = 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.0.0 Mobile Safari/537.36';

	private const CHROME_ANDROID_TABLET = 'Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.0.0 Safari/537.36';

	/**
	 * @return array<string, array{string, string, string, string, string, string}> user agent, browser, version, os, os version, device
	 */
	public static function provideBrowsers(): array
	{
		return [
			// Windows
			'Chrome on Windows 10' => [self::CHROME_WINDOWS, 'Chrome', '126', 'Windows', '10', 'desktop'],
			'Edge on Windows 10' => [self::CHROME_WINDOWS . ' Edg/126.0.0.0', 'Edge', '126', 'Windows', '10', 'desktop'],
			'Firefox on Windows 10' => ['Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:127.0) Gecko/20100101 Firefox/127.0', 'Firefox', '127', 'Windows', '10', 'desktop'],
			'Opera on Windows 10' => ['Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/125.0.0.0 Safari/537.36 OPR/111.0.0.0', 'Opera', '111', 'Windows', '10', 'desktop'],
			'Vivaldi on Windows 10' => ['Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/98.0.4758.102 Safari/537.36 Vivaldi/4.3', 'Vivaldi', '4', 'Windows', '10', 'desktop'],
			'Yandex on Windows 10' => ['Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0.0.0 YaBrowser/24.6.0.0 Safari/537.36', 'Yandex', '24', 'Windows', '10', 'desktop'],
			'the first Edge on Windows 10' => ['Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/70.0.3538.102 Safari/537.36 Edge/18.19042', 'Edge', '18', 'Windows', '10', 'desktop'],
			'Internet Explorer 11 on Windows 7' => ['Mozilla/5.0 (Windows NT 6.1; WOW64; Trident/7.0; rv:11.0) like Gecko', 'Internet Explorer', '11', 'Windows', '7', 'desktop'],
			'Internet Explorer 9 on Windows Vista' => ['Mozilla/5.0 (compatible; MSIE 9.0; Windows NT 6.0; Trident/5.0)', 'Internet Explorer', '9', 'Windows', 'Vista', 'desktop'],
			'Internet Explorer 8 on Windows XP' => ['Mozilla/4.0 (compatible; MSIE 8.0; Windows NT 5.1; Trident/4.0)', 'Internet Explorer', '8', 'Windows', 'XP', 'desktop'],
			'Chrome on Windows 8.1' => ['Mozilla/5.0 (Windows NT 6.3; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/109.0.0.0 Safari/537.36', 'Chrome', '109', 'Windows', '8.1', 'desktop'],
			'Chrome on Windows 8' => ['Mozilla/5.0 (Windows NT 6.2; WOW64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/109.0.0.0 Safari/537.36', 'Chrome', '109', 'Windows', '8', 'desktop'],
			'a Windows NT version with no product name' => ['Mozilla/5.0 (Windows NT 5.0; rv:10.0) Gecko/20100101 Firefox/10.0', 'Firefox', '10', 'Windows', '5.0', 'desktop'],
			// macOS
			'Safari on macOS' => ['Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.5 Safari/605.1.15', 'Safari', '17', 'macOS', '10.15', 'desktop'],
			'Chrome on macOS' => [self::CHROME_MAC, 'Chrome', '126', 'macOS', '10.15', 'desktop'],
			'Firefox on macOS' => ['Mozilla/5.0 (Macintosh; Intel Mac OS X 10.15; rv:127.0) Gecko/20100101 Firefox/127.0', 'Firefox', '127', 'macOS', '10.15', 'desktop'],
			'Edge on macOS' => [self::CHROME_MAC . ' Edg/126.0.0.0', 'Edge', '126', 'macOS', '10.15', 'desktop'],
			'Opera on macOS' => [self::CHROME_MAC . ' OPR/111.0.0.0', 'Opera', '111', 'macOS', '10.15', 'desktop'],
			'DuckDuckGo on macOS' => ['Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.5 Safari/605.1.15 Ddg/17.5', 'DuckDuckGo', '17', 'macOS', '10.15', 'desktop'],
			// Linux and other desktops
			'Chrome on Linux' => [self::CHROME_LINUX, 'Chrome', '126', 'Linux', '', 'desktop'],
			'Firefox on Ubuntu' => ['Mozilla/5.0 (X11; Ubuntu; Linux x86_64; rv:127.0) Gecko/20100101 Firefox/127.0', 'Firefox', '127', 'Linux', '', 'desktop'],
			'Chromium on Linux' => ['Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Ubuntu Chromium/80.0.3987.87 Safari/537.36', 'Chrome', '80', 'Linux', '', 'desktop'],
			'Firefox on FreeBSD' => ['Mozilla/5.0 (X11; FreeBSD amd64; rv:126.0) Gecko/20100101 Firefox/126.0', 'Firefox', '126', 'FreeBSD', '', 'desktop'],
			'Firefox on OpenBSD' => ['Mozilla/5.0 (X11; OpenBSD amd64; rv:126.0) Gecko/20100101 Firefox/126.0', 'Firefox', '126', 'OpenBSD', '', 'desktop'],
			'Chrome on ChromeOS' => ['Mozilla/5.0 (X11; CrOS x86_64 14541.0.0) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.0.0 Safari/537.36', 'Chrome', '126', 'ChromeOS', '', 'desktop'],
			'classic Opera on Windows' => ['Opera/9.80 (Windows NT 6.1; WOW64) Presto/2.12.388 Version/12.18', 'Opera', '9', 'Windows', '7', 'desktop'],
			// Android
			'Chrome on an Android phone' => [self::CHROME_ANDROID, 'Chrome', '126', 'Android', '10', 'mobile'],
			'Chrome on an Android tablet' => ['Mozilla/5.0 (Linux; Android 13; SM-X700) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.0.0 Safari/537.36', 'Chrome', '126', 'Android', '13', 'tablet'],
			'Chrome on a Galaxy Tab' => ['Mozilla/5.0 (Linux; Android 9; SM-T510) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.0.0 Safari/537.36', 'Chrome', '126', 'Android', '9', 'tablet'],
			'Chrome on a Nexus 7' => ['Mozilla/5.0 (Linux; Android 6.0.1; Nexus 7 Build/MOB30X) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/81.0.4044.138 Safari/537.36', 'Chrome', '81', 'Android', '6', 'tablet'],
			'Samsung Internet on a phone' => ['Mozilla/5.0 (Linux; Android 14; SAMSUNG SM-S918B) AppleWebKit/537.36 (KHTML, like Gecko) SamsungBrowser/25.0 Chrome/121.0.0.0 Mobile Safari/537.36', 'Samsung Internet', '25', 'Android', '14', 'mobile'],
			'Firefox on an Android phone' => ['Mozilla/5.0 (Android 14; Mobile; rv:127.0) Gecko/127.0 Firefox/127.0', 'Firefox', '127', 'Android', '14', 'mobile'],
			'Firefox on an Android tablet' => ['Mozilla/5.0 (Android 14; Tablet; rv:127.0) Gecko/127.0 Firefox/127.0', 'Firefox', '127', 'Android', '14', 'tablet'],
			'Edge on an Android phone' => [self::CHROME_ANDROID . ' EdgA/126.0.0.0', 'Edge', '126', 'Android', '10', 'mobile'],
			'Opera on an Android phone' => ['Mozilla/5.0 (Linux; Android 10; K) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/125.0.0.0 Mobile Safari/537.36 OPR/83.0.0.0', 'Opera', '83', 'Android', '10', 'mobile'],
			'a CUBOT phone, whose maker is no bot' => ['Mozilla/5.0 (Linux; Android 11; CUBOT NOTE 20 PRO) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/96.0.4664.104 Mobile Safari/537.36', 'Chrome', '96', 'Android', '11', 'mobile'],
			'Opera Mini on an Android phone' => ['Opera/9.80 (Android; Opera Mini/36.2.2254/119.132; U; id) Presto/2.12.423 Version/12.16', 'Opera', '9', 'Android', '', 'mobile'],
			'UC Browser on an Android phone' => ['Mozilla/5.0 (Linux; U; Android 10; en-US; RMX2030 Build/QKQ1.200209.002) AppleWebKit/537.36 (KHTML, like Gecko) Version/4.0 Chrome/78.0.3904.108 UCBrowser/13.4.0.1306 Mobile Safari/537.36', 'UC Browser', '13', 'Android', '10', 'mobile'],
			'an Android version of three parts' => ['Mozilla/5.0 (Linux; Android 4.4.2; Nexus 5 Build/KOT49H) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/81.0.4044.138 Mobile Safari/537.36', 'Chrome', '81', 'Android', '4.4', 'mobile'],
			'an Android version that ends in zeros' => ['Mozilla/5.0 (Linux; Android 8.0.0; SM-G950F) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/100.0.4896.127 Mobile Safari/537.36', 'Chrome', '100', 'Android', '8', 'mobile'],
			'the Facebook application on Android' => ['Mozilla/5.0 (Linux; Android 13; Pixel 7 Build/TQ3A.230805.001; wv) AppleWebKit/537.36 (KHTML, like Gecko) Version/4.0 Chrome/116.0.0.0 Mobile Safari/537.36 [FB_IAB/FB4A;FBAV/430.0.0.23.113;]', 'Facebook', '430', 'Android', '13', 'mobile'],
			'the Pinterest application on Android' => ['Mozilla/5.0 (Linux; Android 13; Pixel 7 Build/TQ3A.230805.001; wv) AppleWebKit/537.36 (KHTML, like Gecko) Version/4.0 Chrome/116.0.0.0 Mobile Safari/537.36 [Pinterest/Android]', 'Chrome', '116', 'Android', '13', 'mobile'],
			'the browser of Android before Chrome, which names no browser' => ['Mozilla/5.0 (Linux; U; Android 4.0.3; en-us; GT-I9100 Build/IML74K) AppleWebKit/534.30 (KHTML, like Gecko) Version/4.0 Mobile Safari/534.30', 'Android WebView', '', 'Android', '4', 'mobile'],
			'a Kindle Fire with Silk' => ['Mozilla/5.0 (Linux; Android 9; KFMAWI) AppleWebKit/537.36 (KHTML, like Gecko) Silk/124.4.1 like Chrome/124.0.6367.179 Safari/537.36', 'Silk', '124', 'Android', '9', 'tablet'],
			'a Huawei phone with HarmonyOS' => ['Mozilla/5.0 (Linux; Android 10; HarmonyOS; ANA-AN00; HMSCore 6.6.0.312) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/88.0.4324.93 HuaweiBrowser/12.1.0.303 Mobile Safari/537.36', 'Chrome', '88', 'HarmonyOS', '', 'mobile'],
			// iOS and iPadOS
			'Safari on an iPhone' => ['Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.5 Mobile/15E148 Safari/604.1', 'Safari', '17', 'iOS', '17.5', 'mobile'],
			'Safari on an iPhone with a version of three parts' => ['Mozilla/5.0 (iPhone; CPU iPhone OS 16_7_8 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/16.6 Mobile/15E148 Safari/604.1', 'Safari', '16', 'iOS', '16.7', 'mobile'],
			'Chrome on an iPhone' => ['Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) CriOS/126.0.6478.54 Mobile/15E148 Safari/604.1', 'Chrome', '126', 'iOS', '17.5', 'mobile'],
			'Firefox on an iPhone' => ['Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) FxiOS/127.0 Mobile/15E148 Safari/605.1.15', 'Firefox', '127', 'iOS', '17.5', 'mobile'],
			'Edge on an iPhone' => ['Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.0 EdgiOS/126.0.2592.56 Mobile/15E148 Safari/604.1', 'Edge', '126', 'iOS', '17.5', 'mobile'],
			'Opera on an iPhone' => ['Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.5 Mobile/15E148 Safari/604.1 OPT/4.6.0', 'Opera', '4', 'iOS', '17.5', 'mobile'],
			'DuckDuckGo on an iPhone' => ['Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.5 Mobile/15E148 DuckDuckGo/7 Safari/605.1.15', 'DuckDuckGo', '7', 'iOS', '17.5', 'mobile'],
			'the Instagram application on an iPhone' => ['Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Mobile/15E148 Instagram 337.0.3.23.54 (iPhone15,2; iOS 17_5; en_US; en; scale=3.00; 1179x2556; 609775437)', 'Instagram', '337', 'iOS', '17.5', 'mobile'],
			'the Pinterest application on an iPhone' => ['Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Mobile/15E148 [Pinterest/iOS]', 'WebKit', '', 'iOS', '17.5', 'mobile'],
			'a web view on an iPhone that names no browser' => ['Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Mobile/15E148', 'WebKit', '', 'iOS', '17.5', 'mobile'],
			'Safari on an iPod touch' => ['Mozilla/5.0 (iPod touch; CPU iPhone OS 15_8 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/15.6 Mobile/15E148 Safari/604.1', 'Safari', '15', 'iOS', '15.8', 'mobile'],
			'Safari on an iPad' => ['Mozilla/5.0 (iPad; CPU OS 16_6 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/16.6 Mobile/15E148 Safari/604.1', 'Safari', '16', 'iPadOS', '16.6', 'tablet'],
			'Chrome on an iPad' => ['Mozilla/5.0 (iPad; CPU OS 17_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) CriOS/126.0.6478.54 Mobile/15E148 Safari/604.1', 'Chrome', '126', 'iPadOS', '17.5', 'tablet'],
			// Other phones
			'Internet Explorer on a Windows Phone' => ['Mozilla/5.0 (compatible; MSIE 10.0; Windows Phone 8.0; Trident/6.0; IEMobile/10.0; ARM; Touch; NOKIA; Lumia 920)', 'Internet Explorer', '10', 'Windows Phone', '8', 'mobile'],
			'Edge on Windows 10 Mobile' => ['Mozilla/5.0 (Windows Phone 10.0; Android 6.0.1; Microsoft; Lumia 950) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/52.0.2743.116 Mobile Safari/537.36 Edge/15.15254', 'Edge', '15', 'Windows Phone', '10', 'mobile'],
			'Firefox on KaiOS' => ['Mozilla/5.0 (Mobile; Nokia 8110 4G; rv:48.0) Gecko/48.0 Firefox/48.0 KAIOS/2.5', 'Firefox', '48', 'KaiOS', '2.5', 'mobile'],
			'a BlackBerry 10 phone' => ['Mozilla/5.0 (BB10; Touch) AppleWebKit/537.10+ (KHTML, like Gecko) Version/10.0.9.2372 Mobile Safari/537.10+', 'WebKit', '', '', '', 'mobile'],
			'a BlackBerry PlayBook' => ['Mozilla/5.0 (PlayBook; U; RIM Tablet OS 2.1.0; en-US) AppleWebKit/536.2+ (KHTML, like Gecko) Version/7.2.1.0 Safari/536.2+', 'Safari', '7', '', '', 'tablet'],
			// Televisions and streaming devices
			'a Samsung television with Tizen' => ['Mozilla/5.0 (SMART-TV; Linux; Tizen 5.0) AppleWebKit/537.36 (KHTML, like Gecko) SamsungBrowser/2.2 Chrome/63.0.3239.84 TV Safari/537.36', 'Samsung Internet', '2', 'Tizen', '5', 'tv'],
			'a Samsung television that names only Tizen and TV' => ['Mozilla/5.0 (Linux; Tizen 6.5) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/85.0.4183.93 TV Safari/537.36', 'Chrome', '85', 'Tizen', '6.5', 'tv'],
			'an LG television with webOS' => ['Mozilla/5.0 (Web0S; Linux/SmartTV) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/79.0.3945.79 Safari/537.36 WebAppManager', 'Chrome', '79', 'webOS', '', 'tv'],
			'a Chromecast' => ['Mozilla/5.0 (X11; Linux armv7l) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/90.0.4430.225 Safari/537.36 CrKey/1.56.500000 DeviceType/Chromecast', 'Chrome', '90', 'Linux', '', 'tv'],
			'a Sony television with Android' => ['Mozilla/5.0 (Linux; Android 10; BRAVIA 4K VH2 Build/QTG3.200305.006.S292; wv) AppleWebKit/537.36 (KHTML, like Gecko) Version/4.0 Chrome/110.0.5481.153 Safari/537.36', 'Chrome', '110', 'Android', '10', 'tv'],
			'a Fire TV of the second generation' => ['Mozilla/5.0 (Linux; Android 5.1.1; AFTT Build/LVY48F) AppleWebKit/537.36 (KHTML, like Gecko) Silk/68.2.6 like Chrome/68.0.3440.85 Safari/537.36', 'Silk', '68', 'Android', '5.1', 'tv'],
			'a Fire TV Stick 4K' => ['Mozilla/5.0 (Linux; Android 7.1.2; AFTMM Build/NS6265) AppleWebKit/537.36 (KHTML, like Gecko) Silk/86.3.20 like Chrome/86.0.4240.198 Safari/537.36', 'Silk', '86', 'Android', '7.1', 'tv'],
			'a Fire TV whose model ends in digits' => ['Mozilla/5.0 (Linux; Android 9; AFTSO001 Build/PS7646; wv) AppleWebKit/537.36 (KHTML, like Gecko) Version/4.0 Chrome/108.0.5359.160 Mobile Safari/537.36', 'Chrome', '108', 'Android', '9', 'tv'],
			'an HbbTV television' => ['Mozilla/5.0 (Linux; U) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/69.0.3497.106 Safari/537.36 HbbTV/1.5.1 (+DRM; Panasonic; SmartTV2021; v6.123; 2021;)', 'Chrome', '69', 'Linux', '', 'tv'],
			// Consoles
			'a PlayStation 5' => ['Mozilla/5.0 (PlayStation; PlayStation 5/2.26) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/13.0 Safari/605.1.15', 'Safari', '13', 'PlayStation', '', 'console'],
			'a PlayStation 4' => ['Mozilla/5.0 (PlayStation 4 11.00) AppleWebKit/605.1.15 (KHTML, like Gecko)', 'WebKit', '', 'PlayStation', '', 'console'],
			'a PlayStation 3' => ['Mozilla/5.0 (PLAYSTATION 3; 4.90)', '', '', 'PlayStation', '', 'console'],
			'a PlayStation Vita' => ['Mozilla/5.0 (PlayStation Vita 3.74) AppleWebKit/537.73 (KHTML, like Gecko) Silk/3.2', 'Silk', '3', 'PlayStation', '', 'console'],
			'an Xbox Series X with Edge' => ['Mozilla/5.0 (Windows NT 10.0; Win64; x64; Xbox; Xbox Series X) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.0.0 Safari/537.36 Edg/126.0.0.0', 'Edge', '126', 'Xbox', '', 'console'],
			'an Xbox One with the first Edge' => ['Mozilla/5.0 (Windows Phone 10.0; Android 4.2.1; Xbox; Xbox One) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/46.0.2486.0 Mobile Safari/537.36 Edge/14.14393', 'Edge', '14', 'Xbox', '', 'console'],
			'an Xbox 360' => ['Mozilla/5.0 (compatible; MSIE 9.0; Windows NT 6.1; Trident/5.0; Xbox)', 'Internet Explorer', '9', 'Xbox', '', 'console'],
			'a Nintendo Switch' => ['Mozilla/5.0 (Nintendo Switch; WifiWebAuthApplet) AppleWebKit/606.4 (KHTML, like Gecko) NF/6.0.1.15.4 NintendoBrowser/5.1.0.20393', 'WebKit', '', 'Nintendo', '', 'console'],
			'a Nintendo Wii U' => ['Mozilla/5.0 (Nintendo WiiU) AppleWebKit/536.30 (KHTML, like Gecko) NX/3.0.4.2.12 NintendoBrowser/4.3.1.11264.US', 'WebKit', '', 'Nintendo', '', 'console'],
			// Applications that name an engine and no browser
			'an application that names nothing known' => ['Mozilla/5.0 (Unknown; Thing)', '', '', '', '', 'desktop'],
		];
	}

	#[DataProvider('provideBrowsers')]
	public function testABrowserIsRead(string $userAgent, string $browser, string $version, string $os, string $osVersion, string $device): void
	{
		$agent = (new TUserAgentParser())->parse($userAgent);
		$this->assertSame(
			['browser' => $browser, 'version' => $version, 'os' => $os, 'osVersion' => $osVersion, 'device' => $device, 'bot' => ''],
			$this->read($agent)
		);
		$this->assertFalse($agent->getIsBot());
	}

	public function testAnApplicationThatNamesItsEngineIsNoAutomatedClient(): void
	{
		$parser = new TUserAgentParser();
		$android = $parser->parse('Dalvik/2.1.0 (Linux; U; Android 13; Pixel 7 Build/TQ3A.230805.001)');
		$this->assertFalse($android->getIsBot());
		$this->assertSame('', $android->getBrowser());
		$this->assertSame('Android', $android->getOs());
		$this->assertSame('13', $android->getOsVersion());
		$apple = $parser->parse('MyApp/3.2 CFNetwork/1474 Darwin/23.0.0');
		$this->assertFalse($apple->getIsBot());
		$this->assertSame('', $apple->getBrowser());
		$this->assertSame('', $apple->getOs());
	}

	/**
	 * @return array<string, array{string, string}> user agent, the name of the automated client
	 */
	public static function provideBots(): array
	{
		return [
			'Googlebot' => ['Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)', 'Googlebot'],
			'Googlebot for smartphones' => ['Mozilla/5.0 (Linux; Android 6.0.1; Nexus 5X Build/MMB29P) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.6478.126 Mobile Safari/537.36 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)', 'Googlebot'],
			'Googlebot Image' => ['Googlebot-Image/1.0', 'Googlebot'],
			'Google-InspectionTool' => ['Mozilla/5.0 (compatible; Google-InspectionTool/1.0;)', 'Google-InspectionTool'],
			'GoogleOther' => ['Mozilla/5.0 (Linux; Android 6.0.1; Nexus 5X Build/MMB29P) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/126.0.0.0 Mobile Safari/537.36 (compatible; GoogleOther)', 'GoogleOther'],
			'AdsBot-Google' => ['AdsBot-Google (+http://www.google.com/adsbot.html)', 'AdsBot-Google'],
			'Google Page Speed Insights' => ['Mozilla/5.0 (Linux; Android 7.0; Moto G (4)) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/109.0.0.0 Mobile Safari/537.36 Google Page Speed Insights', 'Google Page Speed'],
			'Lighthouse' => ['Mozilla/5.0 (Linux; Android 11; moto g power (2022)) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/119.0.0.0 Mobile Safari/537.36 Chrome-Lighthouse', 'Lighthouse'],
			'Bingbot' => ['Mozilla/5.0 (compatible; bingbot/2.0; +http://www.bing.com/bingbot.htm)', 'Bingbot'],
			'BingPreview' => ['Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/112.0.0.0 Safari/537.36 BingPreview/1.0b', 'BingPreview'],
			'Yahoo Slurp' => ['Mozilla/5.0 (compatible; Yahoo! Slurp; http://help.yahoo.com/help/us/ysearch/slurp)', 'Slurp'],
			'DuckDuckBot' => ['DuckDuckBot/1.1; (+http://duckduckgo.com/duckduckbot.html)', 'DuckDuckBot'],
			'Baiduspider' => ['Mozilla/5.0 (compatible; Baiduspider/2.0; +http://www.baidu.com/search/spider.html)', 'Baiduspider'],
			'YandexBot' => ['Mozilla/5.0 (compatible; YandexBot/3.0; +http://yandex.com/bots)', 'YandexBot'],
			'Sogou' => ['Sogou web spider/4.0(+http://www.sogou.com/docs/help/webmasters.htm#07)', 'Sogou'],
			'Applebot' => ['Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_5) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/13.1.1 Safari/605.1.15 (Applebot/0.1; +http://www.apple.com/go/applebot)', 'Applebot'],
			'facebookexternalhit' => ['facebookexternalhit/1.1 (+http://www.facebook.com/externalhit_uatext.php)', 'facebookexternalhit'],
			'meta-externalagent' => ['meta-externalagent/1.1 (+https://developers.facebook.com/docs/sharing/webmasters/crawler)', 'meta-externalagent'],
			'Twitterbot' => ['Twitterbot/1.0', 'Twitterbot'],
			'LinkedInBot' => ['LinkedInBot/1.0 (compatible; Mozilla/5.0; Apache-HttpClient +http://www.linkedin.com)', 'LinkedInBot'],
			'Pinterestbot' => ['Mozilla/5.0 (compatible; Pinterestbot/1.0; +http://www.pinterest.com/bot.html)', 'Pinterestbot'],
			'the first Pinterest crawler' => ['Pinterest/0.2 (+http://www.pinterest.com/bot.html)', 'Bot'],
			'Slackbot' => ['Slackbot-LinkExpanding 1.0 (+https://api.slack.com/robots)', 'Slackbot'],
			'Discordbot' => ['Mozilla/5.0 (compatible; Discordbot/2.0; +https://discordapp.com)', 'Discordbot'],
			'TelegramBot' => ['TelegramBot (like TwitterBot)', 'TelegramBot'],
			'WhatsApp' => ['WhatsApp/2.23.20.0 A', 'WhatsApp'],
			'GPTBot' => ['Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko); compatible; GPTBot/1.2; +https://openai.com/gptbot', 'GPTBot'],
			'ChatGPT-User' => ['Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko); compatible; ChatGPT-User/1.0; +https://openai.com/bot', 'ChatGPT-User'],
			'OAI-SearchBot' => ['Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko); compatible; OAI-SearchBot/1.0; +https://openai.com/searchbot', 'OAI-SearchBot'],
			'ClaudeBot' => ['Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; ClaudeBot/1.0; +claudebot@anthropic.com)', 'ClaudeBot'],
			'Claude-User' => ['Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; Claude-User/1.0; +Claude-User@anthropic.com)', 'Claude-User'],
			'anthropic-ai' => ['Mozilla/5.0 (compatible; anthropic-ai/1.0; +http://www.anthropic.com/bot.html)', 'anthropic-ai'],
			'PerplexityBot' => ['Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; PerplexityBot/1.0; +https://perplexity.ai/perplexitybot)', 'PerplexityBot'],
			'Perplexity-User' => ['Mozilla/5.0 AppleWebKit/537.36 (KHTML, like Gecko; compatible; Perplexity-User/1.0; +https://perplexity.ai/perplexity-user)', 'Perplexity-User'],
			'CCBot' => ['CCBot/2.0 (https://commoncrawl.org/faq/)', 'CCBot'],
			'Bytespider' => ['Mozilla/5.0 (Linux; Android 5.0) AppleWebKit/537.36 (KHTML, like Gecko) Mobile Safari/537.36 (compatible; Bytespider; spider-feedback@bytedance.com)', 'Bytespider'],
			'Amazonbot' => ['Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/13.1.2 Safari/605.1.15 (Amazonbot/0.1; +https://developer.amazon.com/support/amazonbot)', 'Amazonbot'],
			'AhrefsBot' => ['Mozilla/5.0 (compatible; AhrefsBot/7.0; +http://ahrefs.com/robot/)', 'AhrefsBot'],
			'SemrushBot' => ['Mozilla/5.0 (compatible; SemrushBot/7~bl; +http://www.semrush.com/bot.html)', 'SemrushBot'],
			'MJ12bot' => ['Mozilla/5.0 (compatible; MJ12bot/v1.4.8; http://mj12bot.com/)', 'MJ12bot'],
			'DotBot' => ['Mozilla/5.0 (compatible; DotBot/1.2; +https://opensiteexplorer.org/dotbot; help@moz.com)', 'DotBot'],
			'PetalBot' => ['Mozilla/5.0 (compatible;PetalBot;+https://webmaster.petalsearch.com/site/petalbot)', 'PetalBot'],
			'SeznamBot' => ['Mozilla/5.0 (compatible; SeznamBot/4.0; +http://napoveda.seznam.cz/seznambot-intro/)', 'SeznamBot'],
			'UptimeRobot' => ['Mozilla/5.0+(compatible; UptimeRobot/2.0; http://www.uptimerobot.com/)', 'UptimeRobot'],
			'Pingdom' => ['Pingdom.com_bot_version_1.4_(http://www.pingdom.com/)', 'Pingdom'],
			'StatusCake' => ['Mozilla/5.0 (Windows NT 6.1; WOW64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/98.0.4758.102 Safari/537.36 (StatusCake)', 'StatusCake'],
			'headless Chrome' => ['Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/126.0.0.0 Safari/537.36', 'HeadlessChrome'],
			'PhantomJS' => ['Mozilla/5.0 (Unknown; Linux x86_64) AppleWebKit/538.1 (KHTML, like Gecko) PhantomJS/2.1.1 Safari/538.1', 'PhantomJS'],
			'curl' => ['curl/8.6.0', 'curl'],
			'Wget' => ['Wget/1.21.4', 'Wget'],
			'python-requests' => ['python-requests/2.32.3', 'python-requests'],
			'Python-urllib' => ['Python-urllib/3.12', 'Python-urllib'],
			'Go-http-client' => ['Go-http-client/2.0', 'Go-http-client'],
			'Java' => ['Java/17.0.9', 'Java'],
			'okhttp' => ['okhttp/4.12.0', 'okhttp'],
			'axios' => ['axios/1.7.2', 'axios'],
			'node-fetch' => ['node-fetch/1.0 (+https://github.com/bitinn/node-fetch)', 'node-fetch'],
			'Scrapy' => ['Scrapy/2.11.2 (+https://scrapy.org)', 'Scrapy'],
			'libwww-perl' => ['libwww-perl/6.72', 'libwww-perl'],
			'Apache-HttpClient' => ['Apache-HttpClient/4.5.14 (Java/17.0.9)', 'Apache-HttpClient'],
			'PostmanRuntime' => ['PostmanRuntime/7.39.0', 'PostmanRuntime'],
			// Automated clients no table names
			'a crawler that names itself' => ['Mozilla/5.0 (compatible; MyCoolCrawler/1.0; +https://example.com/crawler)', 'MyCoolCrawler'],
			'a bot that names itself' => ['Mozilla/5.0 (compatible; acme-bot/3.1; +https://example.com)', 'acme-bot'],
			'a spider that names itself' => ['Mozilla/5.0 (compatible; Example.Spider-v2)', 'Example.Spider-v2'],
			'a monitor with no name of a bot' => ['Mozilla/5.0 (compatible; SiteMonitor/1.0)', 'Bot'],
			'a feed reader' => ['Feedly/1.0 (+http://www.feedly.com/fetcher.html; 12 subscribers; like FeedFetcher-Google)', 'Bot'],
			'a link checker' => ['Mozilla/5.0 (compatible; LinkChecker/9.3; +http://linkchecker.sourceforge.net/)', 'Bot'],
			'a validator' => ['W3C_Validator/1.3 http://validator.w3.org/services', 'Bot'],
			'the link checker of the W3C' => ['W3C-checklink/5.0.0 libwww-perl/6.72', 'libwww-perl'],
			// Scripts: clients that name no engine
			'a script that names itself' => ['MyApp/1.0', 'Script'],
			'a Roku player' => ['Roku/DVP-9.10 (519.10E04111A)', 'Script'],
			'a word' => ['test', 'Script'],
		];
	}

	#[DataProvider('provideBots')]
	public function testAnAutomatedClientIsRead(string $userAgent, string $bot): void
	{
		$agent = (new TUserAgentParser())->parse($userAgent);
		$this->assertSame(
			['browser' => '', 'version' => '', 'os' => '', 'osVersion' => '', 'device' => TAnalyticsDevice::Bot, 'bot' => $bot],
			$this->read($agent)
		);
		$this->assertTrue($agent->getIsBot());
	}

	public function testEveryNeedleOfTheBotTableIsFoundInAnyCase(): void
	{
		$parser = new TUserAgentParser();
		$found = [];
		foreach (TUserAgentParser::BOTS as $name => $needle) {
			$this->assertSame(\strtolower($needle), $needle, 'the needle of ' . $name . ' is lowercase');
			$found[$name] = $parser->parse('Mozilla/5.0 (compatible; ' . \strtoupper($needle) . '1.0)')->getBot();
		}
		$this->assertSame(\array_combine(\array_keys(TUserAgentParser::BOTS), \array_keys(TUserAgentParser::BOTS)), $found);
	}

	public function testANameOfAnAutomatedClientIsCutTo32Characters(): void
	{
		$agent = (new TUserAgentParser())->parse('Mozilla/5.0 (compatible; ' . \str_repeat('x', 40) . 'bot/1.0)');
		$this->assertSame(\str_repeat('x', 32), $agent->getBot());
	}

	/**
	 * @return array<string, array{string}>
	 */
	public static function provideEmptyUserAgents(): array
	{
		return ['empty' => [''], 'spaces' => ['   '], 'white space' => ["\t\r\n"]];
	}

	#[DataProvider('provideEmptyUserAgents')]
	public function testAClientWithNoUserAgentIsAnAutomatedOne(string $userAgent): void
	{
		$agent = (new TUserAgentParser())->parse($userAgent, ['sec-ch-ua-platform' => '"Windows"', 'sec-ch-ua-mobile' => '?1']);
		$this->assertSame(
			['browser' => '', 'version' => '', 'os' => '', 'osVersion' => '', 'device' => 'bot', 'bot' => '(none)'],
			$this->read($agent)
		);
		$this->assertSame(TUserAgentParser::NO_USER_AGENT, $agent->getBot());
		$this->assertTrue($agent->getIsBot());
	}

	public function testWhiteSpaceAroundAUserAgentIsIgnored(): void
	{
		$agent = (new TUserAgentParser())->parse("  \t" . self::CHROME_WINDOWS . "\r\n");
		$this->assertSame('Chrome', $agent->getBrowser());
		$this->assertSame('desktop', $agent->getDevice());
	}

	public function testOnlyTheFirst1024BytesOfAUserAgentAreRead(): void
	{
		$this->assertSame(1024, TUserAgentParser::MAX_LENGTH);
		$parser = new TUserAgentParser();
		$token = ' Googlebot/2.1';
		$padding = \str_repeat('a', 1024 - \strlen(self::CHROME_LINUX) - \strlen($token) - 1);
		// The token ends with byte 1024.
		$agent = $parser->parse(self::CHROME_LINUX . ' ' . $padding . $token);
		$this->assertSame('Googlebot', $agent->getBot());
		// The name of the token ends with byte 1024.
		$agent = $parser->parse(self::CHROME_LINUX . ' ' . $padding . 'aaaa' . $token);
		$this->assertSame('Googlebot', $agent->getBot());
		// One byte later its last letter is cut off, and what is left names a browser.
		$agent = $parser->parse(self::CHROME_LINUX . ' ' . $padding . 'aaaaa' . $token);
		$this->assertFalse($agent->getIsBot());
		$this->assertSame('Chrome', $agent->getBrowser());
		// The token begins past byte 1024.
		$agent = $parser->parse(self::CHROME_LINUX . ' ' . $padding . \str_repeat('a', 20) . $token);
		$this->assertFalse($agent->getIsBot());
	}

	/**
	 * @return array<string, array{string, array<string, mixed>, string, string}> user agent, hints, browser, version
	 */
	public static function provideBrandHints(): array
	{
		$brave = '"Chromium";v="126", "Brave";v="126", "Not.A/Brand";v="24"';
		return [
			'Brave is named by its brand alone' => [self::CHROME_WINDOWS, ['sec-ch-ua' => $brave], 'Brave', '126'],
			'a header name in any case' => [self::CHROME_WINDOWS, ['Sec-CH-UA' => $brave], 'Brave', '126'],
			'Edge by its brand' => [self::CHROME_WINDOWS, ['sec-ch-ua' => '"Not/A)Brand";v="8", "Chromium";v="126", "Microsoft Edge";v="127"'], 'Edge', '127'],
			'Opera by its brand' => [self::CHROME_WINDOWS, ['sec-ch-ua' => '"Opera";v="111", "Chromium";v="125", "Not.A/Brand";v="24"'], 'Opera', '111'],
			'Vivaldi by its brand' => [self::CHROME_WINDOWS, ['sec-ch-ua' => '"Chromium";v="126", "Vivaldi";v="6", "Not.A/Brand";v="24"'], 'Vivaldi', '6'],
			'Yandex by its brand' => [self::CHROME_WINDOWS, ['sec-ch-ua' => '"Chromium";v="124", "YaBrowser";v="24"'], 'Yandex', '24'],
			'Samsung Internet by its brand' => [self::CHROME_ANDROID, ['sec-ch-ua' => '"Chromium";v="121", "Samsung Internet";v="25"'], 'Samsung Internet', '25'],
			'Chrome stays Chrome' => [self::CHROME_WINDOWS, ['sec-ch-ua' => '"Google Chrome";v="126", "Chromium";v="126", "Not.A/Brand";v="24"'], 'Chrome', '126'],
			'a brand no table names' => [self::CHROME_WINDOWS, ['sec-ch-ua' => '"Chromium";v="126", "Arc";v="1"'], 'Chrome', '126'],
			'a hint that is no brand list' => [self::CHROME_WINDOWS, ['sec-ch-ua' => 'Brave'], 'Chrome', '126'],
			'no hint' => [self::CHROME_WINDOWS, [], 'Chrome', '126'],
			'a browser the header names keeps its name' => ['Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:127.0) Gecko/20100101 Firefox/127.0', ['sec-ch-ua' => $brave], 'Firefox', '127'],
			'Edge in the header keeps the version of the header' => [self::CHROME_WINDOWS . ' Edg/126.0.0.0', ['sec-ch-ua' => $brave], 'Edge', '126'],
			'a hint that is null' => [self::CHROME_WINDOWS, ['sec-ch-ua' => null], 'Chrome', '126'],
			'a hint that is an array' => [self::CHROME_WINDOWS, ['sec-ch-ua' => [$brave]], 'Chrome', '126'],
			'a hint that is empty' => [self::CHROME_WINDOWS, ['sec-ch-ua' => ''], 'Chrome', '126'],
		];
	}

	/**
	 * @param array<string, mixed> $hints
	 */
	#[DataProvider('provideBrandHints')]
	public function testTheBrandHintNamesABrowserTheHeaderDoesNot(string $userAgent, array $hints, string $browser, string $version): void
	{
		$agent = (new TUserAgentParser())->parse($userAgent, $hints);
		$this->assertSame($browser, $agent->getBrowser());
		$this->assertSame($version, $agent->getBrowserVersion());
	}

	/**
	 * @return array<string, array{string, array<string, mixed>, string, string}> user agent, hints, os, os version
	 */
	public static function providePlatformHints(): array
	{
		return [
			'Windows 11 reports platform version 13 and up' => [self::CHROME_WINDOWS, ['sec-ch-ua-platform' => '"Windows"', 'sec-ch-ua-platform-version' => '"15.0.0"'], 'Windows', '11'],
			'platform version 13 is Windows 11' => [self::CHROME_WINDOWS, ['sec-ch-ua-platform' => '"Windows"', 'sec-ch-ua-platform-version' => '"13.0.0"'], 'Windows', '11'],
			'platform version 10 is Windows 10' => [self::CHROME_WINDOWS, ['sec-ch-ua-platform' => '"Windows"', 'sec-ch-ua-platform-version' => '"10.0.0"'], 'Windows', '10'],
			'platform version 12 is Windows 10' => [self::CHROME_WINDOWS, ['sec-ch-ua-platform' => '"Windows"', 'sec-ch-ua-platform-version' => '"12.0.0"'], 'Windows', '10'],
			'platform version 1 is Windows 10' => [self::CHROME_WINDOWS, ['sec-ch-ua-platform' => '"Windows"', 'sec-ch-ua-platform-version' => '"1.0.0"'], 'Windows', '10'],
			'platform version 0 keeps the version of the header' => ['Mozilla/5.0 (Windows NT 6.3; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/109.0.0.0 Safari/537.36', ['sec-ch-ua-platform' => '"Windows"', 'sec-ch-ua-platform-version' => '"0.3.0"'], 'Windows', '8.1'],
			'the Windows hint without a version keeps the version of the header' => [self::CHROME_WINDOWS, ['sec-ch-ua-platform' => '"Windows"'], 'Windows', '10'],
			'a version that is no number keeps the version of the header' => [self::CHROME_WINDOWS, ['sec-ch-ua-platform' => '"Windows"', 'sec-ch-ua-platform-version' => '"eleven"'], 'Windows', '10'],
			'the macOS version of the hint replaces the frozen one' => [self::CHROME_MAC, ['sec-ch-ua-platform' => '"macOS"', 'sec-ch-ua-platform-version' => '"14.5.0"'], 'macOS', '14.5'],
			'a minor version of zero is left out' => [self::CHROME_MAC, ['sec-ch-ua-platform' => '"macOS"', 'sec-ch-ua-platform-version' => '"15.0.0"'], 'macOS', '15'],
			'a version of one part' => [self::CHROME_MAC, ['sec-ch-ua-platform' => '"macOS"', 'sec-ch-ua-platform-version' => '"13"'], 'macOS', '13'],
			'the macOS hint without a version keeps the version of the header' => [self::CHROME_MAC, ['sec-ch-ua-platform' => '"macOS"'], 'macOS', '10.15'],
			'the Android version of the hint replaces the frozen one' => [self::CHROME_ANDROID, ['sec-ch-ua-platform' => '"Android"', 'sec-ch-ua-platform-version' => '"14.0.0"'], 'Android', '14'],
			'the Linux hint' => [self::CHROME_LINUX, ['sec-ch-ua-platform' => '"Linux"', 'sec-ch-ua-platform-version' => '"6.5.0"'], 'Linux', '6.5'],
			'ChromeOS by its hint, where the header says Linux' => [self::CHROME_LINUX, ['sec-ch-ua-platform' => '"Chrome OS"'], 'ChromeOS', ''],
			'Chromium OS by its hint' => [self::CHROME_LINUX, ['sec-ch-ua-platform' => '"Chromium OS"', 'sec-ch-ua-platform-version' => '"15359.58.0"'], 'ChromeOS', '15359.58'],
			'a hint of another system drops the version of the header' => [self::CHROME_MAC, ['sec-ch-ua-platform' => '"iOS"'], 'iOS', ''],
			'a hint of another system takes its version' => [self::CHROME_MAC, ['sec-ch-ua-platform' => '"iOS"', 'sec-ch-ua-platform-version' => '"17.5.1"'], 'iOS', '17.5'],
			'a hint without quotes' => [self::CHROME_MAC, ['sec-ch-ua-platform' => 'macOS', 'sec-ch-ua-platform-version' => '14.5.0'], 'macOS', '14.5'],
			'header names in any case' => [self::CHROME_MAC, ['Sec-CH-UA-Platform' => '"macOS"', 'SEC-CH-UA-PLATFORM-VERSION' => '"14.5.0"'], 'macOS', '14.5'],
			'a platform no table names is ignored, its version too' => [self::CHROME_MAC, ['sec-ch-ua-platform' => '"Unknown"', 'sec-ch-ua-platform-version' => '"99.0.0"'], 'macOS', '10.15'],
			'a version without a platform is ignored' => [self::CHROME_MAC, ['sec-ch-ua-platform-version' => '"14.5.0"'], 'macOS', '10.15'],
			'a platform that is no string is ignored' => [self::CHROME_MAC, ['sec-ch-ua-platform' => ['"Windows"'], 'sec-ch-ua-platform-version' => 15], 'macOS', '10.15'],
			'a version that is no string is ignored' => [self::CHROME_WINDOWS, ['sec-ch-ua-platform' => '"Windows"', 'sec-ch-ua-platform-version' => 15], 'Windows', '10'],
		];
	}

	/**
	 * @param array<string, mixed> $hints
	 */
	#[DataProvider('providePlatformHints')]
	public function testThePlatformHintsRefineTheOperatingSystem(string $userAgent, array $hints, string $os, string $osVersion): void
	{
		$agent = (new TUserAgentParser())->parse($userAgent, $hints);
		$this->assertSame($os, $agent->getOs());
		$this->assertSame($osVersion, $agent->getOsVersion());
	}

	public function testTheMobileHintMakesADesktopResultAPhone(): void
	{
		$parser = new TUserAgentParser();
		$this->assertSame('desktop', $parser->parse(self::CHROME_LINUX)->getDevice());
		$this->assertSame('mobile', $parser->parse(self::CHROME_LINUX, ['sec-ch-ua-mobile' => '?1'])->getDevice());
		$this->assertSame('mobile', $parser->parse(self::CHROME_LINUX, ['Sec-CH-UA-Mobile' => '?1'])->getDevice());
		$this->assertSame('desktop', $parser->parse(self::CHROME_LINUX, ['sec-ch-ua-mobile' => '?0'])->getDevice());
		$this->assertSame('desktop', $parser->parse(self::CHROME_LINUX, ['sec-ch-ua-mobile' => '1'])->getDevice());
		$this->assertSame('desktop', $parser->parse(self::CHROME_LINUX, ['sec-ch-ua-mobile' => true])->getDevice());
	}

	public function testTheMobileHintChangesNoResultThatIsNotADesktop(): void
	{
		$parser = new TUserAgentParser();
		$hints = ['sec-ch-ua-mobile' => '?1'];
		$this->assertSame('tablet', $parser->parse(self::CHROME_ANDROID_TABLET, $hints)->getDevice());
		$this->assertSame('tablet', $parser->parse('Mozilla/5.0 (iPad; CPU OS 16_6 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/16.6 Mobile/15E148 Safari/604.1', $hints)->getDevice());
		$this->assertSame('tv', $parser->parse('Mozilla/5.0 (Web0S; Linux/SmartTV) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/79.0.3945.79 Safari/537.36', $hints)->getDevice());
		$this->assertSame('console', $parser->parse('Mozilla/5.0 (PlayStation; PlayStation 5/2.26) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/13.0 Safari/605.1.15', $hints)->getDevice());
		$this->assertSame('bot', $parser->parse('curl/8.6.0', $hints)->getDevice());
		// A phone stays a phone when the hint says it is none.
		$this->assertSame('mobile', $parser->parse(self::CHROME_ANDROID, ['sec-ch-ua-mobile' => '?0'])->getDevice());
	}

	public function testTheHintsOfAnAutomatedClientAreNotRead(): void
	{
		$agent = (new TUserAgentParser())->parse('Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)', [
			'sec-ch-ua' => '"Brave";v="126"',
			'sec-ch-ua-platform' => '"Windows"',
			'sec-ch-ua-platform-version' => '"15.0.0"',
			'sec-ch-ua-mobile' => '?1',
		]);
		$this->assertSame(
			['browser' => '', 'version' => '', 'os' => '', 'osVersion' => '', 'device' => 'bot', 'bot' => 'Googlebot'],
			$this->read($agent)
		);
	}

	public function testOnlyTheFirst1024BytesOfAHintAreRead(): void
	{
		$parser = new TUserAgentParser();
		$brave = '"Brave";v="126"';
		$fits = \str_repeat(' ', 1024 - \strlen($brave)) . $brave;
		$this->assertSame('Brave', $parser->parse(self::CHROME_WINDOWS, ['sec-ch-ua' => $fits])->getBrowser());
		// The version of the brand begins past byte 1024.
		$cut = \str_repeat(' ', 1024 - \strlen('"Brave";v="')) . $brave;
		$this->assertSame('Chrome', $parser->parse(self::CHROME_WINDOWS, ['sec-ch-ua' => $cut])->getBrowser());
	}

	public function testASubclassExtendsTheTables(): void
	{
		$parser = new ExtendedUserAgentParser();
		$this->assertSame('AcmeProbe', $parser->parse('Mozilla/5.0 (compatible; AcmeProbe/1.0)')->getBot());
		$this->assertSame('Googlebot', $parser->parse('Googlebot/2.1')->getBot());
		$this->assertSame('(silent)', $parser->parse('')->getBot());

		$agent = $parser->parse('Mozilla/5.0 (Windows NT 11.0) Chrome/126.0 Acme/7.2');
		$this->assertSame('Acme Browser', $agent->getBrowser());
		$this->assertSame('7', $agent->getBrowserVersion());
		$this->assertSame('12', $agent->getOsVersion());

		$agent = $parser->parse('Mozilla/5.0 (X11; Linux x86_64) Chrome/126.0', ['sec-ch-ua' => '"Arc";v="2"', 'sec-ch-ua-platform' => '"Fuchsia"']);
		$this->assertSame('Arc', $agent->getBrowser());
		$this->assertSame('2', $agent->getBrowserVersion());
		$this->assertSame('Fuchsia', $agent->getOs());

		// MAX_LENGTH of the subclass is 64: a token past it is not read.
		$agent = $parser->parse('Mozilla/5.0 (X11; Linux x86_64) ' . \str_repeat('a', 40) . ' Chrome/126.0');
		$this->assertSame('', $agent->getBrowser());
		$this->assertSame('Linux', $agent->getOs());
	}

	/**
	 * @param TUserAgent $agent
	 * @return array<string, string>
	 */
	private function read(TUserAgent $agent): array
	{
		return [
			'browser' => $agent->getBrowser(),
			'version' => $agent->getBrowserVersion(),
			'os' => $agent->getOs(),
			'osVersion' => $agent->getOsVersion(),
			'device' => $agent->getDevice(),
			'bot' => $agent->getBot(),
		];
	}
}
