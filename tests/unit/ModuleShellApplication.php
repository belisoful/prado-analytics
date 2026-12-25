<?php

namespace belisoful\Analytics\Test\Unit;

use Prado\Shell\TShellApplication;

/**
 * A TShellApplication that does not replace the application of the test run.
 */
class ModuleShellApplication extends TShellApplication
{
	protected function registerApplication()
	{
	}
}
