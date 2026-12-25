<?php

namespace belisoful\Analytics\Test\Unit;

use belisoful\Analytics\Data\TAnalyticsSchema;

class ScaffoldTest extends AnalyticsTestCase
{
	public function testAPageViewIsRecorded(): void
	{
		$module = $this->createModule();
		$hit = $this->hit($module);
		$this->assertNotNull($hit);
		$this->assertSame(ProbeAnalyticsModule::key(1), $hit['hit_key']);
		$this->assertCount(1, $this->rows($module, TAnalyticsSchema::SESSION));
	}
}
