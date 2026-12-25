<?php

namespace belisoful\Analytics\Test\Unit;

use Prado\Util\TBehavior;

/**
 * A behavior that answers the dynamic events of TAnalyticsModule with the values a test sets;
 * an event whose value is null passes through what it was given.
 */
class ModuleHooks extends TBehavior
{
	public ?bool $track = null;

	public ?string $country = null;

	public ?string $path = null;

	public ?bool $denyView = null;

	/** @var array<int, array{string, mixed}> the events raised: the name and the value given */
	public array $raised = [];

	public function dyShouldTrack($track, $request, $chain)
	{
		$this->raised[] = ['dyShouldTrack', $track];
		return $chain->dyShouldTrack($this->track ?? $track, $request);
	}

	public function dyResolveCountry($country, $request, $chain)
	{
		$this->raised[] = ['dyResolveCountry', $country];
		return $chain->dyResolveCountry($this->country ?? $country, $request);
	}

	public function dyResolvePath($path, $request, $chain)
	{
		$this->raised[] = ['dyResolvePath', $path];
		return $chain->dyResolvePath($this->path ?? $path, $request);
	}

	public function dyViewAnalytics($denied, $chain)
	{
		$this->raised[] = ['dyViewAnalytics', $denied];
		return $chain->dyViewAnalytics($this->denyView ?? $denied);
	}
}
