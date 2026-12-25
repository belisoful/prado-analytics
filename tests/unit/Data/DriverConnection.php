<?php

namespace belisoful\Analytics\Test\Unit\Data;

use Prado\Data\TDbConnection;

/**
 * A connection that can say it is of another driver than its own, and that records the
 * statements it is given and the sequences it is asked for.
 *
 * It stands in for a MySQL or PostgreSQL server where only the choice a class makes by the
 * driver name is tested: the statements still run on the sqlite database it is opened on.
 */
class DriverConnection extends TDbConnection
{
	/** @var ?string the driver name to report; null for the connection's own */
	public ?string $driver = null;

	/** @var string[] the statements commands were created for */
	public array $statements = [];

	/** @var string[] the sequence names the last insert id was asked with */
	public array $sequences = [];

	public function getDriverName()
	{
		return $this->driver ?? parent::getDriverName();
	}

	public function createCommand($sql)
	{
		$this->statements[] = $sql;
		return parent::createCommand($sql);
	}

	public function getLastInsertID($sequenceName = '')
	{
		$this->sequences[] = $sequenceName;
		return parent::getLastInsertID();
	}
}
