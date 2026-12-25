<?php

namespace belisoful\Analytics\Test\Unit;

use belisoful\Analytics\Data\TAnalyticsSchema;
use belisoful\Analytics\TAnalyticsModule;
use Prado\Data\TDbConnection;
use Prado\IO\TTextWriter;
use Prado\Prado;
use Prado\Util\Log\TLogger;
use Prado\Web\UI\THtmlWriter;

/**
 * The base of the TAnalyticsModule tests: beside what AnalyticsTestCase installs, an asset
 * manager that copies nothing and an empty log, and helpers that read what a module wrote and
 * what it logged.
 */
abstract class ModuleTestCase extends AnalyticsTestCase
{
	protected ModuleAssetManager $assets;

	private mixed $_assetManager = null;

	/** @var string[] the ids of the lazy modules a test registered */
	private array $_lazy = [];

	protected function setUp(): void
	{
		parent::setUp();
		$this->_assetManager = $this->appProperty('_assetManager')->getValue($this->app);
		$this->assets = new ModuleAssetManager();
		$this->app->setAssetManager($this->assets);
		Prado::getLogger()->deleteLogs();
	}

	protected function tearDown(): void
	{
		try {
			parent::tearDown();
		} finally {
			$this->appProperty('_assetManager')->setValue($this->app, $this->_assetManager);
			foreach (['_modules', '_lazyModules'] as $name) {
				$property = $this->appProperty($name);
				$registry = $property->getValue($this->app);
				foreach ($this->_lazy as $id) {
					unset($registry[$id]);
				}
				$property->setValue($this->app, $registry);
			}
			$this->_lazy = [];
			Prado::getLogger()->deleteLogs();
		}
	}

	/**
	 * Creates a ModuleProbe on an empty in-memory database, registered as `analytics`.
	 * @param array<string, mixed> $properties property => value, set before init()
	 * @param bool $init whether init() is called
	 * @return ModuleProbe the module
	 */
	protected function createProbe(array $properties = [], bool $init = true): ModuleProbe
	{
		$module = new ModuleProbe();
		$module->connection = new TDbConnection('sqlite::memory:');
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
	 * Registers a module the application loads when it is first asked for.
	 * @param string $id the id of the module
	 * @param string $class the class of the module
	 */
	protected function addLazyModule(string $id, string $class): void
	{
		$this->_lazy[] = $id;
		$lazy = $this->appProperty('_lazyModules');
		$lazy->setValue($this->app, $lazy->getValue($this->app) + [$id => [$class, ['lazy' => 'true'], null]]);
		$modules = $this->appProperty('_modules');
		$modules->setValue($this->app, $modules->getValue($this->app) + [$id => null]);
	}

	/**
	 * @param TAnalyticsModule $module the module
	 * @return array<string, mixed> the only session row
	 */
	protected function session(TAnalyticsModule $module): array
	{
		$rows = $this->rows($module, TAnalyticsSchema::SESSION);
		$this->assertCount(1, $rows, 'one session is recorded');
		return $rows[0];
	}

	/**
	 * Runs a page request and returns the session it made.
	 * @param array<string, mixed> $properties the properties of the module
	 * @return array<string, mixed> the session row
	 */
	protected function sessionOf(array $properties = []): array
	{
		$module = $this->createModule($properties);
		$this->assertNotNull($this->hit($module), 'the request is recorded');
		return $this->session($module);
	}

	/**
	 * Asserts that a row has the given values, each of the same type.
	 * @param array<string, mixed> $expected column => value
	 * @param ?array<string, mixed> $row the row
	 */
	protected function assertRow(array $expected, ?array $row): void
	{
		$this->assertNotNull($row, 'the row is written');
		foreach ($expected as $column => $value) {
			$this->assertArrayHasKey($column, $row);
			$this->assertSame($value, $row[$column], 'column ' . $column);
		}
	}

	/**
	 * Runs a page request and asserts that the module records nothing of it and sets no cookie.
	 * @param TAnalyticsModule $module the module
	 */
	protected function assertNotRecorded(TAnalyticsModule $module): void
	{
		$this->assertNull($this->hit($module), 'no hit is written');
		$this->assertFalse($module->getIsTracking(), 'the request is not recorded');
		$this->assertNull($module->getHitKey());
		$this->assertSame([], $this->rows($module, TAnalyticsSchema::SESSION));
		$this->assertSame([], $this->rows($module, TAnalyticsSchema::HIT));
		$this->assertSame([], $this->response->sent, 'no cookie is set');
	}

	/**
	 * Makes the request one of a page with a query, and runs it.
	 * @param TAnalyticsModule $module the module
	 * @param string $page the page of the page service
	 * @param array<string, mixed> $query the other query variables
	 * @return ?array<string, mixed> the row of the hit; null when none was written
	 */
	protected function visit(TAnalyticsModule $module, string $page = 'Home', array $query = []): ?array
	{
		$this->request->query = ['page' => $page] + $query;
		$this->request->uri = '/index.php?' . \http_build_query($this->request->query);
		$this->service->pagePath = $page;
		return $this->hit($module);
	}

	/**
	 * Gives the request the cookie the response last set, as a browser returns it.
	 */
	protected function returnCookie(): void
	{
		$cookie = $this->response->lastSent();
		$this->assertNotNull($cookie, 'a cookie was set');
		$this->request->addCookie($cookie->getName(), $cookie->getValue());
	}

	/**
	 * Hands a page to the module as the page service does before it runs the page.
	 * @param TAnalyticsModule $module the module
	 * @param FakePage $page the page
	 * @return FakePage the page, initialized
	 */
	protected function runPage(TAnalyticsModule $module, FakePage $page): FakePage
	{
		$module->attachPageServiceHandler($this->app, null);
		$this->service->onPreRunPage($page);
		return $page->runInit();
	}

	/**
	 * @param FakePage $page a page
	 * @param string $part what the client script manager renders: `HeadScripts`, `HeadScriptFiles`, `BeginScripts` or `ScriptFilesBegin`
	 * @return string the markup
	 */
	protected function rendered(FakePage $page, string $part): string
	{
		$writer = new THtmlWriter(new TTextWriter());
		$page->getClientScript()->{'render' . $part}($writer);
		return $writer->flush();
	}

	/**
	 * @param string $markup rendered script blocks
	 * @param string $global the global variable a configuration is assigned to
	 * @return ?array<string, mixed> the configuration; null when the markup assigns none
	 */
	protected function configOf(string $markup, string $global): ?array
	{
		if (\preg_match('/window\.' . $global . ' = (\{.*\});/', $markup, $match) !== 1) {
			return null;
		}
		return \json_decode($match[1], true, 512, JSON_THROW_ON_ERROR);
	}

	/**
	 * @param int $levels the levels of TLogger
	 * @return string[] the messages the module classes logged at those levels
	 */
	protected function logged(int $levels = TLogger::ERROR | TLogger::WARNING): array
	{
		$messages = [];
		foreach (Prado::getLogger()->getLogs($levels) as $log) {
			if (\is_a((string) $log[TLogger::LOG_CATEGORY], TAnalyticsModule::class, true)) {
				$messages[] = (string) $log[TLogger::LOG_MESSAGE];
			}
		}
		return $messages;
	}

	/**
	 * Asserts that one message was logged at a level, and that it begins with a text.
	 * @param string $start the beginning of the message
	 * @param int $level the level of TLogger
	 */
	protected function assertLogged(string $start, int $level = TLogger::ERROR): void
	{
		$messages = $this->logged($level);
		$this->assertCount(1, $messages, 'one message is logged');
		$this->assertStringStartsWith($start, $messages[0]);
	}

	protected function appProperty(string $name): \ReflectionProperty
	{
		for ($class = new \ReflectionClass($this->app); $class !== false; $class = $class->getParentClass()) {
			if ($class->hasProperty($name)) {
				return $class->getProperty($name);
			}
		}
		throw new \LogicException('The application has no property ' . $name);
	}
}
