<?php

namespace belisoful\Analytics\Test\Unit\Collect;

use belisoful\Analytics\Collect\TAnalyticsDevice;
use PHPUnit\Framework\TestCase;
use Prado\TEnumerable;
use Prado\TPropertyValue;

class TAnalyticsDeviceTest extends TestCase
{
	public function testTheDeviceTypesAreThoseOfTheDocumentedTable(): void
	{
		$this->assertSame([
			'Desktop' => 'desktop',
			'Mobile' => 'mobile',
			'Tablet' => 'tablet',
			'Tv' => 'tv',
			'Console' => 'console',
			'Bot' => 'bot',
			'Unknown' => 'unknown',
		], (new \ReflectionClass(TAnalyticsDevice::class))->getConstants());
	}

	public function testItIsAnEnumerableOfTheFramework(): void
	{
		$this->assertTrue(\is_subclass_of(TAnalyticsDevice::class, TEnumerable::class));
		$this->assertSame('Tablet', TPropertyValue::ensureEnum('Tablet', TAnalyticsDevice::class));
	}
}
