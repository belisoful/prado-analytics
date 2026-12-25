<?php

namespace belisoful\Analytics\Test\Unit;

use belisoful\Analytics\Data\TAnalyticsSchema;
use belisoful\Analytics\TAnalyticsService;
use belisoful\Analytics\TAnalyticsShellAction;
use Prado\Exceptions\TConfigurationException;
use Prado\Util\Log\TLogger;

class TAnalyticsModuleInitTest extends ModuleTestCase
{
	public function testInitRegistersTheServiceOfTheModule(): void
	{
		$this->assertNull($this->app->getRegisteredService('analytics'));
		$this->createModule();
		$this->assertSame([TAnalyticsService::class, ['ModuleID' => 'analytics'], null], $this->app->getRegisteredService('analytics'));
		$this->assertSame([], $this->logged());
	}

	public function testTheServiceIsRegisteredUnderServiceID(): void
	{
		$module = $this->createModule(['ServiceID' => 'stats']);
		$this->assertSame([TAnalyticsService::class, ['ModuleID' => 'analytics'], null], $this->app->getRegisteredService('stats'));
		$this->assertNull($this->app->getRegisteredService('analytics'));
		$this->assertSame('/index.php?stats=collect', $module->getServiceUrl('collect'));
	}

	public function testAConfiguredAnalyticsServiceIsKept(): void
	{
		$this->app->registerService('analytics', TAnalyticsService::class, ['ModuleID' => 'configured']);
		$this->createModule();
		$this->assertSame([TAnalyticsService::class, ['ModuleID' => 'configured'], null], $this->app->getRegisteredService('analytics'));
		$this->assertSame([], $this->logged());
	}

	public function testAnotherServiceUnderTheIdIsKeptAndWarnedOf(): void
	{
		$this->app->registerService('analytics', ModuleOtherService::class);
		$this->createModule();
		$this->assertSame(ModuleOtherService::class, $this->app->getRegisteredService('analytics')[0]);
		$this->assertLogged('Service "analytics" is ' . ModuleOtherService::class . ', which is no TAnalyticsService', TLogger::WARNING);
	}

	public function testInitAttachesTheRequestHandlers(): void
	{
		$module = $this->createModule();
		$this->assertFalse($module->getIsTracking());

		$this->app->raiseEvent('onInitComplete', $this->app, null);
		$handlers = $this->service->getEventHandlers('onPreRunPage');
		$this->assertSame(1, $handlers->getCount());
		$this->assertSame([$module, 'preRunPage'], $handlers->itemAt(0));

		$this->app->raiseEvent('onAuthenticationComplete', $this->app, null);
		$this->assertTrue($module->getIsTracking());
		$this->assertSame(ProbeAnalyticsModule::key(1), $module->getHitKey());
		$this->assertSame([], $this->rows($module, TAnalyticsSchema::HIT), 'the hit is held until the output is flushed');

		$this->app->raiseEvent('onPreFlushOutput', $this->app, null);
		$this->assertCount(1, $this->rows($module, TAnalyticsSchema::HIT));

		$this->app->raiseEvent('onEndRequest', $this->app, null);
		$this->assertCount(1, $this->rows($module, TAnalyticsSchema::HIT));
		$this->assertSame(1, $this->session($module)['hits']);
		$this->assertSame(ProbeAnalyticsModule::key(1), $module->getHitKey());
	}

	public function testARequestThatEndsBeforeTheOutputIsFlushedIsWrittenAtItsEnd(): void
	{
		$module = $this->createModule();
		$this->app->raiseEvent('onAuthenticationComplete', $this->app, null);
		$this->response->status = 500;
		$this->app->raiseEvent('onEndRequest', $this->app, null);
		$hits = $this->rows($module, TAnalyticsSchema::HIT);
		$this->assertCount(1, $hits);
		$this->assertSame(500, $hits[0]['status']);
	}

	public function testInitRefusesATablePrefixThatIsNotValid(): void
	{
		$module = new class () extends ProbeAnalyticsModule {
			public function getTablePrefix(): string
			{
				return 'not-valid';
			}
		};
		$module->setID('analytics');
		$this->addModule('analytics', $module);
		$before = $this->app->getEventHandlers('onAuthenticationComplete')->getCount();
		try {
			$module->init(null);
			$this->fail('the prefix is refused');
		} catch (TConfigurationException $e) {
			$this->assertSame('analytics_db_prefix_invalid', $e->getErrorCode());
		}
		$this->assertNull($this->app->getRegisteredService('analytics'));
		$this->assertSame($before, $this->app->getEventHandlers('onAuthenticationComplete')->getCount());
	}

	public function testTheShellActionIsRegisteredOnlyInAShellApplication(): void
	{
		$module = $this->createProbe();
		$this->assertFalse($module->registerShellAction());

		$shell = new ModuleShellApplication(__DIR__ . '/app', false);
		$this->assertSame($this->app, \Prado\Prado::getApplication());
		$module->application = $shell;
		$this->assertTrue($module->registerShellAction());
		$this->assertTrue($shell->hasShellActionClass(TAnalyticsShellAction::class));
		$action = $shell->getShellActions()[TAnalyticsShellAction::class];
		$this->assertInstanceOf(TAnalyticsShellAction::class, $action);
		$this->assertSame($module, $action->getModule());

		$this->assertFalse($module->registerShellAction(), 'the action is registered once');
		$this->assertCount(1, $shell->getShellActions());
		$this->assertSame($action, $shell->getShellActions()[TAnalyticsShellAction::class]);
	}

	public function testInitRegistersTheShellActionInAShellApplication(): void
	{
		$shell = new ModuleShellApplication(__DIR__ . '/app', false);
		$module = $this->createProbe([], false);
		$module->application = $shell;
		$before = $this->app->getEventHandlers('onEndRequest')->getCount();
		$module->init(null);
		$this->assertSame($module, $shell->getShellActions()[TAnalyticsShellAction::class]->getModule());
		$this->assertSame([TAnalyticsService::class, ['ModuleID' => 'analytics'], null], $shell->getRegisteredService('analytics'));
		$this->assertSame($before, $this->app->getEventHandlers('onEndRequest')->getCount());
		foreach (['onInitComplete' => 'attachPageServiceHandler', 'onAuthenticationComplete' => 'beginHit', 'onPreFlushOutput' => 'recordHit', 'onEndRequest' => 'recordHit'] as $event => $method) {
			$this->assertSame([[$module, $method]], $shell->getEventHandlers($event)->toArray(), $event);
		}
	}

	public function testThePageServiceIsHookedOnce(): void
	{
		$module = $this->createModule();
		$module->attachPageServiceHandler($this->app, null);
		$module->attachPageServiceHandler($this->app, null);
		$this->assertSame(1, $this->service->getEventHandlers('onPreRunPage')->getCount());
	}

	public function testAnotherServiceIsNotHooked(): void
	{
		$module = $this->createModule();
		$other = new ModuleOtherService();
		$this->app->setService($other);
		$module->attachPageServiceHandler($this->app, null);
		$this->assertSame(0, $this->service->getEventHandlers('onPreRunPage')->getCount());

		$this->app->setService($this->service);
		$module->attachPageServiceHandler($this->app, null);
		$this->assertSame(1, $this->service->getEventHandlers('onPreRunPage')->getCount(), 'the module was not marked as hooked');
	}
}
