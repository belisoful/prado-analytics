<?php

namespace belisoful\Analytics\Test\Unit\Collect;

use belisoful\Analytics\Collect\TAnalyticsDevice;
use belisoful\Analytics\Collect\TUserAgent;
use PHPUnit\Framework\TestCase;

class TUserAgentTest extends TestCase
{
	public function testAnAgentWithNothingReadIsUnknownAndNoBot(): void
	{
		$agent = new TUserAgent();
		$this->assertSame('', $agent->getBrowser());
		$this->assertSame('', $agent->getBrowserVersion());
		$this->assertSame('', $agent->getOs());
		$this->assertSame('', $agent->getOsVersion());
		$this->assertSame(TAnalyticsDevice::Unknown, $agent->getDevice());
		$this->assertSame('', $agent->getBot());
		$this->assertFalse($agent->getIsBot());
	}

	public function testTheGettersReturnWhatTheAgentWasMadeWith(): void
	{
		$agent = new TUserAgent('Chrome', '126', 'macOS', '14.5', TAnalyticsDevice::Desktop);
		$this->assertSame('Chrome', $agent->getBrowser());
		$this->assertSame('126', $agent->getBrowserVersion());
		$this->assertSame('macOS', $agent->getOs());
		$this->assertSame('14.5', $agent->getOsVersion());
		$this->assertSame('desktop', $agent->getDevice());
		$this->assertSame('', $agent->getBot());
		$this->assertFalse($agent->getIsBot());
	}

	public function testAnAgentWithABotNameIsABot(): void
	{
		$agent = new TUserAgent('', '', '', '', TAnalyticsDevice::Bot, 'Googlebot');
		$this->assertSame('Googlebot', $agent->getBot());
		$this->assertTrue($agent->getIsBot());
		$this->assertSame('bot', $agent->getDevice());
	}
}
