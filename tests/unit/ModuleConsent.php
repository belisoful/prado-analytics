<?php

namespace belisoful\Analytics\Test\Unit;

use Prado\TModule;

/**
 * A consent module as TAnalyticsModule reads one: isGranted() answers by category and
 * getRegion() names the region of the visitor.
 */
class ModuleConsent extends TModule
{
	/** @var array<string, mixed> category => what isGranted() answers */
	public array $granted = [];

	public string $region = '';

	/** @var string[] the categories asked for, in order */
	public array $asked = [];

	/** @var bool whether isGranted() throws */
	public bool $fail = false;

	public function isGranted(string $category): mixed
	{
		if ($this->fail) {
			throw new \RuntimeException('the consent cannot be read');
		}
		$this->asked[] = $category;
		return $this->granted[$category] ?? false;
	}

	public function getRegion(): string
	{
		return $this->region;
	}
}
