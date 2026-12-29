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

	public function testOfflineSwitch()
	{
		config([ 'neonbug.common.online' => false ]);
		$this->get('/')->assertStatus(503)->assertSee('temporarily offline');
		$this->get('/en/admin/login')->assertStatus(200)->assertDontSee('temporarily offline');

		config([ 'neonbug.common.online' => true ]);
		$this->get('/')->assertStatus(200)->assertDontSee('temporarily offline');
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
