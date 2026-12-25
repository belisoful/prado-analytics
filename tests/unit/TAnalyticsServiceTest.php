<?php

namespace belisoful\Analytics\Test\Unit;

use belisoful\Analytics\Data\TAnalyticsSchema;
use belisoful\Analytics\TAnalyticsModule;
use belisoful\Analytics\TAnalyticsService;
use Prado\Data\TDbConnection;
use Prado\Exceptions\TConfigurationException;

/**
 * The properties of TAnalyticsService and what run() makes of the service parameter.
 */
class TAnalyticsServiceTest extends ServiceTestCase
{
	public function testTheLimitsAreTheDocumentedOnes(): void
	{
		$this->assertSame(65536, TAnalyticsService::MAX_BODY);
		$this->assertSame(86400, TAnalyticsService::MAX_AGE);
		$this->assertSame(200, TAnalyticsService::MAX_EVENTS);
		$this->assertSame(5000, TAnalyticsService::MAX_HEAT);
		$this->assertSame(500, TAnalyticsService::MAX_BATCH);
		$this->assertSame(86400000, TAnalyticsService::MAX_MS);
	}

	public function testModuleIDIsEmptyUntilSet(): void
	{
		$service = new TAnalyticsService();
		$this->assertSame('', $service->getModuleID());
		$service->setModuleID('analytics');
		$this->assertSame('analytics', $service->getModuleID());
		$service->setModuleID(12);
		$this->assertSame('12', $service->getModuleID());
	}

	public function testGetModuleReturnsTheFirstModuleWithoutAnId(): void
	{
		$module = $this->createModule();
		$service = new TAnalyticsService();
		$this->assertSame($module, $service->getModule());
	}

	public function testGetModuleReturnsTheModuleOfTheId(): void
	{
		$first = $this->createModule();
		$second = new ProbeAnalyticsModule();
		$second->connection = new TDbConnection('sqlite::memory:');
		$second->setID('second');
		$this->addModule('second', $second);
		$service = new TAnalyticsService();
		$service->setModuleID('second');
		$this->assertSame($second, $service->getModule());
		$service->setModuleID('analytics');
		$this->assertSame($first, $service->getModule());
	}

	public function testGetModuleThrowsWithoutAModule(): void
	{
		$service = new TAnalyticsService();
		$service->setModuleID('missing');
		try {
			$service->getModule();
			$this->fail('no module, no service');
		} catch (TConfigurationException $e) {
			$this->assertSame('analytics_module_required', $e->getErrorCode());
			$this->assertStringContainsString("'missing'", $e->getMessage());
		}
	}

	public function testTheModuleRegistersTheServiceUnderItsServiceID(): void
	{
		$this->createModule();
		$entry = $this->app->getRegisteredService(TAnalyticsModule::SERVICE_ID);
		$this->assertNotNull($entry);
		$this->assertSame(TAnalyticsService::class, $entry[0]);
		$this->assertSame(['ModuleID' => 'analytics'], $entry[1]);
	}

	/**
	 * @return array<string, array{string, string, int}>
	 */
	public static function parameters(): array
	{
		return [
			// A GET shows which branch ran: the collector and the opt-out take a POST only, the report a viewer only.
			'collect' => ['collect', 'GET', 405],
			'report' => ['report', 'GET', 403],
			'optout' => ['optout', 'GET', 405],
			'unknown' => ['export', 'GET', 404],
			'unknown post' => ['export', 'POST', 404],
			'empty' => ['', 'GET', 404],
			'other case' => ['Collect', 'POST', 404],
			'padded' => ['collect ', 'POST', 404],
		];
	}

	/**
	 * @dataProvider parameters
	 * @param string $parameter
	 * @param string $method
	 * @param int $status
	 */
	public function testTheServiceParameterSelectsTheRequest(string $parameter, string $method, int $status): void
	{
		$this->createModule();
		$this->request->post('analytics', $parameter, '');
		$this->request->method = $method;
		$response = $this->runService();
		$this->assertSame($status, $response->status);
		$this->assertSame('', $response->body, 'a refusal has no body');
		$this->assertSame('', $response->type);
	}

	/**
	 * @dataProvider parameters
	 * @param string $parameter
	 * @param string $method
	 */
	public function testEveryResponseForbidsStoringAndIndexing(string $parameter, string $method): void
	{
		$this->createModule();
		$this->request->post('analytics', $parameter, '');
		$this->request->method = $method;
		$headers = $this->runService()->headers;
		$this->assertContains('Cache-Control: no-store', $headers);
		$this->assertContains('X-Robots-Tag: noindex', $headers);
	}

	public function testOnlyThePostOnlyRequestsNameTheMethodTheyTake(): void
	{
		$this->createModule();
		$this->request->get('analytics', 'collect');
		$this->assertContains('Allow: POST', $this->runService()->headers);
		$this->request->get('analytics', 'optout');
		$this->assertContains('Allow: POST', $this->runService()->headers);
		$this->request->get('analytics', 'report');
		$this->assertNotContains('Allow: POST', $this->runService()->headers);
	}

	public function testARequestWithoutAModuleGets500WithNoBodyAndIsLogged(): void
	{
		$response = $this->collect(['k' => ProbeAnalyticsModule::key(1)]);
		$this->assertSame(500, $response->status);
		$this->assertSame('', $response->body, 'the failure is not described to the client');
		$logged = $this->logged();
		$this->assertCount(1, $logged);
		$this->assertStringStartsWith('The analytics request failed: ', $logged[0]);
		$this->assertContains('Cache-Control: no-store', $response->headers);

		$response = $this->report(['r' => 'summary']);
		$this->assertSame(500, $response->status);
		$this->assertSame('', $response->body);

		$response = $this->optOut(['token' => FakeRequest::TOKEN, 'out' => true]);
		$this->assertSame(500, $response->status);
		$this->assertSame('', $response->body);
		$this->assertSame([], $response->sent);
		$this->assertCount(3, $this->logged());
	}

	public function testAFailureOfTheDatabaseGets500WithNoBody(): void
	{
		$module = $this->createModule(['ViewUsers' => '*']);
		$hit = $this->pageView($module);
		$module->getStore()->getConnection()->createCommand('DROP TABLE ' . $module->getStore()->table(TAnalyticsSchema::SESSION))->execute();
		$response = $this->report(['r' => 'summary']);
		$this->assertSame(500, $response->status);
		$this->assertSame('', $response->body);
		$this->assertSame('', $response->type);
		$this->assertCount(1, $this->logged());

		$response = $this->collect(['k' => $hit['hit_key'], 'p' => ['e' => 4000]]);
		$this->assertSame(500, $response->status);
		$this->assertSame('', $response->body);
	}

	public function testAnInvalidValueGets400WithTheReasonAsJson(): void
	{
		$this->createModule(['ViewUsers' => '*']);
		$response = $this->report(['r' => 'summary', 'range' => 'last week']);
		$this->assertSame(400, $response->status);
		$this->assertSame('application/json', $response->type);
		$this->assertSame(['error'], \array_keys($response->json()));
		$this->assertStringStartsWith("'last week' is no range of days", $response->json()['error']);
		$this->assertSame([], $this->logged(), 'a bad parameter is the client\'s mistake and is not logged');
	}
}
