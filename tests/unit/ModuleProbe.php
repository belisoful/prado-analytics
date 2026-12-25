<?php

namespace belisoful\Analytics\Test\Unit;

use Prado\Data\IDataConnection;
use Prado\TApplication;

/**
 * A ProbeAnalyticsModule whose application a test can replace, and whose protected
 * collaborators and decisions a test can read.
 */
class ModuleProbe extends ProbeAnalyticsModule
{
	public ?TApplication $application = null;

	public function getApplication()
	{
		return $this->application ?? parent::getApplication();
	}

	/**
	 * @return IDataConnection the connection the module makes for itself, not yet opened
	 */
	public function newConnection(): IDataConnection
	{
		return $this->createDbConnection();
	}

	public function draw(float $rate): bool
	{
		return $this->sample($rate);
	}

	/**
	 * @param array<string, mixed> $event an event as writeEvent() takes one
	 */
	public function write(array $event): void
	{
		$this->writeEvent($event);
	}
}
