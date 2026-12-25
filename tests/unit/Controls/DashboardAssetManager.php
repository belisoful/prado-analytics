<?php

namespace belisoful\Analytics\Test\Unit\Controls;

use Prado\Web\TAssetManager;

/**
 * A TAssetManager that copies nothing: it records the files it is asked to publish and answers
 * `/assets/` and the name of the file.
 */
class DashboardAssetManager extends TAssetManager
{
	/** @var string[] the paths published, in order */
	public array $published = [];

	public function publishFilePath($path, $checkTimestamp = false)
	{
		$this->published[] = (string) $path;
		return '/assets/' . \basename((string) $path);
	}
}
