<?php

namespace belisoful\Analytics\Test\Unit\Collect;

use belisoful\Analytics\Collect\TAnalyticsChannel;
use belisoful\Analytics\Collect\TTrafficSource;
use PHPUnit\Framework\TestCase;

class TTrafficSourceTest extends TestCase
{
	public function testASourceWithNothingGivenIsDirect(): void
	{
		$source = new TTrafficSource();
		$this->assertSame('(direct)', $source->getSource());
		$this->assertSame('(none)', $source->getMedium());
		$this->assertSame(TAnalyticsChannel::Direct, $source->getChannel());
		$this->assertSame('', $source->getCampaign());
		$this->assertSame('', $source->getTerm());
		$this->assertSame('', $source->getContent());
		$this->assertSame('', $source->getReferrerHost());
		$this->assertSame('', $source->getReferrerPath());
		$this->assertTrue($source->getIsDirect());
	}

	public function testTheConstantsNameTheDirectSourceAndMedium(): void
	{
		$this->assertSame('(direct)', TTrafficSource::DIRECT);
		$this->assertSame('(none)', TTrafficSource::NONE);
	}

	public function testTheGettersReturnWhatTheSourceWasMadeWith(): void
	{
		$source = new TTrafficSource(
			'google',
			'cpc',
			TAnalyticsChannel::PaidSearch,
			'spring-sale',
			'running shoes',
			'banner-a',
			'www.google.com',
			'/search'
		);
		$this->assertSame('google', $source->getSource());
		$this->assertSame('cpc', $source->getMedium());
		$this->assertSame('Paid Search', $source->getChannel());
		$this->assertSame('spring-sale', $source->getCampaign());
		$this->assertSame('running shoes', $source->getTerm());
		$this->assertSame('banner-a', $source->getContent());
		$this->assertSame('www.google.com', $source->getReferrerHost());
		$this->assertSame('/search', $source->getReferrerPath());
		$this->assertFalse($source->getIsDirect());
	}

	public function testOnlyTheDirectChannelIsDirect(): void
	{
		$this->assertFalse((new TTrafficSource('(direct)', '(not set)', TAnalyticsChannel::Other, 'spring'))->getIsDirect());
	}
}
