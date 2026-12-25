<?php

namespace belisoful\Analytics\Test\Unit;

use belisoful\Analytics\TAnalyticsModule;

/**
 * A TAnalyticsModule an application loads lazily: it counts the modules of its class that
 * were initialized.
 */
class ModuleLazyModule extends TAnalyticsModule
{
	public static int $initialized = 0;

	public function init($config)
	{
		parent::init($config);
		self::$initialized++;
	}
}
