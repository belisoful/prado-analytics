<?php

namespace belisoful\Analytics\Test\Unit\Collect;

use belisoful\Analytics\Collect\TAnalyticsChannel;
use PHPUnit\Framework\TestCase;
use Prado\TEnumerable;

class TAnalyticsChannelTest extends TestCase
{
	public function testTheChannelsAreThoseOfTheDocumentedTable(): void
	{
		$this->assertSame([
			'Direct' => 'Direct',
			'OrganicSearch' => 'Organic Search',
			'PaidSearch' => 'Paid Search',
			'OrganicSocial' => 'Organic Social',
			'PaidSocial' => 'Paid Social',
			'OrganicVideo' => 'Organic Video',
			'Assistant' => 'AI Assistant',
			'Email' => 'Email',
			'Display' => 'Display',
			'Affiliates' => 'Affiliates',
			'Sms' => 'SMS',
			'Push' => 'Push',
			'Audio' => 'Audio',
			'PaidOther' => 'Paid Other',
			'Referral' => 'Referral',
			'Other' => 'Other',
		], (new \ReflectionClass(TAnalyticsChannel::class))->getConstants());
	}

	public function testItIsAnEnumerableOfTheFramework(): void
	{
		$this->assertTrue(\is_subclass_of(TAnalyticsChannel::class, TEnumerable::class));
	}

	public function testEveryChannelFitsTheColumnOfTheSessionTable(): void
	{
		foreach ((new \ReflectionClass(TAnalyticsChannel::class))->getConstants() as $channel) {
			$this->assertLessThanOrEqual(32, \strlen($channel), $channel);
		}
	}
}
