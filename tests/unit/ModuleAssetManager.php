<?php

namespace belisoful\Analytics\Test\Unit;

use Prado\Web\TAssetManager;

/**
 * A TAssetManager that copies nothing: it records the files it is asked to publish and answers
 * `/assets/` and the name of the file, or throws when `$fail` is set.
 */
class ModuleAssetManager extends TAssetManager
{
	/** @var string[] the paths published, in order */
	public array $published = [];

	/** @var bool whether publishing throws */
	public bool $fail = false;

	public function publishFilePath($path, $checkTimestamp = false)
	{
		if ($this->fail) {
			throw new \RuntimeException('the assets cannot be published');
		}
		$this->published[] = (string) $path;
		return '/assets/' . \basename((string) $path);
	}
}
