<?php

namespace belisoful\Analytics\Test\Unit;

use belisoful\Analytics\Data\TAnalyticsSchema;
use Prado\Web\THttpCookie;
use Prado\Web\THttpCookieSameSite;

/**
 * The opt-out service: a POST with the CSRF token sets or removes the opt-out cookie.
 */
class TAnalyticsServiceOptOutTest extends ServiceTestCase
{
	private ProbeAnalyticsModule $module;

	protected function setUp(): void
	{
		parent::setUp();
		$this->module = $this->createModule();
	}

	/**
	 * @param THttpCookie $cookie a cookie
	 * @return array<string, mixed> what the browser is told of it
	 */
	private function describe(THttpCookie $cookie): array
	{
		return [
			'name' => $cookie->getName(),
			'value' => $cookie->getValue(),
			'path' => $cookie->getPath(),
			'httpOnly' => $cookie->getHttpOnly(),
			'secure' => $cookie->getSecure(),
			'sameSite' => $cookie->getSameSite(),
		];
	}

	public function testOptingOutSetsTheCookieAndSaysSo(): void
	{
		$response = $this->optOut(['out' => true, 'token' => FakeRequest::TOKEN]);
		$this->assertSame(200, $response->status);
		$this->assertSame('application/json', $response->type);
		$this->assertSame('{"out":true}', $response->body);
		$this->assertContains('Cache-Control: no-store', $response->headers);
		$this->assertCount(1, $response->sent);
		$this->assertSame([], $response->removed);
		$cookie = $response->sent[0];
		$this->assertSame(
			['name' => '_pa_optout', 'value' => '1', 'path' => '/', 'httpOnly' => true, 'secure' => false, 'sameSite' => THttpCookieSameSite::Lax],
			$this->describe($cookie)
		);
		$this->assertSame(self::NOW + $this->module->getCookieLifetime(), $cookie->getExpire());
		$this->assertSame([], $this->logged());
	}

	public function testOptingInRemovesTheCookieAndSaysSo(): void
	{
		$this->request->addCookie('_pa_optout', '1');
		$response = $this->optOut(['out' => false, 'token' => FakeRequest::TOKEN]);
		$this->assertSame(200, $response->status);
		$this->assertSame('application/json', $response->type);
		$this->assertSame('{"out":false}', $response->body);
		$this->assertSame([], $response->sent);
		$this->assertCount(1, $response->removed);
		$this->assertSame(['_pa_optout', '/'], [$response->removed[0]->getName(), $response->removed[0]->getPath()]);
	}

	public function testTheCookieIsTheOneTheModuleReads(): void
	{
		$sent = $this->optOut(['out' => true, 'token' => FakeRequest::TOKEN])->sent[0];
		$this->assertFalse($this->module->getIsOptedOut());
		$this->request->addCookie($sent->getName(), $sent->getValue());
		$this->assertTrue($this->module->getIsOptedOut());
	}

	public function testTheCookieHasTheNameOfTheModuleAndIsSecureOverHttps(): void
	{
		$this->module->setCookieName('site');
		$this->module->setCookieLifetime(3600);
		$this->request->secure = true;
		$response = $this->optOut(['out' => true, 'token' => FakeRequest::TOKEN]);
		$this->assertSame(
			['name' => 'site_optout', 'value' => '1', 'path' => '/', 'httpOnly' => true, 'secure' => true, 'sameSite' => THttpCookieSameSite::Lax],
			$this->describe($response->sent[0])
		);
		$this->assertSame(self::NOW + 3600, $response->sent[0]->getExpire());
		$removed = $this->optOut(['out' => false, 'token' => FakeRequest::TOKEN])->removed;
		$this->assertSame('site_optout', $removed[0]->getName());
	}

	/**
	 * @return array<string, array{mixed}>
	 */
	public static function notTrue(): array
	{
		return ['none' => [null], 'text' => ['true'], 'one' => [1], 'a list' => [[true]], 'an object' => [['out' => true]], 'zero' => [0], 'yes' => ['yes']];
	}

	/**
	 * @dataProvider notTrue
	 * @param mixed $out
	 */
	public function testOnlyTrueOptsOut(mixed $out): void
	{
		$response = $this->optOut(['token' => FakeRequest::TOKEN] + ($out === null ? [] : ['out' => $out]));
		$this->assertSame(200, $response->status);
		$this->assertSame('{"out":false}', $response->body);
		$this->assertSame([], $response->sent);
		$this->assertCount(1, $response->removed);
	}

	/**
	 * @return array<string, array{string}>
	 */
	public static function otherMethods(): array
	{
		return ['GET' => ['GET'], 'HEAD' => ['HEAD'], 'PUT' => ['PUT'], 'DELETE' => ['DELETE']];
	}

	/**
	 * @dataProvider otherMethods
	 * @param string $method
	 */
	public function testAnyMethodButPostGets405(string $method): void
	{
		$this->request->post('analytics', 'optout', ['out' => true, 'token' => FakeRequest::TOKEN]);
		$this->request->method = $method;
		$response = $this->runService();
		$this->assertSame(405, $response->status);
		$this->assertContains('Allow: POST', $response->headers);
		$this->assertSame('', $response->body);
		$this->assertSame([[], []], [$response->sent, $response->removed]);
	}

	/**
	 * @return array<string, array{string}> bodies; `TOKEN` stands for the CSRF token
	 */
	public static function untrusted(): array
	{
		return [
			'empty' => [''],
			'no JSON' => ['out=true&token=TOKEN'],
			'null' => ['null'],
			'true' => ['true'],
			'the token as text' => ['"TOKEN"'],
			'a list' => ['[true,"TOKEN"]'],
			'no token' => ['{"out":true}'],
			'an empty token' => ['{"out":true,"token":""}'],
			'another token' => ['{"out":true,"token":"guessed"}'],
			'the token in another case' => ['{"out":true,"token":"CSRF-TOKEN"}'],
			'a padded token' => ['{"out":true,"token":" TOKEN"}'],
			'a null token' => ['{"out":true,"token":null}'],
			'a true token' => ['{"out":true,"token":true}'],
			'a numeric token' => ['{"out":true,"token":0}'],
			'the token in a list' => ['{"out":true,"token":["TOKEN"]}'],
			'the token in an object' => ['{"out":true,"token":{"token":"TOKEN"}}'],
			'the token under another name' => ['{"out":true,"Token":"TOKEN"}'],
			'cut short' => ['{"out":true,"token":"TOKEN"'],
			'four levels deep' => ['{"out":true,"token":"TOKEN","x":[[[1]]]}'],
			'longer than 4096 bytes' => ['{"out":true,"pad":"' . \str_repeat('x', 4096) . '","token":"TOKEN"}'],
		];
	}

	/**
	 * @dataProvider untrusted
	 * @param string $body
	 */
	public function testARequestWithoutTheCsrfTokenGets403AndChangesNoCookie(string $body): void
	{
		$response = $this->optOut(\str_replace('TOKEN', FakeRequest::TOKEN, $body));
		$this->assertSame(403, $response->status);
		$this->assertSame('', $response->body);
		$this->assertSame('', $response->type);
		$this->assertSame([[], []], [$response->sent, $response->removed]);
	}

	public function testTheTokenOfAHeaderIsNotTheTokenOfTheBody(): void
	{
		$this->request->headers['X-CSRF-Token'] = FakeRequest::TOKEN;
		$this->request->query['token'] = FakeRequest::TOKEN;
		$response = $this->optOut(['out' => true]);
		$this->assertSame(403, $response->status);
		$this->assertSame([], $response->sent);
	}

	public function testThreeLevelsAreRead(): void
	{
		$response = $this->optOut('{"out":true,"token":"' . FakeRequest::TOKEN . '","x":[[1]]}');
		$this->assertSame(200, $response->status);
		$this->assertCount(1, $response->sent);
	}

	public function testOptingOutNeedsNoRightToViewAndNoHit(): void
	{
		$this->login('carol', ['Editor']);
		$this->assertSame(200, $this->optOut(['out' => true, 'token' => FakeRequest::TOKEN])->status);
		$this->module->setEnabled(false);
		$response = $this->optOut(['out' => true, 'token' => FakeRequest::TOKEN]);
		$this->assertSame(200, $response->status, 'a visitor opts out of a module that is not recording as well');
		$this->assertCount(1, $response->sent);
	}

	public function testAfterOptingOutThePagesOfTheBrowserAreNotRecorded(): void
	{
		$this->assertNotNull($this->pageView($this->module));
		$cookie = $this->optOut(['out' => true, 'token' => FakeRequest::TOKEN])->sent[0];
		$this->request->addCookie($cookie->getName(), $cookie->getValue());
		$this->request->get('page', 'Home');
		$this->module->beginHit($this->app, null);
		$this->module->recordHit($this->app, null);
		$this->assertCount(1, $this->rows($this->module, TAnalyticsSchema::HIT), 'the page view after the opt-out is no hit');
	}
}
