<?php

namespace belisoful\Analytics\Test\Unit;

use belisoful\Analytics\Data\TAnalyticsSchema;

class TAnalyticsModulePathTest extends ModuleTestCase
{
	private ?ProbeAnalyticsModule $_module = null;

	private function path(string $uri, array $query, array $properties = []): string
	{
		$module = $this->_module ??= $this->createModule($properties);
		$this->request->uri = $uri;
		$this->request->query = $query;
		return $module->resolvePath($this->request);
	}

	public function testThePathIsThatOfTheUrlWithTheServiceParameter(): void
	{
		$this->assertSame('/index.php?page=Home', $this->path('/index.php?page=Home', ['page' => 'Home']));
	}

	public function testOtherQueryParametersAreNotPartOfThePath(): void
	{
		$this->assertSame(
			'/index.php?page=Shop.Item',
			$this->path('/index.php?page=Shop.Item&id=7&utm_source=mail&token=secret', ['page' => 'Shop.Item', 'id' => '7', 'utm_source' => 'mail', 'token' => 'secret'])
		);
	}

	public function testAPathWithoutAQueryIsThePath(): void
	{
		$this->assertSame('/shop/red-shoes', $this->path('/shop/red-shoes', []));
		$this->assertSame('/shop/red-shoes', $this->path('/shop/red-shoes?ref=home#reviews', ['ref' => 'home']));
	}

	public function testAUrlWithoutAPathIsTheRoot(): void
	{
		$this->assertSame('/', $this->path('', []));
	}

	public function testAQueryWithoutAPathIsOfTheRoot(): void
	{
		$this->assertSame('/?page=Home', $this->path('?page=Home', ['page' => 'Home']));
	}

	public function testAUrlThatDoesNotParseIsTheRoot(): void
	{
		$this->assertSame('/?page=Home', $this->path('//', ['page' => 'Home']));
	}

	public function testTheServiceParameterIsThatOfTheServiceOfTheRequest(): void
	{
		$module = $this->createModule();
		$this->request->serviceID = 'json';
		$this->request->uri = '/index.php?json=cart&page=Home';
		$this->request->query = ['json' => 'cart', 'page' => 'Home'];
		$this->assertSame('/index.php?json=cart', $module->resolvePath($this->request));
		$this->request->serviceID = '';
		$this->assertSame('/index.php', $module->resolvePath($this->request));
	}

	public function testAServiceParameterThatIsNoTextIsNotKept(): void
	{
		$this->assertSame('/index.php', $this->path('/index.php?page[]=Home', ['page' => ['Home']]));
	}

	public function testQueryParametersAreKeptInTheOrderTheyAreConfigured(): void
	{
		$this->assertSame(
			'/index.php?page=Shop&category=shoes&sort=price',
			$this->path(
				'/index.php?sort=price&id=7&page=Shop&category=shoes',
				['sort' => 'price', 'id' => '7', 'page' => 'Shop', 'category' => 'shoes'],
				['QueryParameters' => 'category, sort, color']
			)
		);
	}

	public function testAQueryParameterThatIsEmptyOrNoTextIsNotKept(): void
	{
		$this->assertSame(
			'/list?sort=price',
			$this->path('/list?category=&sort=price&color[]=red', ['category' => '', 'sort' => 'price', 'color' => ['red']], ['QueryParameters' => 'category,sort,color'])
		);
	}

	public function testAQueryParameterNamedAsTheServiceIsKeptOnce(): void
	{
		$this->assertSame('/index.php?page=Home&id=7', $this->path('/index.php?page=Home&id=7', ['page' => 'Home', 'id' => '7'], ['QueryParameters' => 'page,id']));
	}

	public function testKeptValuesAreEncoded(): void
	{
		$this->assertSame(
			'/search?page=A%2FB&q=red%20shoes%20%26%20boots',
			$this->path('/search?q=red+shoes+%26+boots&page=A%2FB', ['q' => 'red shoes & boots', 'page' => 'A/B'], ['QueryParameters' => 'q'])
		);
	}

	public function testThePathIsHeldTo255Bytes(): void
	{
		$long = '/' . \str_repeat('segment/', 40);
		$path = $this->path($long, []);
		$this->assertSame(\substr($long, 0, 255), $path);
		$this->assertSame(255, \strlen($path));
	}

	public function testAPathThatIsCutKeepsWholeCharacters(): void
	{
		$path = $this->path('/' . \str_repeat('é', 200), []);
		$this->assertSame('/' . \str_repeat('é', 127), $path);
	}

	public function testABehaviorCanResolveThePath(): void
	{
		$module = $this->createModule();
		$hooks = new ModuleHooks();
		$hooks->path = " /products/:id\n";
		$module->attachBehavior('hooks', $hooks);
		$this->request->uri = '/products/7';
		$this->request->query = [];
		$this->assertSame('/products/:id', $module->resolvePath($this->request));
		$this->assertSame([['dyResolvePath', '/products/7']], $hooks->raised);

		$this->assertRow(['path' => '/products/:id'], $this->hit($module));
		$this->assertRow(['entry_path' => '/products/:id', 'exit_path' => '/products/:id'], $this->session($module));

		$hooks->path = null;
		$this->assertSame('/products/7', $module->resolvePath($this->request));
	}

	public function testTheRecordedPathIsTheResolvedPath(): void
	{
		$module = $this->createModule(['QueryParameters' => 'id']);
		$this->assertRow(['path' => '/index.php?page=Shop.Item&id=7'], $this->visit($module, 'Shop.Item', ['id' => '7', 'ref' => 'home']));
		$this->assertRow(['entry_path' => '/index.php?page=Shop.Item&id=7'], $this->session($module));
	}

	public function testAnExcludedPathIsMatchedAsABehaviorResolvesIt(): void
	{
		$module = $this->createModule(['ExcludePaths' => '/products/:id']);
		$hooks = new ModuleHooks();
		$hooks->path = '/products/:id';
		$module->attachBehavior('hooks', $hooks);
		$this->request->uri = '/products/7';
		$this->request->query = [];
		$this->assertNotRecorded($module);
		$this->assertSame([], $this->rows($module, TAnalyticsSchema::EVENT));
	}
}
