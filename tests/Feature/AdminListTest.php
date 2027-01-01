<?php namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AdminListTest extends TestCase {

	private $view_dir;

	protected function tearDown(): void
	{
		if ($this->view_dir !== null) (new \Illuminate\Filesystem\Filesystem())->deleteDirectory($this->view_dir);
		if ($this->app)
		{
			DB::table('resource')->delete(); // uses languages
			DB::table('language')->where('locale', 'sl')->delete();
		}
		parent::tearDown();
	}

	public function testNewestItemsAreFirst()
	{
		$this->requirePackage('news');
		$ids = [ $this->addNews('B'), $this->addNews('A'), $this->addNews('C') ];

		$table = $this->getListTable('news');
		$this->assertSame(array_reverse($ids), array_column($table['rows'], 0));
		$this->assertSame([ 'name' => 'id_news', 'desc' => true ], $table['default_sort']);
		$this->assertSame(25, $table['page_size']);
		$this->assertFalse($table['manual_order']);
	}

	public function testDefaultsCanBeChangedInConfig()
	{
		$this->requirePackage('news');
		$this->addNews('A');
		config([ 'neonbug.news.list.page_size' => 40, 'neonbug.news.list.default_sort' => [ 'title' => 'asc' ] ]);

		$table = $this->getListTable('news');
		$this->assertSame(40, $table['page_size']);
		$this->assertSame([ 25, 40, 50, 100 ], $table['page_sizes']);
		$this->assertSame([ 'name' => 'title', 'desc' => false ], $table['default_sort']);

		config([ 'neonbug.news.list.default_sort' => false ]);
		$this->assertNull($this->getListTable('news')['default_sort']);
	}

	public function testColumnWidth()
	{
		$this->requirePackage('news');
		config([
			'neonbug.news.list.fields.title.column_width'     => 300,
			'neonbug.news.list.fields.slug.column_width'      => null,
			'neonbug.news.list.fields.published.column_width' => ''
		]);

		$widths = array_column($this->getListTable('news')['columns'], 'width', 'name');
		$this->assertSame(300, $widths['title']);
		$this->assertNull($widths['slug']);
		$this->assertNull($widths['published']);
		$this->assertNull($widths['id_news']);
		$this->get('/en/admin/news/list')->assertSee('style="width: 300px;"', false);
	}

	public function testValues()
	{
		$this->requirePackage('news');
		$title = '</script><b>"Šola" & \'čaj\'</b>';
		$id = $this->addNews($title, [ 'published' => false, 'published_from_date' => '2020-02-01' ]);

		$row = $this->getRow($this->getListTable('news'), $id);
		$this->assertSame($title, $row['title']);
		$this->assertFalse($row['published']);
		$this->assertSame('2020-02-01 00:00:00', $row['published_from_date']);
	}

	public function testOnlyListedColumnsAreIncluded()
	{
		$this->requirePackage('news');
		$id = $this->addNews('Title');
		$this->addTexts('news', $id, [ 'contents' => 'Unlisted contents' ]);

		$this->login();
		$this->get('/en/admin/news/list')->assertStatus(200)->assertDontSee('Unlisted contents');
		$this->get('/en/admin/user/list')->assertStatus(200)
			->assertDontSee(DB::table('user')->where('id_user', 1)->value('password'), false);
	}

	public function testManualOrder()
	{
		$this->requirePackage('gallery');
		$ids = [];
		foreach ([ 30, 10, 20 ] as $ord)
		{
			$ids[] = DB::table('gallery')->insertGetId([ 'published' => true, 'main_image' => '', 'ord' => $ord ], 'id_gallery');
		}

		$table = $this->getListTable('gallery');
		$this->assertSame([ $ids[1], $ids[2], $ids[0] ], array_column($table['rows'], 0));
		$this->assertTrue($table['manual_order']);
		$this->assertNull($table['default_sort']);
		$this->assertSame(0, $table['page_size']);
	}

	public function testMissingValues()
	{
		$this->requirePackage('text');
		$id = DB::table('text')->insertGetId([], 'id_text');

		$row = $this->getRow($this->getListTable('text'), $id);
		$this->assertSame('', $row['title']);
		$this->assertSame('', $row['updated_at']);
		$this->assertSame([ 'en' => '' ], $row['link']);
	}

	public function testEmptyList()
	{
		$this->requirePackage('news');
		$this->assertSame([], $this->getListTable('news')['rows']);
	}

	public function testCustomFieldTypes()
	{
		$this->requirePackage('news');
		$id = $this->addNews('Title');
		$this->addTexts('news', $id, [ 'contents' => 'Unlisted contents' ]);
		$this->addView('list_fields/custom.blade.php', '<b>{{ $item->contents }}, {{ $route_prefix }}</b>');
		$this->addView('list_fields/date.blade.php', '<i>changed date</i>');
		config([ 'neonbug.news.list.fields.custom' => [ 'type' => 'custom' ] ]);

		$row = $this->getRow($this->getListTable('news'), $id);
		$this->assertSame([ null, '<b>Unlisted contents, news</b>' ], $row['custom']);
		$this->assertSame([ '2020-01-01 00:00:00', '<i>changed date</i>' ], $row['published_from_date']);
	}

	public function testSiteCanHaveItsOwnListView()
	{
		$this->requirePackage('news');
		$this->addNews('Title');
		$this->addView('list.blade.php', '{{ $package_name }}: @foreach ($items as $item) {{ $item->title }} @endforeach');

		$this->login();
		$this->get('/en/admin/news/list')->assertStatus(200)->assertSee('news:  Title', false);
	}

	public function testContentLinksInAllLanguages()
	{
		$this->requirePackage('text');
		$id_sl = $this->addSlovenian();
		$both_id = $this->addText([ 'slug' => 'about' ]);
		$this->addTexts('text', $both_id, [ 'slug' => 'o-nas' ], $id_sl);
		$en_id = $this->addText([ 'slug' => 'english' ]);
		$sl_id = $this->addText([ 'title' => 'Untranslated' ]);
		$this->addTexts('text', $sl_id, [ 'slug' => 'english' ], $id_sl); // the same slug as another item in English
		$none_id = $this->addText([ 'slug' => '' ]);
		$this->rebootApplication();

		$table = $this->getListTable('text');
		$links = $this->getRow($table, $both_id)['link'];
		$this->assertSame([ 'en', 'sl' ], array_keys($links));
		$this->assertMatchesRegularExpression('~/en/.*about$~', $links['en']);
		$this->assertMatchesRegularExpression('~/sl/.*o-nas$~', $links['sl']);
		foreach ($links as $url) $this->get($url)->assertStatus(200);

		$links = $this->getRow($table, $en_id)['link'];
		$this->assertMatchesRegularExpression('~/en/.*english$~', $links['en']);
		$this->assertSame('', $links['sl']);

		$links = $this->getRow($table, $sl_id)['link'];
		$this->assertSame('', $links['en']);
		$this->assertMatchesRegularExpression('~/sl/.*english$~', $links['sl']);

		$this->assertSame([ 'en' => '', 'sl' => '' ], $this->getRow($table, $none_id)['link']);
	}

	public function testContentLinksAreInTheSameOrderAsTabs()
	{
		$this->requirePackage('text');
		$this->addSlovenian();
		$id = $this->addText([ 'slug' => 'about' ]);
		$this->rebootApplication();

		$links = $this->getRow($this->getListTable('text'), $id)['link'];
		$html  = $this->get('/en/admin/text/add')->assertStatus(200)->getContent();
		preg_match_all('/ item" data-tab="(en|sl)"/', $html, $matches);
		$this->assertSame($matches[1], array_keys($links));
	}

	public function testContentLinksDontNeedQueriesForEachItem()
	{
		$this->requirePackage('text');
		$id_sl  = $this->addSlovenian();
		$counts = [];
		foreach ([ 1, 10 ] as $count)
		{
			for ($i=0; $i<$count; $i++)
			{
				$id = $this->addText([ 'slug' => 'en-' . $count . '-' . $i ]);
				$this->addTexts('text', $id, [ 'slug' => 'sl-' . $count . '-' . $i ], $id_sl);
			}
			$this->rebootApplication();
			$this->login();

			DB::enableQueryLog();
			$this->get('/en/admin/text/list')->assertStatus(200);
			$counts[] = sizeof(DB::getQueryLog());
		}
		$this->assertSame($counts[0], $counts[1]);
	}

	// sites with their own list view draw content links with a view from the package
	public function testContentLinkView()
	{
		$this->requirePackage('text');
		$view = '@foreach ($items as $item) [@include(\'common_admin::list_fields.content-link\')] @endforeach';

		$id = $this->addText([ 'slug' => 'about' ]);
		$this->rebootApplication();
		$this->addView('list.blade.php', $view);
		$this->assertMatchesRegularExpression('~^\[<a href="[^"]+/about">link</a>\]$~', $this->getListText());

		$this->addText([]);
		$this->assertStringContainsString('[<span>/</span>]', $this->getListText());

		$this->addSlovenian();
		$this->rebootApplication();
		$this->app['view']->prependNamespace('common_admin', $this->view_dir);
		$text = $this->getListText();
		$this->assertMatchesRegularExpression(
			'~\[<span class="content-links"><a href="[^"]+/about">en</a><span>sl</span></span>\]~', $text);
		$this->assertStringContainsString('[<span class="content-links"><span>en</span><span>sl</span></span>]', $text);
	}

	public function testExportSortedByContentLink()
	{
		$this->requirePackage('text');
		if (!class_exists('PhpOffice\PhpSpreadsheet\Spreadsheet')) $this->markTestSkipped('PhpSpreadsheet is not installed.');
		$this->addText([ 'slug' => 'b' ]);
		$this->addText([ 'slug' => 'a' ]);
		$this->rebootApplication();
		config([ 'neonbug.text.list.default_sort' => [ 'link' => 'asc' ] ]);

		$this->login();
		$response = $this->get('/en/admin/text/list?export=xlsx')->assertStatus(200);
		$path = $response->baseResponse->getFile()->getPathname();
		$rows = \PhpOffice\PhpSpreadsheet\IOFactory::load($path)->getActiveSheet()->toArray(null, false, false);
		unlink($path);
		$this->assertSame([ 'a', 'b' ], [ $rows[1][2], $rows[2][2] ]);
	}

	//== helpers ==

	private function addSlovenian()
	{
		return DB::table('language')->insertGetId([ 'locale' => 'sl', 'name' => 'Slovenščina' ], 'id_language');
	}

	private function addText(array $texts)
	{
		$id = DB::table('text')->insertGetId([], 'id_text');
		$this->addTexts('text', $id, $texts);
		return $id;
	}

	// returns contents of a custom list view without whitespace between tags
	private function getListText()
	{
		$this->login();
		$html = $this->get('/en/admin/text/list')->assertStatus(200)->getContent();
		return trim(preg_replace('/\s*([<>\[\]])\s*/', '$1', $html));
	}

	private function addNews($title, array $values = [])
	{
		$id = DB::table('news')->insertGetId($values +
			[ 'published' => true, 'published_from_date' => '2020-01-01', 'main_image' => '', 'id_user' => 1 ], 'id_news');
		$this->addTexts('news', $id, [ 'title' => $title, 'slug' => 'slug-' . $id ]);
		return $id;
	}

	private function addTexts($package, $id, array $texts, $id_language = 1)
	{
		foreach ($texts as $column=>$value)
		{
			DB::table('resource')->insert([ 'id_language' => $id_language, 'table_name' => $package, 'column_name' => $column,
				'value' => $value, 'id_row' => $id ]);
		}
	}

	// the same as a view in resources/views/vendor/common_admin
	private function addView($path, $contents)
	{
		if ($this->view_dir === null)
		{
			$this->view_dir = str_replace('\\', '/', storage_path('framework/testing')) . '/views-' . uniqid();
			$this->app['view']->prependNamespace('common_admin', $this->view_dir);
		}
		$file = $this->view_dir . '/' . $path;
		if (!is_dir(dirname($file))) mkdir(dirname($file), 0777, true);
		file_put_contents($file, $contents);
	}

	private function getListTable($package)
	{
		$this->login();
		$html = $this->get('/en/admin/' . $package . '/list')->assertStatus(200)->getContent();
		$this->assertSame(1, preg_match('/^\s*table: (\{"columns".*\})\s*$/m', $html, $matches));
		return json_decode($matches[1], true, 512, JSON_THROW_ON_ERROR);
	}

	private function getRow(array $table, $id)
	{
		foreach ($table['rows'] as $row)
		{
			if ($row[0] == $id) return array_combine(array_column($table['columns'], 'name'), array_slice($row, 1));
		}
		$this->fail('Item ' . $id . ' is not on the list.');
	}

}
