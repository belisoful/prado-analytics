<?php

namespace belisoful\Analytics\Test\Unit\Collect;

use belisoful\Analytics\Collect\TUserAgentParser;

/**
 * A parser that extends the tables, as the class docblock of TUserAgentParser says a subclass does.
 */
class ExtendedUserAgentParser extends TUserAgentParser
{
	public const MAX_LENGTH = 64;

	public const NO_USER_AGENT = '(silent)';

	public const BOTS = ['AcmeProbe' => 'acmeprobe'] + parent::BOTS;

	public const BROWSERS = ['Acme Browser' => '/\bAcme\/(\d+)/'] + parent::BROWSERS;

	public const WINDOWS_VERSIONS = ['11.0' => '12'] + parent::WINDOWS_VERSIONS;

	public const HINT_BRANDS = ['Arc' => 'Arc'] + parent::HINT_BRANDS;

	public const HINT_PLATFORMS = ['Fuchsia' => 'Fuchsia'] + parent::HINT_PLATFORMS;
}
