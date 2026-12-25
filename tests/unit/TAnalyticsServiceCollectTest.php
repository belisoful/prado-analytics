<?php

namespace belisoful\Analytics\Test\Unit;

use belisoful\Analytics\Data\TAnalyticsSchema;
use belisoful\Analytics\TAnalyticsService;

/**
 * What the collector admits: the method, the origin, the size and form of the body, the key and
 * the age of the hit. A report that is admitted sets the engaged time, which is how these tests
 * tell an admitted report from a refused one.
 */
class TAnalyticsServiceCollectTest extends ServiceTestCase
{
	/** The engaged time the reports of these tests carry. */
	private const ENGAGED = 4000;

	private ProbeAnalyticsModule $module;

	/** @var array<string, mixed> the row of the hit the tests report to */
	private array $hit;

	protected function setUp(): void
	{
		parent::setUp();
		$this->module = $this->createModule();
		$this->hit = $this->pageView($this->module);
	}

	/**
	 * @return array<string, mixed> a report to the hit
	 */
	private function body(): array
	{
		return ['k' => $this->hit['hit_key'], 'p' => ['e' => self::ENGAGED]];
	}

	/**
	 * @return int the engaged time the hit holds now
	 */
	private function engaged(): int
	{
		return $this->hitOf($this->module, $this->hit['hit_key'])['engaged_ms'];
	}

	public function testAReportToAHitGets204AndIsStored(): void
	{
		$response = $this->collect($this->body());
		$this->assertSame(204, $response->status);
		$this->assertSame('', $response->body);
		$this->assertSame('', $response->type);
		$this->assertSame(self::ENGAGED, $this->engaged());
		$this->assertSame([], $this->logged());
	}

	/**
	 * @return array<string, array{string}>
	 */
	public static function otherMethods(): array
	{
		return ['GET' => ['GET'], 'HEAD' => ['HEAD'], 'PUT' => ['PUT'], 'DELETE' => ['DELETE'], 'OPTIONS' => ['OPTIONS'], 'none' => ['']];
	}

	/**
	 * @dataProvider otherMethods
	 * @param string $method
	 */
	public function testAnyMethodButPostGets405(string $method): void
	{
		$this->request->post('analytics', 'collect', $this->body());
		$this->request->method = $method;
		$response = $this->runService();
		$this->assertSame(405, $response->status);
		$this->assertContains('Allow: POST', $response->headers);
		$this->assertSame('', $response->body);
		$this->assertSame(0, $this->engaged());
	}

	public function testTheMethodIsReadInAnyCase(): void
	{
		$this->request->post('analytics', 'collect', $this->body());
		$this->request->method = 'post';
		$this->assertSame(204, $this->runService()->status);
		$this->assertSame(self::ENGAGED, $this->engaged());
	}

	/**
	 * @return array<string, array{string, ?string}> the Origin header, and the Host header when the request has one
	 */
	public static function foreignOrigins(): array
	{
		return [
			'another host' => ['https://evil.example', null],
			'a host that ends with this one' => ['https://evilshop.example', null],
			'a host that begins with this one' => ['https://shop.example.evil.example', null],
			'this host as the user of another' => ['https://shop.example@evil.example', null],
			'this host in the path of another' => ['https://evil.example/shop.example', null],
			'an opaque origin' => ['null', null],
			'another port of this host' => ['http://shop.example:8080', null],
			'this host without its port' => ['http://shop.example', 'shop.example:8080'],
			'this host with another port' => ['http://shop.example:8081', 'shop.example:8080'],
			'another host with this port' => ['http://evil.example:8080', 'shop.example:8080'],
		];
	}

	/**
	 * @dataProvider foreignOrigins
	 * @param string $origin
	 * @param ?string $host
	 */
	public function testAForeignOriginIsRefused(string $origin, ?string $host): void
	{
		$this->request->headers['Origin'] = $origin;
		if ($host !== null) {
			$this->request->headers['Host'] = $host;
		}
		$response = $this->collect($this->body());
		$this->assertSame(403, $response->status);
		$this->assertSame('', $response->body);
		$this->assertSame(0, $this->engaged(), 'nothing of a foreign report is stored');
	}

	/**
	 * @return array<string, array{array<string, string>}> the headers of the request
	 */
	public static function ownOrigins(): array
	{
		return [
			'no Origin' => [[]],
			'an empty Origin' => [['Origin' => '']],
			'the host the request came to' => [['Origin' => 'https://shop.example']],
			'that host over http' => [['Origin' => 'http://shop.example']],
			'that host in another case' => [['Origin' => 'https://SHOP.Example']],
			'the Host header' => [['Origin' => 'https://www.shop.example', 'Host' => 'www.shop.example']],
			'the Host header in another case' => [['Origin' => 'https://www.shop.example', 'Host' => 'WWW.Shop.Example']],
			'the Host header with its port' => [['Origin' => 'http://shop.example:8080', 'Host' => 'shop.example:8080']],
			'an IPv6 host with its port' => [['Origin' => 'http://[::1]:8080', 'Host' => '[::1]:8080']],
			'a header name in lower case' => [['origin' => 'https://shop.example']],
			'no Origin and a foreign Referer' => [['Referer' => 'https://evil.example/page']],
		];
	}

	/**
	 * @dataProvider ownOrigins
	 * @param array<string, string> $headers
	 */
	public function testARequestOfTheSameOriginIsAdmitted(array $headers): void
	{
		$this->request->headers = $headers;
		$this->request->referrer = $headers['Referer'] ?? '';
		$this->assertSame(204, $this->collect($this->body())->status);
		$this->assertSame(self::ENGAGED, $this->engaged());
	}

	public function testADeclaredLengthOverTheLimitGets413(): void
	{
		$this->request->headers['Content-Length'] = (string) (TAnalyticsService::MAX_BODY + 1);
		$response = $this->collect($this->body());
		$this->assertSame(413, $response->status);
		$this->assertSame('', $response->body);
		$this->assertSame(0, $this->engaged());
	}

	public function testADeclaredLengthAtTheLimitIsAdmitted(): void
	{
		$this->request->headers['Content-Length'] = (string) TAnalyticsService::MAX_BODY;
		$this->assertSame(204, $this->collect($this->body())->status);
		$this->assertSame(self::ENGAGED, $this->engaged());
	}

	/**
	 * @param int $length the length of the body
	 * @return string a report to the hit of that many bytes
	 */
	private function bodyOf(int $length): string
	{
		$body = \json_encode($this->body() + ['pad' => '']);
		$body = \json_encode($this->body() + ['pad' => \str_repeat('x', $length - \strlen($body))]);
		$this->assertSame($length, \strlen($body));
		return $body;
	}

	public function testABodyOverTheLimitGets413WhateverItsDeclaredLength(): void
	{
		$this->request->headers['Content-Length'] = '10';
		$response = $this->collect($this->bodyOf(TAnalyticsService::MAX_BODY + 1));
		$this->assertSame(413, $response->status);
		$this->assertSame('', $response->body);
		$this->assertSame(0, $this->engaged());
	}

	public function testABodyAtTheLimitIsAdmitted(): void
	{
		$this->assertSame(204, $this->collect($this->bodyOf(TAnalyticsService::MAX_BODY))->status);
		$this->assertSame(self::ENGAGED, $this->engaged());
	}

	/**
	 * @return array<string, array{string}> bodies; `KEY` stands for the key of the hit
	 */
	public static function malformedBodies(): array
	{
		return [
			'empty' => [''],
			'white space' => ['  '],
			'no JSON' => ['k=KEY&p[e]=4000'],
			'cut short' => ['{"k":"KEY","p":{"e":4000}'],
			'two documents' => ['{"k":"KEY","p":{"e":4000}}{}'],
			'null' => ['null'],
			'true' => ['true'],
			'a number' => ['4000'],
			'text' => ['"KEY"'],
			'an empty list' => ['[]'],
			'a list of the key' => ['["KEY"]'],
			'an empty object' => ['{}'],
			'no key' => ['{"p":{"e":4000}}'],
			'a null key' => ['{"k":null,"p":{"e":4000}}'],
			'a numeric key' => ['{"k":1,"p":{"e":4000}}'],
			'a key in a list' => ['{"k":["KEY"],"p":{"e":4000}}'],
			'a key in an object' => ['{"k":{"k":"KEY"},"p":{"e":4000}}'],
			'a true key' => ['{"k":true,"p":{"e":4000}}'],
			'an empty key' => ['{"k":"","p":{"e":4000}}'],
			'a short key' => ['{"k":"0000000000000000000000000000001","p":{"e":4000}}'],
			'a long key' => ['{"k":"0KEY","p":{"e":4000}}'],
			'a padded key' => ['{"k":" KEY","p":{"e":4000}}'],
			'a key of other characters' => ['{"k":"0000000000000000000000000000000g","p":{"e":4000}}'],
			'a key in upper case' => ['{"k":"0000000000000000000000000000000A","p":{"e":4000}}'],
			'a key with a wildcard' => ['{"k":"%","p":{"e":4000}}'],
			'a key under another name' => ['{"K":"KEY","p":{"e":4000}}'],
			'invalid UTF-8' => ["{\"k\":\"KEY\",\"x\":\"\xC3\x28\"}"],
			'a value inside eight objects and lists' => ['{"k":"KEY","p":{"e":4000},"x":[[[[[[[1]]]]]]]}'],
			'a thousand levels deep' => ['{"k":"KEY","x":' . \str_repeat('[', 1000) . \str_repeat(']', 1000) . '}'],
		];
	}

	/**
	 * @dataProvider malformedBodies
	 * @param string $body
	 */
	public function testABodyThatIsNoObjectWithAKeyGets400(string $body): void
	{
		$response = $this->collect(\str_replace('KEY', $this->hit['hit_key'], $body));
		$this->assertSame(400, $response->status);
		$this->assertSame('', $response->body);
		$this->assertSame(0, $this->engaged());
		$this->assertSame([], $this->logged());
	}

	public function testAValueInsideSevenObjectsAndListsIsAdmitted(): void
	{
		// The tracker nests four deep: the body, `h`, `pts` and a point.
		$body = '{"k":"' . $this->hit['hit_key'] . '","p":{"e":4000},"x":[[[[[[1]]]]]]}';
		$this->assertSame(204, $this->collect($body)->status);
		$this->assertSame(self::ENGAGED, $this->engaged());
	}

	public function testAKeyOfNoHitGets204AndStoresNothing(): void
	{
		$before = [$this->rows($this->module, TAnalyticsSchema::HIT), $this->rows($this->module, TAnalyticsSchema::SESSION)];
		$this->clock->setTime(self::NOW + 60);
		$response = $this->collect([
			'k' => ProbeAnalyticsModule::key(99),
			'p' => ['e' => self::ENGAGED],
			'e' => [['n' => 'sign_up']],
			'n' => ['p' => '/next'],
		]);
		$this->assertSame(204, $response->status, 'the answer does not tell a key of a hit from any other');
		$this->assertSame('', $response->body);
		$this->assertSame($before, [$this->rows($this->module, TAnalyticsSchema::HIT), $this->rows($this->module, TAnalyticsSchema::SESSION)]);
		$this->assertSame([], $this->rows($this->module, TAnalyticsSchema::EVENT));
	}

	public function testAKeyOfAVisitorIsNoKeyOfAHit(): void
	{
		$this->assertSame(204, $this->collect(['k' => $this->hit['visitor'], 'p' => ['e' => self::ENGAGED]])->status);
		$this->assertSame(0, $this->engaged());
	}

	public function testAHitTakesReportsForMaxAgeSeconds(): void
	{
		$this->clock->setTime(self::NOW + TAnalyticsService::MAX_AGE);
		$this->assertSame(204, $this->collect($this->body())->status);
		$this->assertSame(self::ENGAGED, $this->engaged(), 'the last second of the day after the hit');

		$session = $this->sessionOf($this->module, $this->hit);
		$this->clock->setTime(self::NOW + TAnalyticsService::MAX_AGE + 1);
		$response = $this->collect([
			'k' => $this->hit['hit_key'],
			'p' => ['e' => self::ENGAGED * 2],
			'e' => [['n' => 'late']],
			'n' => ['p' => '/late'],
		]);
		$this->assertSame(204, $response->status);
		$this->assertSame('', $response->body, 'an old hit starts no page view');
		$this->assertSame(self::ENGAGED, $this->engaged());
		$this->assertSame($session, $this->sessionOf($this->module, $this->hit));
		$this->assertCount(1, $this->rows($this->module, TAnalyticsSchema::HIT));
		$this->assertSame([], $this->rows($this->module, TAnalyticsSchema::EVENT));
	}

	public function testADisabledModuleStoresNothing(): void
	{
		$this->module->setEnabled(false);
		$session = $this->sessionOf($this->module, $this->hit);
		$this->clock->setTime(self::NOW + 60);
		$response = $this->collect($this->body() + ['e' => [['n' => 'sign_up']], 'n' => ['p' => '/next']]);
		$this->assertSame(204, $response->status);
		$this->assertSame('', $response->body);
		$this->assertSame(0, $this->engaged());
		$this->assertSame($session, $this->sessionOf($this->module, $this->hit));
		$this->assertCount(1, $this->rows($this->module, TAnalyticsSchema::HIT));
		$this->assertSame([], $this->rows($this->module, TAnalyticsSchema::EVENT));
	}

	public function testABrowserThatOptedOutSinceThePageIsNoLongerRecorded(): void
	{
		$this->request->addCookie($this->module->getOptOutCookieName(), '1');
		$session = $this->sessionOf($this->module, $this->hit);
		$this->clock->setTime(self::NOW + 60);
		$response = $this->collect($this->body() + ['e' => [['n' => 'sign_up']], 'n' => ['p' => '/next']]);
		$this->assertSame(204, $response->status);
		$this->assertSame('', $response->body);
		$this->assertSame(0, $this->engaged());
		$this->assertSame($session, $this->sessionOf($this->module, $this->hit));
		$this->assertSame([], $this->rows($this->module, TAnalyticsSchema::EVENT));
	}

	public function testTheChecksRunInOrder(): void
	{
		// Each request fails every check after the one that answers.
		$this->request->headers = ['Origin' => 'https://evil.example', 'Content-Length' => '99999999'];
		$this->request->post('analytics', 'collect', 'no json');
		$this->request->method = 'GET';
		$this->assertSame(405, $this->runService()->status);
		$this->assertSame(403, $this->collect('no json')->status);
		$this->request->headers = ['Content-Length' => '99999999'];
		$this->assertSame(413, $this->collect('no json')->status);
		$this->request->headers = [];
		$this->assertSame(400, $this->collect('no json')->status);
	}

	public function testAReportIsStoredWholeOrNotAtAll(): void
	{
		$module = $this->module;
		$module->setHeatMaps(true);
		$session = $this->sessionOf($module, $this->hit);
		$module->getStore()->getConnection()->createCommand('DROP TABLE ' . $module->getStore()->table(TAnalyticsSchema::HEAT))->execute();
		$this->clock->setTime(self::NOW + 60);
		$response = $this->collect([
			'k' => $this->hit['hit_key'],
			'c' => ['sw' => 1920, 'sh' => 1080, 't' => 'Title'],
			'p' => ['e' => self::ENGAGED, 's' => 50],
			'e' => [['n' => 'sign_up']],
			'h' => ['w' => 1000, 'vw' => 1280, 'pts' => [[1, 10, 10]]],
		]);
		$this->assertSame(500, $response->status);
		$this->assertSame('', $response->body);
		$this->assertCount(1, $this->logged());
		$this->assertSame([], $this->rows($module, TAnalyticsSchema::EVENT), 'the event written before the failure is rolled back');
		$this->assertSame($this->hit, $this->hitOf($module, $this->hit['hit_key']));
		$this->assertSame($session, $this->sessionOf($module, $this->hit));
	}
}
