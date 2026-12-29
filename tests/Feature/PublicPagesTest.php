<?php namespace Tests\Feature;

use Tests\TestCase;

class PublicPagesTest extends TestCase {

	public function testHomePage()
	{
		$this->get('/')->assertStatus(200)->assertSee('lang="en"', false);
		$this->get('/en')->assertStatus(200);
	}

	public function testHomePageTitleIsTranslated()
	{
		$this->get('/')->assertSee('<title>Website title</title>', false);
	}

	public function testHomePageLoadsContactFormScriptOnlyIfPublished()
	{
		$script = public_path('vendor/contact_form/js/partial.js');
		if (file_exists($script)) unlink($script);
		$this->get('/')->assertStatus(200)->assertDontSee('partial.js');

		if (!is_dir(dirname($script))) mkdir(dirname($script), 0777, true);
		touch($script);
		$this->get('/')->assertStatus(200)->assertSee('vendor/contact_form/js/partial.js');
	}

	public function testMissingPageUsesSiteErrorPage()
	{
		$this->get('/en/no-such-page')->assertStatus(404)->assertSee('contentpage');
	}

	public function testUsersAreNotPublic()
	{
		foreach ([ '/en/user', '/en/user/index', '/en/user/item/1' ] as $url) $this->get($url)->assertStatus(404);
	}

	public function testOfflineSwitch()
	{
		config([ 'neonbug.common.online' => false ]);
		$this->get('/')->assertStatus(503)->assertSee('temporarily offline');
		$this->get('/en/admin/login')->assertStatus(200)->assertDontSee('temporarily offline');

		config([ 'neonbug.common.online' => true ]);
		$this->get('/')->assertStatus(200)->assertDontSee('temporarily offline');
	}

	// cached config has to contain Neonbug packages
	public function testPackagesAreLoadedWhenOptimizing()
	{
		$old_argv = $_SERVER['argv']; // used by bootstrap/providers.php
		$_SERVER['argv'] = [ 'artisan', 'optimize' ];
		try
		{
			$providers = require base_path('bootstrap/providers.php');
		}
		finally
		{
			$_SERVER['argv'] = $old_argv;
		}
		$this->assertContains('Neonbug\Common\Providers\ServiceProvider', $providers);
		$this->assertContains('Neonbug\Common\Translation\TranslationServiceProvider', $providers);
	}

	// routes depend on the current language and on slugs
	public function testRoutesAreNeverCached()
	{
		$path = $this->app->getCachedRoutesPath();
		try
		{
			$this->artisan('route:cache')->assertExitCode(0);
			$this->assertFileDoesNotExist($path);
		}
		finally
		{
			if (file_exists($path)) unlink($path); // would break the site
		}
	}

	// translations in the database replace the ones in files
	public function testTranslationsAreLoadedFromDatabase()
	{
		$this->assertInstanceOf(\Neonbug\Common\Translation\DatabaseLoader::class, $this->app->make('translator')->getLoader());
	}

	// web.php is only loaded once, and before packages
	public function testSiteRoutesAreFirst()
	{
		$names = array_map(function($route) { return $route->getName(); }, $this->app['router']->getRoutes()->getRoutes());
		$this->assertCount(1, array_keys($names, 'home'));
		$this->assertLessThan(array_search('admin-login', $names), array_search('home', $names));
	}

	public function testViewsCanBeCached()
	{
		$this->artisan('view:cache')->assertExitCode(0);
		$this->artisan('view:clear')->assertExitCode(0);
	}

	// routes with the same URI but different names have to coexist (see App\Http\RouteCollection)
	public function testRoutesWithSameUriKeepBothNames()
	{
		$this->requirePackage('news');

		$this->assertSame('/en/news', route('news::index', [], false));
		$this->assertSame('/en/news', route('news::index::en', [], false));
		$this->get('/en/news')->assertStatus(200);
		$this->assertSame('news::index', $this->app['router']->currentRouteName());
	}

}
