<?php

namespace belisoful\Analytics\Test\Unit;

use Prado\Util\TClassBehavior;

/**
 * A class behavior that refuses every request of the module it is attached to.
 */
class ModuleVetoClassBehavior extends TClassBehavior
{
	public function dyShouldTrack($owner, $track, $request, $chain)
	{
		return $chain->dyShouldTrack(false, $request);
	}
}
