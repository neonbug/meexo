<?php namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use Tests\TestCase;

class AdminListExportTest extends TestCase {

	private $path = null;

	protected function tearDown(): void
	{
		if ($this->path !== null) unlink($this->path);
		if ($this->app)
		{
			DB::table('resource')->delete(); // uses languages
			DB::table('language')->where('locale', 'sl')->delete();
		}
		parent::tearDown();
	}

	public function testButtonIsOnlyShownWithPhpSpreadsheet()
	{
		$this->login();
		$response = $this->get('/en/admin/user/list')->assertStatus(200);

		if (class_exists(Spreadsheet::class))
		{
			$response->assertSee('user/list?export=xlsx')->assertSee('Export to Excel');
			return;
		}
		$response->assertDontSee('export=xlsx');
		$this->get('/en/admin/user/list?export=xlsx')->assertStatus(404);
	}

	public function testExportCanBeDisabledInConfig()
	{
		config([ 'neonbug.user.list.export' => false ]);

		$this->login();
		$this->get('/en/admin/user/list')->assertStatus(200)->assertDontSee('export=xlsx');
		$this->get('/en/admin/user/list?export=xlsx')->assertStatus(404);
	}

	public function testOnlyAdminsCanExport()
	{
		$this->requirePhpSpreadsheet();
		$response = $this->get('/en/admin/user/list?export=xlsx');
		$this->assertNotSame(200, $response->getStatusCode());
	}

	public function testFile()
	{
		$this->requirePackage('news');
		$this->addNews('A');

		$sheet = $this->export('news');
		$this->assertSame('news', $sheet->getTitle());
		$this->assertSame('A2', $sheet->getFreezePane());
		$this->assertSame('A1:F2', $sheet->getAutoFilter()->getRange());
		$this->assertTrue($sheet->getStyle('A1')->getFont()->getBold());
		$this->assertSame([ 'Id', 'Title', 'Url', 'Published', 'Published from', 'Updated' ], $this->getRows($sheet)[0]);
	}

	public function testValues()
	{
		$this->requirePackage('news');
		$id = $this->addNews('=1+1', [ 'published' => false, 'published_from_date' => '2020-02-01' ]);
		$this->addTexts('news', $id, [ 'contents' => 'Unlisted contents' ]);

		$sheet = $this->export('news');
		$this->assertSame($id, $sheet->getCell('A2')->getValue());
		$this->assertSame('=1+1', $sheet->getCell('B2')->getValue());
		$this->assertSame(DataType::TYPE_STRING, $sheet->getCell('B2')->getDataType());
		$this->assertSame('No', $sheet->getCell('D2')->getValue());
		$this->assertSame(DataType::TYPE_NUMERIC, $sheet->getCell('E2')->getDataType());
		$this->assertSame('01. 02. 2020', $sheet->getCell('E2')->getFormattedValue());
		$this->assertNull($sheet->getCell('F2')->getValue());
	}

	public function testAllLanguages()
	{
		$this->requirePackage('text');
		$id_sl = DB::table('language')->insertGetId([ 'locale' => 'sl', 'name' => 'Slovenščina' ], 'id_language');

		$id = DB::table('text')->insertGetId([], 'id_text');
		$this->addTexts('text', $id, [ 'title' => 'About', 'slug' => 'about' ]);
		$this->addTexts('text', $id, [ 'title' => 'O nas', 'slug' => 'o-nas' ], $id_sl);
		$untranslated_id = DB::table('text')->insertGetId([], 'id_text');
		$this->addTexts('text', $untranslated_id, [ 'title' => 'Untranslated' ]);
		$this->rebootApplication();

		$rows = $this->getRows($this->export('text'));
		$this->assertSame([ 'Title (en)', 'Title (sl)', 'Url (en)', 'Url (sl)' ], array_slice($rows[0], 1, 4));
		$this->assertStringEndsWith('(sl)', end($rows[0]));

		$this->assertSame([ $untranslated_id, 'Untranslated', null, null, null, null, null, null ], $rows[1]);
		$this->assertSame([ $id, 'About', 'O nas', 'about', 'o-nas', null ], array_slice($rows[2], 0, 6));
		$this->assertStringContainsString('/en/', $rows[2][6]);
		$this->assertStringEndsWith('/about', $rows[2][6]);
		$this->assertStringContainsString('/sl/', $rows[2][7]);
		$this->assertStringEndsWith('/o-nas', $rows[2][7]);
	}

	public function testLanguagesOfEmptyList()
	{
		$this->requirePackage('news');
		DB::table('language')->insert([ 'locale' => 'sl', 'name' => 'Slovenščina' ]);

		$rows = $this->getRows($this->export('news'));
		$this->assertCount(1, $rows);
		$this->assertSame([ 'Id', 'Title (en)', 'Title (sl)' ], array_slice($rows[0], 0, 3));
	}

	public function testFieldsCanBeChangedInConfig()
	{
		$this->requirePackage('news');
		$id = $this->addNews('Title', [ 'main_image' => 'my photo.jpg' ]);
		$this->addTexts('news', $id, [ 'contents' => "<p>First &amp;\nsecond</p><p>1 &lt; 2<br />end</p>" ]);
		config([ 'neonbug.news.list.export' => [ 'fields' => [
			'title'      => [ 'type' => 'text' ],
			'contents'   => [ 'type' => 'rich_text' ],
			'main_image' => [ 'type' => 'image' ]
		] ] ]);

		$sheet = $this->export('news');
		$url = 'http://localhost/uploads/news/my%20photo.jpg';
		$this->assertSame([ [ 'Title', 'Description', 'Image' ], [ 'Title', "First & second\n1 < 2\nend", $url ] ],
			$this->getRows($sheet));
		$this->assertSame($url, $sheet->getCell('C2')->getHyperlink()->getUrl());
	}

	// Excel can't open files with longer texts, and it counts emoji as two characters
	public function testLongTextsAreCutOff()
	{
		$this->requirePackage('news');
		$id = $this->addNews('Title');
		$this->addTexts('news', $id, [ 'contents' => 'a' . str_repeat('😀', 20000) ]);
		config([ 'neonbug.news.list.export' => [ 'fields' => [ 'contents' => [ 'type' => 'rich_text' ] ] ] ]);

		$this->assertSame('a' . str_repeat('😀', 16383), $this->getRows($this->export('news'))[1][0]);
	}

	public function testCustomFieldTypes()
	{
		$this->requirePackage('news');
		$this->addNews('Title');
		config([ 'neonbug.news.list.fields' => [ 'custom' => [ 'type' => 'export_test::custom' ] ] ]);

		$view_dir = str_replace('\\', '/', storage_path('framework/testing')) . '/views-' . uniqid();
		mkdir($view_dir, 0777, true);
		file_put_contents($view_dir . '/custom.blade.php', '<b>{{ $item->title }}</b>, <i>{{ $route_prefix }}</i>');
		$this->app['view']->addNamespace('export_test', $view_dir);

		try
		{
			$this->assertSame('Title, news', $this->getRows($this->export('news'))[1][0]);
		}
		finally
		{
			(new \Illuminate\Filesystem\Filesystem())->deleteDirectory($view_dir);
		}
	}

	public function testPasswordsAreNeverExported()
	{
		config([ 'neonbug.user.list.export' => [ 'fields' => [
			'username'       => [ 'type' => 'text' ],
			'password'       => [ 'type' => 'text' ],
			'remember_token' => [ 'type' => 'text' ]
		] ] ]);
		$this->assertSame([ [ 'Username' ], [ 'admin' ] ], $this->getRows($this->export('user')));
	}

	public function testOrderIsTheSameAsOnTheList()
	{
		$this->requirePackage('news');
		foreach ([ 'Item 10', 'Čaj', 'item 9', 'Cilj', 'Dan' ] as $title) $this->addNews($title);

		$get_titles = function() { return array_column(array_slice($this->getRows($this->export('news')), 1), 1); };
		$this->assertSame([ 'Dan', 'Cilj', 'item 9', 'Čaj', 'Item 10' ], $get_titles());

		config([ 'neonbug.news.list.default_sort' => [ 'title' => 'asc' ] ]);
		$this->assertSame([ 'Čaj', 'Cilj', 'Dan', 'item 9', 'Item 10' ], $get_titles());
	}

	public function testManualOrder()
	{
		$this->requirePackage('gallery');
		$ids = [];
		foreach ([ 30, 10, 20 ] as $ord)
		{
			$ids[] = DB::table('gallery')->insertGetId([ 'published' => true, 'main_image' => '', 'ord' => $ord ], 'id_gallery');
		}

		$this->assertSame([ $ids[1], $ids[2], $ids[0] ], array_column(array_slice($this->getRows($this->export('gallery')), 1), 0));
	}

	//== helpers ==

	private function requirePhpSpreadsheet()
	{
		if (!class_exists(Spreadsheet::class)) $this->markTestSkipped('PhpSpreadsheet is not installed.');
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

	private function export($package)
	{
		$this->requirePhpSpreadsheet();
		$this->login();
		$response = $this->get('/en/admin/' . $package . '/list?export=xlsx')->assertStatus(200)
			->assertDownload($package . '-' . date('Y-m-d') . '.xlsx');
		$this->assertStringContainsString('private', $response->headers->get('Cache-Control'));

		if ($this->path !== null) unlink($this->path);
		$this->path = $response->baseResponse->getFile()->getPathname();
		return IOFactory::load($this->path)->getActiveSheet();
	}

	private function getRows($sheet)
	{
		return $sheet->toArray(null, false, false);
	}

}
