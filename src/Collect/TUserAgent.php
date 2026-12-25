<?php

/**
 * TUserAgent class file
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/belisoful/prado-analytics
 * @license https://github.com/belisoful/prado-analytics/blob/main/LICENSE
 */

namespace belisoful\Analytics\Collect;

/**
 * TUserAgent class.
 *
 * TUserAgent is what {@see TUserAgentParser} reads from a `User-Agent` header and the client
 * hints: the browser and its major version, the operating system and its version, the device
 * type, and whether the client is an automated one.
 *
 * | Property | Example |
 * |---|---|
 * | `Browser` | `Chrome`, `Safari`, `Firefox`, `Edge`; empty when unknown |
 * | `BrowserVersion` | `126`; the major version, empty when unknown |
 * | `Os` | `Windows`, `macOS`, `iOS`, `Android`, `Linux`; empty when unknown |
 * | `OsVersion` | `10`, `14.5`, `17.1`; empty when unknown |
 * | `Device` | one of the {@see TAnalyticsDevice} values |
 * | `Bot` | `Googlebot`, `GPTBot`; empty for a browser a person uses |
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @since 0.1.0
 */
class TUserAgent
{
	/**
	 * @param string $browser the browser family
	 * @param string $browserVersion the major version of the browser
	 * @param string $os the operating system
	 * @param string $osVersion the version of the operating system
	 * @param string $device the device type, a {@see TAnalyticsDevice} value
	 * @param string $bot the name of the automated client; empty for a browser a person uses
	 */
	public function __construct(
		private string $browser = '',
		private string $browserVersion = '',
		private string $os = '',
		private string $osVersion = '',
		private string $device = TAnalyticsDevice::Unknown,
		private string $bot = ''
	) {
	}

	/**
	 * @return string the browser family; empty when unknown
	 */
	public function getBrowser(): string
	{
		return $this->browser;
	}

	/**
	 * @return string the major version of the browser; empty when unknown
	 */
	public function getBrowserVersion(): string
	{
		return $this->browserVersion;
	}

	/**
	 * @return string the operating system; empty when unknown
	 */
	public function getOs(): string
	{
		return $this->os;
	}

	/**
	 * @return string the version of the operating system; empty when unknown
	 */
	public function getOsVersion(): string
	{
		return $this->osVersion;
	}

	/**
	 * @return string the device type, a {@see TAnalyticsDevice} value
	 */
	public function getDevice(): string
	{
		return $this->device;
	}

	/**
	 * @return string the name of the automated client; empty for a browser a person uses
	 */
	public function getBot(): string
	{
		return $this->bot;
	}

	/**
	 * @return bool whether the client is an automated one
	 */
	public function getIsBot(): bool
	{
		return $this->bot !== '';
	}
}
