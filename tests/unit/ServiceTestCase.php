<?php

namespace belisoful\Analytics\Test\Unit;

use belisoful\Analytics\Data\TAnalyticsSchema;
use belisoful\Analytics\TAnalyticsModule;
use belisoful\Analytics\TAnalyticsService;
use Prado\Prado;
use Prado\Util\Log\TLogger;

/**
 * The base of the TAnalyticsService tests: runs the service on the fake request and gives the
 * response it wrote, and reads the rows a report of the browser changed.
 */
abstract class ServiceTestCase extends AnalyticsTestCase
{
	/** An iPhone, which the module records as a mobile device. */
	public const PHONE = 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_5 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/17.5 Mobile/15E148 Safari/604.1';

	protected function setUp(): void
	{
		parent::setUp();
		// A new connection can have the object id of one a finished test let go.
		TAnalyticsSchema::reset();
		Prado::getLogger()->deleteLogs();
	}

	protected function tearDown(): void
	{
		Prado::getLogger()->deleteLogs();
		parent::tearDown();
	}

	/**
	 * Runs the service on the request as it stands.
	 * @param string $moduleID the ModuleID of the service
	 * @return RecordingResponse the response the service wrote, which is a new one for each run
	 */
	protected function runService(string $moduleID = 'analytics'): RecordingResponse
	{
		$this->response = new RecordingResponse();
		$this->app->setResponse($this->response);
		$service = new TAnalyticsService();
		$service->setModuleID($moduleID);
		$service->init(null);
		$service->run();
		return $this->response;
	}

	/**
	 * Posts a report of the browser to the collector.
	 * @param mixed $data the body, encoded as JSON unless it is a string
	 * @return RecordingResponse the response
	 */
	protected function collect(mixed $data): RecordingResponse
	{
		$this->request->post('analytics', 'collect', $data);
		return $this->runService();
	}

	/**
	 * Asks the report service for a report.
	 * @param array<string, mixed> $query the query variables
	 * @return RecordingResponse the response
	 */
	protected function report(array $query = []): RecordingResponse
	{
		$this->request->get('analytics', 'report', $query);
		return $this->runService();
	}

	/**
	 * Posts to the opt-out service.
	 * @param mixed $data the body, encoded as JSON unless it is a string
	 * @return RecordingResponse the response
	 */
	protected function optOut(mixed $data): RecordingResponse
	{
		$this->request->post('analytics', 'optout', $data);
		return $this->runService();
	}

	/**
	 * Records a page view of a page, as a GET of the page service does.
	 * @param TAnalyticsModule $module the module
	 * @param string $page the page
	 * @param ?string $visitor the visitor cookie the request carries; null for a new visitor
	 * @return array<string, mixed> the row of the hit
	 */
	protected function pageView(TAnalyticsModule $module, string $page = 'Home', ?string $visitor = null): array
	{
		$this->request->get('page', $page);
		$this->service->pagePath = $page;
		$this->response = new RecordingResponse();
		$this->app->setResponse($this->response);
		if ($visitor !== null && $this->request->getCookies()->findCookieByName('_pa') === null) {
			$this->request->addCookie('_pa', $visitor);
		}
		$hit = $this->hit($module);
		$this->assertNotNull($hit, 'the page view is recorded');
		return $hit;
	}

	/**
	 * @param TAnalyticsModule $module the module
	 * @param string $key the key of a hit
	 * @return array<string, mixed> the row of the hit
	 */
	protected function hitOf(TAnalyticsModule $module, string $key): array
	{
		$hit = TestDatabase::typedRow($module->getStore()->findHit($key));
		$this->assertNotNull($hit, 'the hit exists');
		return $hit;
	}

	/**
	 * @param TAnalyticsModule $module the module
	 * @param array<string, mixed> $hit the row of a hit
	 * @return array<string, mixed> the row of its session
	 */
	protected function sessionOf(TAnalyticsModule $module, array $hit): array
	{
		$session = TestDatabase::typedRow($module->getStore()->findSession((int) $hit['session_id']));
		$this->assertNotNull($session, 'the session exists');
		return $session;
	}

	/**
	 * @param TAnalyticsModule $module the module
	 * @return array<string, int> the heat-map cells, as `kind device selector gx gy` => count
	 */
	protected function cells(TAnalyticsModule $module): array
	{
		$cells = [];
		foreach ($this->rows($module, TAnalyticsSchema::HEAT) as $row) {
			$cells[$row['kind'] . ' ' . $row['device'] . ' [' . $row['selector'] . '] ' . $row['gx'] . ' ' . $row['gy']] = (int) $row['n'];
		}
		\ksort($cells);
		return $cells;
	}

	/**
	 * @param array<string, mixed> $row a row
	 * @param string[] $columns column names
	 * @return array<string, mixed> those columns of the row
	 */
	protected function pick(array $row, array $columns): array
	{
		$picked = [];
		foreach ($columns as $column) {
			$picked[$column] = $row[$column];
		}
		return $picked;
	}

	/**
	 * @return string[] the errors the service logged
	 */
	protected function logged(): array
	{
		$messages = [];
		foreach (Prado::getLogger()->getLogs(TLogger::ERROR) as $log) {
			if (\is_a((string) $log[TLogger::LOG_CATEGORY], TAnalyticsService::class, true)) {
				$messages[] = (string) $log[TLogger::LOG_MESSAGE];
			}
		}
		return $messages;
	}
}
