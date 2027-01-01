<?php namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Neonbug\News\Models\News;
use Tests\TestCase;

/**
 * Versions of items (versioning in package's config)
 */
class VersionTest extends TestCase {

	protected function setUp(): void
	{
		parent::setUp();
		$this->requirePackage('news');
		$this->turnOn();
		$this->login();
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

	public function testSave()
	{
		$id = $this->add('First');
		$this->assertRows([ [ $id, 1, true, null, 'First' ] ]);

		$this->edit($id, 'Second', [ 'published_from_date' => '2020-02-02' ]);
		$this->edit($id, 'Third');
		$rows = $this->assertRows([ [ $id, 3, true, null, 'Third' ], [ null, 2, false, $id, 'Second' ], [ null, 1, false, $id, 'First' ] ]);
		$this->assertStringStartsWith('2020-02-02', $rows[1]->published_from_date);
		$this->assertStringStartsWith('2020-01-01', $rows[2]->published_from_date);
		$this->assertEquals([ 1, 1, 1 ], array_column($rows, 'version_id_user'));

		$this->assertPublic($id, 'Third', [ 'First', 'Second' ]);
	}

	public function testUnchangedItemDoesntGetNewVersion()
	{
		$id = $this->add('First');
		$this->edit($id, 'First')->assertSessionHas('messages');
		$this->edit($id, 'First', [], [ 'draft' => '1' ]);
		$this->assertRows([ [ $id, 1, true, null, 'First' ] ]);

		$this->edit($id, 'First', [ 'published' => '0' ]);
		$this->assertRows([ [ $id, 2, true, null, 'First' ], [ null, 1, false, $id, 'First' ] ]);
	}

	public function testDraft()
	{
		$id = $this->add('First');
		$this->edit($id, 'Draft', [ 'published_from_date' => '2020-02-02' ], [ 'draft' => '1' ]);
		$rows = $this->assertRows([ [ null, 2, false, $id, 'Draft' ], [ $id, 1, true, null, 'First' ] ]);
		$this->assertStringStartsWith('2020-01-01', $rows[1]->published_from_date);
		$this->assertPublic($id, 'First', [ 'Draft' ]);
		$this->get('/en/news/item/' . $rows[0]->id_news)->assertStatus(404);

		// the newest version is opened by default
		$this->login();
		$this->get('/en/admin/news/edit/' . $id)->assertStatus(200)
			->assertSee('value="Draft"', false)->assertSee('version 2, which isn', false)->assertSee('id_item: ' . $id . ',', false);
		$this->get('/en/admin/news/edit/' . $id . '?version=1')->assertStatus(200)
			->assertSee('value="First"', false)->assertDontSee('which isn', false);
		$this->get('/en/admin/news/edit/' . $id . '?version=3')->assertStatus(404);
		$this->get('/en/admin/news/edit/' . $rows[0]->id_news)->assertStatus(404);

		// saving a draft without changes makes it live
		$this->edit($id, 'Draft', [ 'published_from_date' => '2020-02-02' ]);
		$this->assertRows([ [ $id, 2, true, null, 'Draft' ], [ null, 1, false, $id, 'First' ] ]);
		$this->assertPublic($id, 'Draft', [ 'First' ]);
	}

	public function testSavedVersionIsBasedOnTheEditedOne()
	{
		$id = $this->add('First');
		DB::table('news')->where('id_news', $id)->update([ 'main_image' => 'first.jpg' ]); // isn't sent unless it's changed
		$this->edit($id, 'Second', [ 'main_image' => 'second.jpg' ]);

		$this->edit($id, 'Third', [], [ 'version' => '1' ]);
		$rows = $this->assertRows([ [ $id, 3, true, null, 'Third' ], [ null, 2, false, $id, 'Second' ], [ null, 1, false, $id, 'First' ] ]);
		$this->assertSame([ 'first.jpg', 'second.jpg', 'first.jpg' ], array_column($rows, 'main_image'));

		$this->edit($id, 'Draft', [], [ 'version' => '2', 'draft' => '1' ]);
		$this->assertSame('second.jpg', $this->rows()[0]->main_image);
	}

	public function testNewItemSavedAsDraft()
	{
		$id = $this->add('First', [ 'draft' => '1' ]);
		$this->edit($id, 'Second', [], [ 'draft' => '1' ]);
		$this->assertRows([ [ $id, 2, false, null, 'Second' ], [ null, 1, false, $id, 'First' ] ]);

		$this->turnOn();
		$this->get('/en/news')->assertStatus(200)->assertDontSee('First')->assertDontSee('Second');
		$this->get('/en/news/item/' . $id)->assertStatus(404);
		$this->assertFalse(Route::has('news::slug::item-' . $id));

		$this->login();
		$this->get('/en/admin/news/list')->assertStatus(200)->assertSee('Second')->assertDontSee('First')
			->assertSee('"version_states":{"' . $id . '":"draft"}', false);
		$this->get('/en/admin/news/edit/' . $id)->assertStatus(200)->assertSee('editing a draft');

		$this->makeLive($id, 1)->assertSessionHas('messages');
		$this->assertRows([ [ null, 2, false, $id, 'Second' ], [ $id, 1, true, null, 'First' ] ]);
		$this->assertPublic($id, 'First', [ 'Second' ]);
	}

	public function testMakeLive()
	{
		$id = $this->add('First');
		$this->edit($id, 'Second', [ 'published_from_date' => '2020-02-02' ]);
		$this->edit($id, 'Third');

		$this->makeLive($id, 1)->assertRedirect(route('news::admin::edit', [ $id, 'version' => 1 ]))->assertSessionHas('messages');
		$rows = $this->assertRows([ [ null, 3, false, $id, 'Third' ], [ null, 2, false, $id, 'Second' ], [ $id, 1, true, null, 'First' ] ]);
		$this->assertStringStartsWith('2020-02-02', $rows[1]->published_from_date);
		$this->assertPublic($id, 'First', [ 'Second', 'Third' ]);

		$this->login();
		$this->get('/en/admin/news/list')->assertSee('"version_states":[]', false); // version 3 isn't a draft
		$this->makeLive($id, 4)->assertStatus(404);
		$this->makeLive($id, 3);
		$this->assertRows([ [ $id, 3, true, null, 'Third' ], [ null, 2, false, $id, 'Second' ], [ null, 1, false, $id, 'First' ] ]);
		$this->get('/en/admin/news/list')->assertSee('"version_states":[]', false);
	}

	public function testOpenedVersion()
	{
		$url = '/en/admin/news/edit/';
		$id  = $this->add('First');
		$this->edit($id, 'Second');
		$this->makeLive($id, 1);

		// version 2 used to be live, so it's only opened on request
		$this->get($url . $id)->assertStatus(200)->assertSee('value="First"', false)->assertDontSee('which isn', false);
		$this->get($url . $id . '?version=2')->assertSee('value="Second"', false)->assertSee('version 2, which isn', false)
			->assertSeeInOrder([ 'versions-panel', '<strong>2<', 'ui blue label', 'Opened', '<strong>1<', 'ui green label' ], false);

		$this->edit($id, 'Draft', [], [ 'draft' => '1' ]);
		$this->get($url . $id)->assertSee('value="Draft"', false)->assertSee('version 3, which isn', false);
		$this->get('/en/admin/news/list')->assertSee('"version_states":{"' . $id . '":"newer"}', false);

		// it isn't a draft anymore once it has been live
		$this->makeLive($id, 3);
		$this->makeLive($id, 1);
		$this->get($url . $id)->assertSee('value="First"', false);
		$this->get('/en/admin/news/list')->assertSee('"version_states":[]', false);
		$this->assertSame(0, DB::table('news')->where('is_draft', true)->count());
	}

	public function testAllLanguages()
	{
		$id_sl = DB::table('language')->insertGetId([ 'locale' => 'sl', 'name' => 'Slovenščina' ], 'id_language');
		$this->turnOn();
		$this->login();
		$sl = function($title) use ($id_sl) { return [ 'field' => [ $id_sl => [ 'title' => $title, 'slug' => strtolower($title) ] ] ]; };
		$id = $this->add('First', $sl('Prva'));
		$this->edit($id, 'First', [], $sl('Druga') + [ 'draft' => '1' ]);

		$texts = function() use ($id, $id_sl) {
			return DB::table('resource')->where('id_row', $id)->where('column_name', 'title')->orderBy('id_language')->pluck('value')->all();
		};
		$this->assertSame([ 'First', 'Prva' ], $texts());
		$this->makeLive($id, 2);
		$this->assertSame([ 'First', 'Druga' ], $texts());
		$this->turnOn();
		$this->get('/sl/news/druga')->assertStatus(200);
		$this->get('/sl/news/prva')->assertStatus(404);
	}

	public function testSlugs()
	{
		$id       = $this->add('First', [], 'taken');
		$other_id = $this->add('Other', [], 'other');

		// drafts don't block slugs of other items
		$this->edit($other_id, 'Other', [], [ 'draft' => '1' ], 'draft-slug');
		$this->assertTrue($this->isSlugValid('draft-slug', $id));
		$this->assertFalse($this->isSlugValid('taken', $other_id));
		$this->assertTrue($this->isSlugValid('taken', $id));

		// version that can't go live is kept as a draft
		$this->edit($other_id, 'Changed', [], [], 'taken')->assertSessionHasErrors('general');
		$this->assertSame('Other', $this->title($other_id));
		$this->makeLive($other_id, 3)->assertSessionHasErrors('general');
		$this->assertSame('Other', $this->title($other_id));
		$this->add('New', [], 'taken', false)->assertSessionHasErrors('general');
		$this->assertFalse((bool)DB::table('news')->orderByDesc('id_news')->value('is_live'));

		// slugs of old versions aren't used either
		$this->edit($id, 'First', [], [], 'free');
		$this->assertTrue($this->isSlugValid('taken', $other_id));
		$this->makeLive($other_id, 3)->assertSessionHas('messages');
		$this->assertSame('Changed', $this->title($other_id));
	}

	public function testSlugsWithYearAndMonth()
	{
		$this->turnOn([ 'slug_year_month' => true ]);
		$this->login();
		$this->add('January', [], 'newsletter');
		$id = $this->add('February', [ 'field' => [ -1 => [ 'published_from_date' => '2020-02-01' ] ] ], 'newsletter');
		$this->assertTrue((bool)DB::table('news')->where('id_news', $id)->value('is_live'));

		$this->edit($id, 'February', [ 'published_from_date' => '2020-01-20' ], [], 'newsletter')->assertSessionHasErrors('general');
		$this->assertStringStartsWith('2020-02-01', DB::table('news')->where('id_news', $id)->value('published_from_date'));

		$this->turnOn([ 'slug_year_month' => true ]);
		$this->get('/en/news/2020/1/newsletter')->assertStatus(200)->assertSee('January');
		$this->get('/en/news/2020/2/newsletter')->assertStatus(200)->assertSee('February');
	}

	public function testContentLinkOfDraftDoesntLeadToAnotherItem()
	{
		$this->add('Live', [], 'same');
		$id = $this->add('Draft', [ 'draft' => '1' ], 'same');
		$this->turnOn();
		config([ 'neonbug.news.list.fields.link' => [ 'type' => 'content-link' ] ]);

		$this->login();
		$html = $this->get('/en/admin/news/list')->assertStatus(200)->getContent();
		preg_match('/^\s*table: (\{"columns".+\})\s*$/m', $html, $matches);
		$rows = array_column(json_decode($matches[1], true)['rows'], null, 0);
		$this->assertSame([ 'en' => '' ], end($rows[$id]));
	}

	public function testPreview()
	{
		$id = $this->add('First');
		$this->edit($id, 'Second', [ 'published_from_date' => '2020-02-02' ]);
		$this->edit($id, 'Draft', [], [ 'draft' => '1' ]);

		foreach ([ 1 => [ 'First', '01.01.2020' ], 2 => [ 'Second', '02.02.2020' ], 3 => [ 'Draft', '01.01.2020' ] ] as $version=>$texts)
		{
			$url = $this->get('/en/admin/news/preview-version/' . $id . '/' . $version)->assertStatus(302)->headers->get('Location');
			$this->get($url)->assertStatus(200)->assertSee($texts);
		}
		$this->get('/en/admin/news/preview-version/' . $id . '/4')->assertStatus(404);

		// unsaved changes of an item that isn't live
		$id = $this->add('New', [ 'draft' => '1' ]);
		$url = $this->edit($id, 'Unsaved', [], [ 'preview' => '1' ])->headers->get('Location');
		$this->get($url)->assertStatus(200)->assertSee('Unsaved');
	}

	public function testDelete()
	{
		$other_id = $this->add('Other');
		$id       = $this->add('First');
		$this->edit($id, 'Second');
		$this->edit($id, 'Draft', [], [ 'draft' => '1' ]);
		$draft_id = $this->add('New', [ 'draft' => '1' ]);

		foreach ([ $id, $draft_id ] as $deleted_id)
		{
			$this->post('/en/admin/news/delete', [ '_token' => $this->app['session']->token(), 'id' => $deleted_id ])->assertStatus(200);
		}
		$this->assertSame([ $other_id ], DB::table('news')->pluck('id_news')->all());
		$this->assertSame([ $other_id ], DB::table('resource')->distinct()->pluck('id_row')->all());
	}

	public function testModelOnlyReturnsLiveVersions()
	{
		$id = $this->add('First');
		$this->edit($id, 'Second');
		$this->edit($id, 'Draft', [], [ 'draft' => '1' ]);
		$draft_id = $this->add('New', [ 'draft' => '1' ]);

		$this->assertSame([ $id ], News::all()->modelKeys());
		$this->assertNull(News::find($draft_id));
		$this->assertEqualsCanonicalizing([ $id, $draft_id ], News::mainRows()->get()->modelKeys());
		$this->assertSame(4, News::withVersions()->count());
	}

	public function testExportOnlyContainsMainRows()
	{
		if (!class_exists('PhpOffice\PhpSpreadsheet\Spreadsheet')) $this->markTestSkipped('PhpSpreadsheet is not installed.');
		$id = $this->add('First');
		$this->edit($id, 'Second');
		$this->add('New', [ 'draft' => '1' ]);

		$response = $this->get('/en/admin/news/list?export=xlsx')->assertStatus(200);
		$path = $response->baseResponse->getFile()->getPathname();
		$rows = \PhpOffice\PhpSpreadsheet\IOFactory::load($path)->getActiveSheet()->toArray(null, false, false);
		unlink($path);
		$this->assertSame([ 'New', 'Second' ], array_column(array_slice($rows, 1), 1));
	}

	public function testTurnedOff()
	{
		$id = $this->add('First');
		$this->edit($id, 'Second');
		$this->edit($id, 'Newer', [], [ 'draft' => '1' ]);
		$draft_id = $this->add('New', [ 'draft' => '1' ]);

		$this->turnOn([ 'versioning' => false ]);
		$this->login();
		$this->get('/en/admin/news/edit/' . $id)->assertStatus(200)->assertDontSee('draft-button')->assertDontSee('name="version"', false);
		$this->edit($id, 'Third');
		$this->assertRows([ [ null, 3, false, $id, 'Newer' ], [ $id, 2, true, null, 'Third' ], [ null, 1, false, $id, 'First' ] ], $id);
		$this->makeLive($id, 1)->assertStatus(404);
		$this->get('/en/admin/news/list')->assertSee('"version_states":{"' . $draft_id . '":"draft"}', false);

		$this->edit($draft_id, 'New');
		$this->assertTrue((bool)DB::table('news')->where('id_news', $draft_id)->value('is_live'));
		$this->assertFalse((bool)DB::table('news')->where('id_news', $draft_id)->value('is_draft'));
	}

	public function testText()
	{
		$this->checkPackage('text', [], '/en/text/');
	}

	public function testContactForm()
	{
		$this->checkPackage('contact_form', [ 'recepients' => 'a@example.com', 'config' => 'default' ], null);
	}

	public function testAddingMissingColumns()
	{
		Schema::table('news', function($table) { $table->dropColumn('is_draft'); });
		$helper = $this->app->make('\Neonbug\Common\Helpers\MigrationHelper');
		$helper->addVersionColumns('news');
		$helper->addVersionColumns('news');
		$this->assertTrue(Schema::hasColumn('news', 'is_draft'));
	}

	public function testRemovingColumns()
	{
		$id = $this->add('First');
		$this->edit($id, 'Second');
		$this->add('New', [ 'draft' => '1' ]);

		$helper = $this->app->make('\Neonbug\Common\Helpers\MigrationHelper');
		$helper->removeVersionColumns('news', 'id_news');
		try
		{
			$this->assertFalse(Schema::hasColumn('news', 'is_live'));
			$this->assertSame([ $id ], DB::table('news')->pluck('id_news')->all());
			$this->assertSame([ $id ], DB::table('resource')->distinct()->pluck('id_row')->all());
		}
		finally
		{
			$helper->addVersionColumns('news');
		}
		$this->assertRows([ [ $id, 1, true, null, 'Second' ] ]);
	}

	//== helpers ==

	private function checkPackage($package, array $fields, $url)
	{
		$this->requirePackage($package);
		self::$package_config = [ $package => [ 'versioning' => true ] ];
		$this->rebootApplication();
		$this->login();

		$save = function($action, $title, array $data = []) use ($package, $fields) {
			return $this->post('/en/admin/' . $package . '/' . $action, $data + [
				'_token' => $this->app['session']->token(),
				'field'  => [ -1 => $fields, 1 => [ 'title' => $title, 'slug' => strtolower($title), 'contents' => $title ] ]
			])->assertStatus(302)->assertSessionHas('messages');
		};
		$save('add', 'First');
		$id = DB::table($package)->value('id_' . $package);
		$save('edit/' . $id, 'Second');
		$save('edit/' . $id, 'Draft', [ 'draft' => '1' ]);
		$this->assertSame([ 1, 2, 3 ], DB::table($package)->orderBy('version')->pluck('version')->all());
		$this->assertSame([ $id ], DB::table($package)->where('is_live', true)->pluck('id_' . $package)->all());
		$this->get('/en/admin/' . $package . '/edit/' . $id)->assertStatus(200)->assertSee('value="Draft"', false);

		if ($url === null) return;
		$this->rebootApplication();
		$this->get($url . 'second')->assertStatus(200);
		foreach ([ 'first', 'draft' ] as $slug) $this->get($url . $slug)->assertStatus(404);
	}

	private function turnOn(array $config = [])
	{
		self::$package_config = [ 'news' => $config + [ 'versioning' => true ] ];
		$this->rebootApplication();
	}

	private function add($title, array $data = [], $slug = null, $return_id = true)
	{
		$response = $this->save('add', $title, [], $data, $slug);
		return ($return_id ? DB::table('news')->max('id_news') : $response);
	}

	private function edit($id, $title, array $fields = [], array $data = [], $slug = null)
	{
		return $this->save('edit/' . $id, $title, $fields, $data, $slug);
	}

	private function save($action, $title, array $fields, array $data, $slug)
	{
		return $this->post('/en/admin/news/' . $action, array_replace_recursive([
			'_token' => $this->app['session']->token(),
			'field'  => [
				-1 => $fields + [ 'published_from_date' => '2020-01-01', 'published' => '1' ],
				1  => [ 'title' => $title, 'slug' => $slug ?? strtolower($title), 'contents' => $title ]
			]
		], $data))->assertStatus(302);
	}

	private function makeLive($id, $version)
	{
		return $this->post('/en/admin/news/make-live', [ '_token' => $this->app['session']->token(), 'id' => $id, 'version' => $version ]);
	}

	private function isSlugValid($slug, $id_item)
	{
		return $this->post('/en/admin/news/check-slug', [ '_token' => $this->app['session']->token(), 'id_language' => 1,
			'name' => 'slug', 'value' => $slug, 'id_item' => $id_item ])->assertStatus(200)->json('valid');
	}

	private function title($id)
	{
		return DB::table('resource')->where('table_name', 'news')->where('id_row', $id)->where('id_language', 1)
			->where('column_name', 'title')->value('value');
	}

	private function rows($id = null)
	{
		return DB::table('news')->when($id !== null, function($query) use ($id) {
			$query->where('id_news', $id)->orWhere('id_item', $id);
		})->orderByDesc('version')->get()->all();
	}

	// each row is [ id (null if it doesn't matter), version, is_live, id_item, title ]
	private function assertRows(array $expected, $id = null)
	{
		$rows = $this->rows($id);
		$this->assertSame($expected, array_map(function($row, $i) use ($expected) {
			return [ ($expected[$i][0] ?? null) === null ? null : $row->id_news, $row->version, (bool)$row->is_live, $row->id_item,
				$this->title($row->id_news) ];
		}, $rows, array_keys($rows)));
		return $rows;
	}

	private function assertPublic($id, $title, array $hidden)
	{
		$this->turnOn();
		$this->get('/en/news/' . strtolower($title))->assertStatus(200)->assertSee($title);
		$this->get('/en/news/item/' . $id)->assertStatus(200)->assertSee($title);
		$index = $this->get('/en/news')->assertStatus(200)->assertSee($title);
		foreach ($hidden as $hidden_title)
		{
			$index->assertDontSee($hidden_title);
			$this->get('/en/news/' . strtolower($hidden_title))->assertStatus(404);
		}
		$this->login();
	}

}
