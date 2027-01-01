<?php namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Year and month in urls of news (slug_year_month in package's config)
 */
class NewsYearMonthTest extends TestCase {

	protected function setUp(): void
	{
		parent::setUp();
		$this->requirePackage('news');
	}

	protected function tearDown(): void
	{
		if ($this->app)
		{
			DB::table('resource')->delete(); // uses languages
			DB::table('language')->where('locale', 'sl')->delete();
		}
		parent::tearDown();
	}

	public function testTurnedOffByDefault()
	{
		$id = $this->addNews('title', '2020-01-15');
		$this->rebootApplication();

		$this->assertSame('http://localhost/en/news/title', $this->url('news::slug::item-' . $id));
		$this->assertSame('http://localhost/en/news/title', $this->url('news::slug::title'));
		$this->get('/en/news/title')->assertStatus(200);
		$this->get('/en/news/2020/1/title')->assertStatus(404);
	}

	public function testUrls()
	{
		$id = $this->addNews('title', '2020-01-15');
		$this->rebootWithConfig([ 'slug_year_month' => true ]);

		$this->get('/en/news/2020/1/title')->assertStatus(200)->assertSee('Title ' . $id);
		foreach ([ 'title', '2020/01/title', '2020/2/title', '2020/1', '2020' ] as $path)
		{
			$this->get('/en/news/' . $path)->assertStatus(404);
		}
		$this->assertFalse(Route::has('news::slug::title'));
	}

	public function testSameSlugInDifferentMonths()
	{
		$january_id  = $this->addNews('newsletter', '2020-01-31');
		$february_id = $this->addNews('newsletter', '2020-02-01');
		$december_id = $this->addNews('newsletter', '2019-12-31');
		$this->rebootWithConfig([ 'slug_year_month' => true ]);

		foreach ([ '2020/1' => $january_id, '2020/2' => $february_id, '2019/12' => $december_id ] as $month=>$id)
		{
			$this->get('/en/news/' . $month . '/newsletter')->assertStatus(200)->assertSee('Title ' . $id);
			$this->assertSame('http://localhost/en/news/' . $month . '/newsletter', $this->url('news::slug::item-' . $id));
		}
	}

	// package's view, because a site can have its own
	public function testIndexView()
	{
		$id = $this->addNews('title', '2020-01-15');
		foreach ([ false => '/en/news/title', true => '/en/news/2020/1/title' ] as $year_month=>$path)
		{
			$this->rebootWithConfig([ 'slug_year_month' => (bool)$year_month ]);
			$this->app['view']->prependNamespace('news', self::packageDir('news') . '/resources/views');
			$this->get('/en/news')->assertStatus(200)->assertSee($path . '"', false);
		}
	}

	public function testSlugRoutesAtRoot()
	{
		$id = $this->addNews('title', '2020-01-15');
		$this->rebootWithConfig([ 'slug_year_month' => true, 'slug_routes_at_root' => true ]);

		$this->get('/en/2020/1/title')->assertStatus(200);
		$this->get('/en/news/2020/1/title')->assertStatus(200);
		$this->get('/en/title')->assertStatus(404);
		$this->assertSame('http://localhost/en/2020/1/title', $this->url('news::slug::item-' . $id));
	}

	public function testSlugOfDeletedItem()
	{
		$this->addTexts(123456, [ 'slug' => 'orphan' ]);
		$this->rebootWithConfig([ 'slug_year_month' => true ]);
		$this->get('/en/news')->assertStatus(200);
		$this->assertFalse(Route::has('news::slug::item-123456'));
	}

	public function testContentLinks()
	{
		$id_sl = DB::table('language')->insertGetId([ 'locale' => 'sl', 'name' => 'Slovenščina' ], 'id_language');
		$january_id  = $this->addNews('newsletter', '2020-01-15');
		$february_id = $this->addNews('newsletter', '2020-02-15');
		$this->addTexts($january_id, [ 'slug' => 'novice' ], $id_sl);
		$this->rebootWithConfig([ 'slug_year_month' => true ]);

		$helper = $this->app->make('\Neonbug\Common\Helpers\ContentLinkHelper');
		$this->login(); // resolves the current language
		$links = [];
		foreach ([ $january_id, $february_id ] as $id)
		{
			$item = \Neonbug\News\Models\News::find($id);
			$this->app->make('ResourceRepository')->inflateObjectWithValues($item, 1);
			$links[$id] = $helper->getLinks($item, 'news');
		}
		$this->assertStringEndsWith('/en/news/2020/1/newsletter', $links[$january_id]['en']);
		$this->assertStringEndsWith('/2020/1/novice', $links[$january_id]['sl']);
		$this->assertStringEndsWith('/en/news/2020/2/newsletter', $links[$february_id]['en']);
		$this->assertSame('', $links[$february_id]['sl']);
	}

	public function testExport()
	{
		if (!class_exists('PhpOffice\PhpSpreadsheet\Spreadsheet')) $this->markTestSkipped('PhpSpreadsheet is not installed.');
		$this->addNews('newsletter', '2020-01-15');
		$this->addNews('newsletter', '2020-02-15');
		$this->rebootWithConfig([ 'slug_year_month' => true ]);
		config([ 'neonbug.news.list.fields.link' => [ 'type' => 'content-link' ] ]);

		$this->login();
		$response = $this->get('/en/admin/news/list?export=xlsx')->assertStatus(200);
		$path = $response->baseResponse->getFile()->getPathname();
		$rows = \PhpOffice\PhpSpreadsheet\IOFactory::load($path)->getActiveSheet()->toArray(null, false, false);
		unlink($path);

		$cells = implode(' ', array_merge(...$rows));
		$this->assertStringContainsString('/en/news/2020/1/newsletter', $cells);
		$this->assertStringContainsString('/en/news/2020/2/newsletter', $cells);
	}

	public function testCheckSlug()
	{
		$id = $this->addNews('taken', '2020-01-15');
		$this->login();

		config([ 'neonbug.news.slug_year_month' => true ]);
		$this->assertFalse($this->isSlugValid('taken', '2020-01-31'));
		$this->assertTrue($this->isSlugValid('taken', '2020-02-01'));
		$this->assertTrue($this->isSlugValid('taken', '2021-01-15'));
		$this->assertTrue($this->isSlugValid('free', '2020-01-15'));
		$this->assertTrue($this->isSlugValid('taken', '2020-01-15', $id));
		$this->assertTrue($this->isSlugValid('taken', '2020-01-15', -1, 2)); // other language
		$this->assertFalse($this->isSlugValid('taken', '')); // url isn't known without a date

		config([ 'neonbug.news.slug_year_month' => false ]);
		$this->assertFalse($this->isSlugValid('taken', '2020-02-01'));
	}

	//== helpers ==

	// routes are registered while booting, so config has to be changed before that
	private function rebootWithConfig(array $values)
	{
		self::$package_config = [ 'news' => $values ];
		$this->rebootApplication();
	}

	private function url($route_name)
	{
		return 'http://localhost' . route($route_name, [], false);
	}

	private function isSlugValid($slug, $date, $id_item = -1, $id_language = 1)
	{
		return $this->post('/en/admin/news/check-slug', [
			'_token' => $this->app['session']->token(), 'id_language' => $id_language, 'name' => 'slug',
			'value' => $slug, 'id_item' => $id_item, 'dates' => [ 'published_from_date' => $date ]
		])->assertStatus(200)->json('valid');
	}

	private function addNews($slug, $date)
	{
		$id = DB::table('news')->insertGetId(
			[ 'published' => true, 'published_from_date' => $date, 'main_image' => '', 'id_user' => 1 ], 'id_news');
		$this->addTexts($id, [ 'title' => 'Title ' . $id, 'slug' => $slug ]);
		return $id;
	}

	private function addTexts($id, array $texts, $id_language = 1)
	{
		foreach ($texts as $column=>$value)
		{
			DB::table('resource')->insert([ 'id_language' => $id_language, 'table_name' => 'news', 'column_name' => $column,
				'value' => $value, 'id_row' => $id ]);
		}
	}

}
