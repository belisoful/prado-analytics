<?php

namespace belisoful\Analytics\Test\Unit;

use Prado\Web\THttpCookie;
use Prado\Web\THttpResponse;

/**
 * A THttpResponse that records what it would send: the cookies, the status, the headers and the
 * body.
 */
class RecordingResponse extends THttpResponse
{
	/** @var THttpCookie[] */
	public array $sent = [];

	/** @var THttpCookie[] */
	public array $removed = [];

	/** @var string[] */
	public array $headers = [];

	public int $status = 200;

	public string $body = '';

	public string $type = '';

	public function addCookie($cookie)
	{
		$this->sent[] = $cookie;
	}

	public function removeCookie($cookie)
	{
		$this->removed[] = $cookie;
	}

	public function lastSent(): ?THttpCookie
	{
		return $this->sent === [] ? null : $this->sent[\count($this->sent) - 1];
	}

	public function setStatusCode($status, $reason = null)
	{
		$this->status = (int) $status;
	}

	public function getStatusCode()
	{
		return $this->status;
	}

	public function appendHeader($header, bool $replace = true, int $response_code = 0): void
	{
		$this->headers[] = (string) $header;
	}

	public function setContentType($type)
	{
		$this->type = (string) $type;
	}

	public function write($str)
	{
		$this->body .= $str;
	}

	/**
	 * @return mixed the body, decoded as JSON
	 */
	public function json(): mixed
	{
		return \json_decode($this->body, true);
	}
}
