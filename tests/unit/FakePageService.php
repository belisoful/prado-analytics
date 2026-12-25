<?php

namespace belisoful\Analytics\Test\Unit;

use Prado\Web\Services\TPageService;

/**
 * A TPageService that runs no page and names the page a test sets.
 */
class FakePageService extends TPageService
{
	public string $pagePath = 'Home';

	public function getRequestedPagePath()
	{
		return $this->pagePath;
	}
}
