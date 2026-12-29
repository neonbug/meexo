<?php namespace Tests\Feature;

use Tests\TestCase;

class PublicPagesTest extends TestCase {

	public function testHomePage()
	{
		$this->get('/')->assertStatus(200)->assertSee('lang="en"', false);
		$this->get('/en')->assertStatus(200);
	}

	public function testMissingPageUsesSiteErrorPage()
	{
		$this->get('/en/no-such-page')->assertStatus(404)->assertSee('contentpage');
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
