<?php

namespace belisoful\Analytics\Test\Unit;

use Prado\Web\THttpCookie;
use Prado\Web\THttpCookieCollection;
use Prado\Web\THttpRequest;

/**
 * A THttpRequest over public properties: the URI, the query, the headers, the cookies, the body
 * and everything else the analytics classes read from a request.
 */
class FakeRequest extends THttpRequest
{
	/** The CSRF token the request issues and accepts. */
	public const TOKEN = 'csrf-token';

	public string $uri = '/index.php?page=Home';

	/** @var array<string, mixed> the query-string variables */
	public array $query = ['page' => 'Home'];

	/** @var array<string, string> header name => value */
	public array $headers = [];

	public string $method = 'GET';

	public string $body = '';

	public string $ip = '203.0.113.7';

	public string $agent = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36';

	public string $host = 'shop.example';

	public string $referrer = '';

	/** @var string[] the accepted languages, the preferred first */
	public array $languages = ['en-us', 'en'];

	public bool $secure = false;

	public string $serviceID = 'page';

	public string $serviceParameter = 'Home';

	private ?THttpCookieCollection $_fakeCookies = null;

	public function getHeaders($case = null)
	{
		$headers = [];
		foreach ($this->headers as $name => $value) {
			$headers[$case === CASE_LOWER ? \strtolower($name) : ($case === CASE_UPPER ? \strtoupper($name) : $name)] = $value;
		}
		return $headers;
	}

	public function getRequestUri()
	{
		return $this->uri;
	}

	public function getQueryParameters(): array
	{
		return $this->query;
	}

	public function getRequestType()
	{
		return $this->method;
	}

	public function getRawBody(): string
	{
		return $this->body;
	}

	public function getUserHostAddress()
	{
		return $this->ip;
	}

	public function getUserAgent()
	{
		return $this->agent;
	}

	public function getServerName()
	{
		return $this->host;
	}

	public function getUrlReferrer()
	{
		return $this->referrer === '' ? null : $this->referrer;
	}

	public function getUserLanguages()
	{
		return $this->languages;
	}

	public function getIsSecureConnection()
	{
		return $this->secure;
	}

	public function getServiceID()
	{
		return $this->serviceID;
	}

	public function getServiceParameter()
	{
		return $this->serviceParameter;
	}

	public function getCsrfToken(bool $regenerate = false): string
	{
		return self::TOKEN;
	}

	public function validateCsrfToken(?string $token = null): bool
	{
		return $token === self::TOKEN;
	}

	public function constructUrl($serviceID, $serviceParam, $getItems = null, $encodeAmpersand = true, $encodeGetItems = true)
	{
		return '/index.php?' . $serviceID . '=' . $serviceParam;
	}

	public function getCookies()
	{
		return $this->_fakeCookies ??= new THttpCookieCollection();
	}

	public function addCookie(string $name, string $value): void
	{
		$this->getCookies()->add(new THttpCookie($name, $value));
	}

	/**
	 * Makes the request a JSON POST to a service.
	 * @param string $serviceID the id of the service
	 * @param string $parameter the service parameter
	 * @param mixed $data the body, encoded as JSON unless it is a string
	 */
	public function post(string $serviceID, string $parameter, mixed $data): static
	{
		$this->method = 'POST';
		$this->serviceID = $serviceID;
		$this->serviceParameter = $parameter;
		$this->query = [$serviceID => $parameter];
		$this->uri = '/index.php?' . $serviceID . '=' . $parameter;
		$this->body = \is_string($data) ? $data : (string) \json_encode($data);
		return $this;
	}

	/**
	 * Makes the request a GET to a service.
	 * @param string $serviceID the id of the service
	 * @param string $parameter the service parameter
	 * @param array<string, mixed> $query the other query variables
	 */
	public function get(string $serviceID, string $parameter, array $query = []): static
	{
		$this->method = 'GET';
		$this->serviceID = $serviceID;
		$this->serviceParameter = $parameter;
		$this->query = [$serviceID => $parameter] + $query;
		$this->uri = '/index.php?' . \http_build_query($this->query);
		$this->body = '';
		return $this;
	}
}
