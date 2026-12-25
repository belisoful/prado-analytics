<?php

namespace belisoful\Analytics\Test\Unit;

use belisoful\Analytics\TAnalyticsModule;
use Prado\Data\TDbConnection;

/**
 * A TAnalyticsModule with keys a test can predict: createKey() gives 1, 2 and so on as 32
 * hexadecimal digits, `$sampled` answers every sampling draw, and `$connection` is the
 * database the module works on.
 */
class ProbeAnalyticsModule extends TAnalyticsModule
{
	public int $keys = 0;

	public ?TDbConnection $connection = null;

	/** @var ?bool the answer of sample(); null for the module's own */
	public ?bool $sampled = null;

	public function createKey(): string
	{
		return self::key(++$this->keys);
	}

	/**
	 * @param int $number the place of a key among those the module made
	 * @return string that key
	 */
	public static function key(int $number): string
	{
		return \str_pad(\dechex($number), 32, '0', STR_PAD_LEFT);
	}

	protected function getCustomDbConnection(): ?TDbConnection
	{
		return $this->connection;
	}

	protected function sample(float $rate): bool
	{
		return $this->sampled ?? parent::sample($rate);
	}
}
