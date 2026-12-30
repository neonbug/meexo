<?php namespace Tests\Feature;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Neonbug\Common\Models\Language;
use Tests\TestCase;

class ItemCacheTest extends TestCase {

	private $id_language;

	protected function setUp(): void
	{
		parent::setUp();
		$this->requirePackage('news');

		$this->id_language = DB::table('language')->insertGetId([ 'name' => 'Second', 'locale' => 'xx' ], 'id_language');
		$this->app->detectEnvironment(function() { return 'production'; }); // items are only cached in production
	}

	protected function tearDown(): void
	{
		if ($this->app && $this->id_language)
		{
			DB::table('resource')->where('id_language', $this->id_language)->delete();
			DB::table('language')->where('id_language', $this->id_language)->delete();
		}
		parent::tearDown();
	}

	public function testLanguagesAreCachedSeparately()
	{
		$this->login();
		$this->save('add', 'First', 'Second');
		$id = DB::table('news')->value('id_news');
		$this->rebootInProduction(); // registers routes with slugs

		$this->assertTitles($id, 'First', 'Second');

		// items are really cached
		DB::table('resource')->where('table_name', 'news')->where('column_name', 'title')->update([ 'value' => 'Uncached' ]);
		$this->assertTitles($id, 'First', 'Second');

		// saving clears all languages, and keys without a language
		Cache::forever('news::items', 'old');
		Cache::forever('news::item::' . $id, 'old');
		$this->login();
		$this->save('edit/' . $id, 'Changed one', 'Changed two');
		$this->assertNull(Cache::get('news::items'));
		$this->assertNull(Cache::get('news::item::' . $id));
		$this->assertTitles($id, 'Changed one', 'Changed two');

		$this->post('/en/admin/news/delete', [ '_token' => $this->app['session']->token(), 'id' => $id ])
			->assertStatus(200);
		foreach ([ 1, $this->id_language ] as $id_language)
		{
			$this->setLanguage($id_language);
			$this->get('/en/news/item/' . $id)->assertStatus(404);
		}
	}

	private function rebootInProduction()
	{
		$this->rebootApplication();
		$this->app->detectEnvironment(function() { return 'production'; });
	}

	private function save($action, $title, $second_title)
	{
		$this->post('/en/admin/news/' . $action, [
			'_token' => $this->app['session']->token(),
			'field'  => [
				-1 => [ 'published' => '1', 'published_from_date' => '2020-01-01' ],
				1 => [ 'title' => $title, 'slug' => 'same-slug' ],
				$this->id_language => [ 'title' => $second_title, 'slug' => 'same-slug' ]
			]
		])->assertStatus(302)->assertSessionHas('messages');
	}

	// language is normally chosen while booting, but that would also empty the cache used in tests
	private function setLanguage($id_language)
	{
		$this->app->instance('Language', Language::find($id_language));
	}

	private function assertTitles($id, $title, $second_title)
	{
		foreach ([ 1 => $title, $this->id_language => $second_title ] as $id_language=>$expected)
		{
			$this->setLanguage($id_language);
			foreach ([ '/en/news/item/' . $id, '/en/news' ] as $url)
			{
				$this->get($url)->assertStatus(200)->assertSee($expected)
					->assertDontSee($expected == $title ? $second_title : $title);
			}
		}
		$this->setLanguage(1);
	}

}
