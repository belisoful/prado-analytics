<?php

namespace belisoful\Analytics\Test\Unit;

use belisoful\Analytics\TAnalyticsHeatKind;
use belisoful\Analytics\TAnalyticsHitKind;
use belisoful\Analytics\TAnalyticsIdentityMode;
use belisoful\Analytics\TAnalyticsIpMode;
use belisoful\Analytics\TAnalyticsUserMode;
use PHPUnit\Framework\TestCase;
use Prado\TEnumerable;

class TAnalyticsModuleEnumerationsTest extends TestCase
{
	public static function enumerations(): array
	{
		return [
			'hit kind' => [TAnalyticsHitKind::class, ['PageView' => 0, 'PostBack' => 1, 'Callback' => 2, 'Virtual' => 3]],
			'heat kind' => [TAnalyticsHeatKind::class, ['Click' => 1, 'Move' => 2, 'Scroll' => 3]],
			'identity mode' => [TAnalyticsIdentityMode::class, ['Cookie' => 'Cookie', 'Cookieless' => 'Cookieless']],
			'address mode' => [TAnalyticsIpMode::class, ['None' => 'None', 'Masked' => 'Masked', 'Full' => 'Full']],
			'user mode' => [TAnalyticsUserMode::class, ['None' => 'None', 'Hash' => 'Hash', 'Name' => 'Name']],
		];
	}

	/**
	 * @dataProvider enumerations
	 * @param string $class
	 * @param array $values
	 */
	public function testAnEnumerationHasItsValues(string $class, array $values): void
	{
		$this->assertTrue(\is_subclass_of($class, TEnumerable::class));
		$this->assertSame($values, (new \ReflectionClass($class))->getConstants());
	}

	public function testTheValuesAreThoseTheTablesStore(): void
	{
		$this->assertSame(0, TAnalyticsHitKind::PageView);
		$this->assertSame(1, TAnalyticsHitKind::PostBack);
		$this->assertSame(2, TAnalyticsHitKind::Callback);
		$this->assertSame(3, TAnalyticsHitKind::Virtual);
		$this->assertSame(1, TAnalyticsHeatKind::Click);
		$this->assertSame(2, TAnalyticsHeatKind::Move);
		$this->assertSame(3, TAnalyticsHeatKind::Scroll);
		$this->assertSame('Cookie', TAnalyticsIdentityMode::Cookie);
		$this->assertSame('Cookieless', TAnalyticsIdentityMode::Cookieless);
		$this->assertSame('None', TAnalyticsIpMode::None);
		$this->assertSame('Masked', TAnalyticsIpMode::Masked);
		$this->assertSame('Full', TAnalyticsIpMode::Full);
		$this->assertSame('None', TAnalyticsUserMode::None);
		$this->assertSame('Hash', TAnalyticsUserMode::Hash);
		$this->assertSame('Name', TAnalyticsUserMode::Name);
	}
}
