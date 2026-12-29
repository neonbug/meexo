<?php namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AdminListTest extends TestCase {

	private $view_dir;

	protected function tearDown(): void
	{
		if ($this->view_dir !== null) (new \Illuminate\Filesystem\Filesystem())->deleteDirectory($this->view_dir);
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
		$this->assertSame('', end($row)); // content link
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

	//== helpers ==

	private function addNews($title, array $values = [])
	{
		$id = DB::table('news')->insertGetId($values +
			[ 'published' => true, 'published_from_date' => '2020-01-01', 'main_image' => '', 'id_user' => 1 ], 'id_news');
		$this->addTexts('news', $id, [ 'title' => $title, 'slug' => 'slug-' . $id ]);
		return $id;
	}

	private function addTexts($package, $id, array $texts)
	{
		foreach ($texts as $column=>$value)
		{
			DB::table('resource')->insert([ 'id_language' => 1, 'table_name' => $package, 'column_name' => $column,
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
