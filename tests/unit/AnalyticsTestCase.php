<?php

namespace belisoful\Analytics\Test\Unit;

use belisoful\Analytics\TAnalyticsModule;
use PHPUnit\Framework\TestCase;
use Prado\Data\TDbConnection;
use Prado\Prado;
use Prado\Security\TSecurityManager;
use Prado\TApplication;
use Prado\Util\Clock\TMockClock;

/**
 * The base of tests that need a request or a module: installs a FakeRequest, a RecordingResponse,
 * a guest FakeUser, a FakePageService, a TSecurityManager with a fixed key and a TMockClock at
 * 2026-09-29 12:00:00 UTC, and in tearDown() restores the application's own and removes the modules, services and
 * event handlers a test added.
 */
abstract class AnalyticsTestCase extends TestCase
{
	/** 2026-09-29 12:00:00 UTC */
	public const NOW = 1790683200;

	/** The day number of {@see NOW}. */
	public const TODAY = 20725;

	/** The application events a module attaches handlers to. */
	private const EVENTS = ['onInitComplete', 'onAuthenticationComplete', 'onPreFlushOutput', 'onEndRequest'];

	protected TApplication $app;

	protected FakeRequest $request;

	protected RecordingResponse $response;

	protected TMockClock $clock;

	protected FakePageService $service;

	/** @var array<string, mixed> */
	private array $_saved = [];

	/** @var string[] module ids a test registered */
	private array $_modules = [];

	/** @var array<string, int> application event => the handlers it had before the test */
	private array $_handlers = [];

	/** @var string[] the ids of the services registered before the test */
	private array $_services = [];

	protected function setUp(): void
	{
		TestDatabase::reset();
		$this->app = Prado::getApplication();
		foreach (['_request', '_response', '_user', '_security', '_clock', '_service'] as $property) {
			$this->_saved[$property] = $this->findProperty($property)?->getValue($this->app);
		}
		foreach (self::EVENTS as $event) {
			$this->_handlers[$event] = $this->app->getEventHandlers($event)->getCount();
		}
		$this->_services = \array_keys($this->app->getRegisteredServices());
		$this->request = new FakeRequest();
		$this->response = new RecordingResponse();
		$this->clock = new TMockClock();
		$this->clock->setTime(self::NOW);
		$this->app->setRequest($this->request);
		$this->app->setResponse($this->response);
		$this->app->setUser(new FakeUser());
		$security = new TSecurityManager();
		$security->setValidationKey('prado-analytics-test-key');
		$this->app->setSecurityManager($security);
		$this->app->setClock($this->clock);
		$this->service = new FakePageService();
		$this->app->setService($this->service);
	}

	protected function tearDown(): void
	{
		// setModule() refuses a registered id, so the test's modules are removed from the registry directly.
		$modules = $this->findProperty('_modules');
		$registry = $modules->getValue($this->app);
		foreach ($this->_modules as $id) {
			unset($registry[$id]);
		}
		$modules->setValue($this->app, $registry);
		$this->_modules = [];
		foreach (self::EVENTS as $event) {
			$handlers = $this->app->getEventHandlers($event);
			while ($handlers->getCount() > $this->_handlers[$event]) {
				$handlers->removeAt($handlers->getCount() - 1);
			}
		}
		foreach (\array_diff(\array_keys($this->app->getRegisteredServices()), $this->_services) as $id) {
			$this->app->unregisterService($id);
		}
		foreach ($this->_saved as $property => $value) {
			$this->findProperty($property)?->setValue($this->app, $value);
		}
	}

	/**
	 * Creates a module on an empty in-memory database, registers it as `analytics` and
	 * initializes it.
	 * @param array<string, mixed> $properties property => value, set before init()
	 * @param bool $init whether init() is called
	 * @return ProbeAnalyticsModule the module
	 */
	protected function createModule(array $properties = [], bool $init = true): ProbeAnalyticsModule
	{
		$module = new ProbeAnalyticsModule();
		$module->connection = TestDatabase::open();
		$module->setID('analytics');
		foreach ($properties as $name => $value) {
			$module->setSubProperty($name, $value);
		}
		$this->addModule('analytics', $module);
		if ($init) {
			$module->init(null);
		}
		return $module;
	}

	/**
	 * Runs the part of a page request a module records: the hit begins, and is written.
	 * @param TAnalyticsModule $module the module
	 * @return ?array<string, mixed> the row of the hit; null when none was written
	 */
	protected function hit(TAnalyticsModule $module): ?array
	{
		$before = $module->getHitKey();
		$module->beginHit($this->app, null);
		$key = $module->getHitKey();
		$module->recordHit($this->app, null);
		// Without a hit of this request the module still names the hit written before it.
		return $key === null || $key === $before ? null : TestDatabase::typedRow($module->getStore()->findHit($key));
	}

	/**
	 * @param TAnalyticsModule $module the module
	 * @param string $table a table of the schema, without a prefix
	 * @return array<int, array<string, mixed>> every row of the table, in id order
	 */
	protected function rows(TAnalyticsModule $module, string $table): array
	{
		$store = $module->getStore();
		return TestDatabase::typed($store->getConnection()->createCommand('SELECT * FROM ' . $store->table($table) . ' ORDER BY id')->queryAll());
	}

	protected function login(string $name, array $roles = []): FakeUser
	{
		$user = new FakeUser($name, false, $roles);
		$this->app->setUser($user);
		return $user;
	}

	protected function addModule(string $id, \Prado\IModule $module): void
	{
		$this->app->setModule($id, $module);
		$this->_modules[] = $id;
	}

	private function findProperty(string $name): ?\ReflectionProperty
	{
		for ($class = new \ReflectionClass($this->app); $class !== false; $class = $class->getParentClass()) {
			if ($class->hasProperty($name)) {
				return $class->getProperty($name);
			}
		}
		return null;
	}
}
