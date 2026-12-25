<?php

namespace belisoful\Analytics\Test\Unit\Collect;

use belisoful\Analytics\Collect\TTrafficClassifier;

/**
 * A classifier that keeps eight bytes of a value.
 */
class ShortTrafficClassifier extends TTrafficClassifier
{
	public const MAX_LENGTH = 8;
}
