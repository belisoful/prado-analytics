<?php

namespace belisoful\Analytics\Test\Unit;

use belisoful\Analytics\TAnalyticsModule;
use Prado\Security\Permissions\IPermissions;
use Prado\Security\Permissions\TPermissionEvent;

class TAnalyticsModuleAccessTest extends ModuleTestCase
{
	public function testAGuestDoesNotViewTheReports(): void
	{
		$module = $this->createModule(['ViewUsers' => 'guest', 'ViewRoles' => 'Guest']);
		$this->assertFalse($module->canView());
		$this->assertFalse($module->canView(new FakeUser('guest', true, ['Guest', 'Administrator'])));
	}

	public function testAUserInARoleOfViewRolesViewsTheReports(): void
	{
		$module = $this->createModule();
		$this->login('ada', ['Editor', 'Administrator']);
		$this->assertTrue($module->canView());
		$this->login('grace', ['Editor']);
		$this->assertFalse($module->canView());
		$this->login('linus');
		$this->assertFalse($module->canView());
	}

	public function testViewRolesNamesTheRoles(): void
	{
		$module = $this->createModule(['ViewRoles' => 'Analyst, Owner']);
		$this->assertFalse($module->canView(new FakeUser('ada', false, ['Administrator'])));
		$this->assertTrue($module->canView(new FakeUser('grace', false, ['Owner'])));
		$this->assertTrue($module->canView(new FakeUser('linus', false, ['Analyst', 'Editor'])));
	}

	public function testAUserNamedInViewUsersViewsTheReports(): void
	{
		$module = $this->createModule(['ViewUsers' => 'Ada, grace', 'ViewRoles' => '']);
		$this->assertTrue($module->canView(new FakeUser('ada', false)));
		$this->assertTrue($module->canView(new FakeUser('GRACE', false)));
		$this->assertFalse($module->canView(new FakeUser('linus', false, ['Administrator'])));
		$this->assertFalse($module->canView(new FakeUser('ada', true)), 'a guest of that name does not');
	}

	public function testWithoutRolesOrUsersNobodyViewsTheReports(): void
	{
		$module = $this->createModule(['ViewRoles' => '']);
		$this->assertFalse($module->canView(new FakeUser('ada', false, ['Administrator'])));
	}

	public function testAStarInViewUsersAdmitsEveryone(): void
	{
		$module = $this->createModule(['ViewUsers' => 'ada, *', 'ViewRoles' => '']);
		$this->assertTrue($module->canView(), 'the guest of the request');
		$this->assertTrue($module->canView(new FakeUser('guest', true)));
		$this->assertTrue($module->canView(new FakeUser('linus', false)));
	}

	public function testTheUserOfTheRequestIsAskedAboutWithoutAUser(): void
	{
		$module = $this->createModule();
		$this->assertFalse($module->canView());
		$this->login('ada', ['Administrator']);
		$this->assertTrue($module->canView());
		$this->assertFalse($module->canView(new FakeUser('grace', false)), 'a given user is the one asked about');
	}

	public function testABehaviorCanDenyTheReports(): void
	{
		$module = $this->createModule(['ViewUsers' => 'ada']);
		$hooks = new ModuleHooks();
		$hooks->denyView = true;
		$module->attachBehavior('hooks', $hooks);
		$administrator = new FakeUser('grace', false, ['Administrator']);
		$this->assertFalse($module->canView($administrator));
		$this->assertFalse($module->canView(new FakeUser('ada', false)));
		$this->assertContains(['dyViewAnalytics', false], $hooks->raised);

		$hooks->denyView = false;
		$this->assertTrue($module->canView($administrator));
		$this->assertFalse($module->canView(new FakeUser('linus', false)), 'a behavior that does not deny admits nobody');
		$hooks->denyView = null;
		$this->assertTrue($module->canView($administrator));
		$module->detachBehavior('hooks');
		$this->assertTrue($module->canView($administrator));
	}

	public function testABehaviorIsNotAskedAboutAGuestOrWithAStar(): void
	{
		$module = $this->createModule();
		$hooks = new ModuleHooks();
		$hooks->denyView = true;
		$module->attachBehavior('hooks', $hooks);
		$this->assertFalse($module->canView());
		$this->assertSame([], $hooks->raised);

		$module->setViewUsers('*');
		$this->assertTrue($module->canView(new FakeUser('ada', false)));
		$this->assertSame([], $hooks->raised);
	}

	public function testTheModuleOffersThePermissionToViewTheReports(): void
	{
		$module = $this->createModule();
		$this->assertInstanceOf(IPermissions::class, $module);
		$permissions = $module->getPermissions(null);
		$this->assertCount(1, $permissions);
		$this->assertInstanceOf(TPermissionEvent::class, $permissions[0]);
		$this->assertSame(TAnalyticsModule::PERM_ANALYTICS_VIEW, $permissions[0]->getName());
		$this->assertSame('analytics_view', $permissions[0]->getName());
		$this->assertSame('View the analytics reports and the on-page manager.', $permissions[0]->getDescription());
		$this->assertSame(['dyviewanalytics'], \array_map('strtolower', $permissions[0]->getEvents()));
	}
}
