<?php namespace Tests\Feature;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AdminContentTest extends TestCase {

	public function testNews()
	{
		$this->requirePackage('news');

		$id = $this->addEditItem('news',
			[ 'published_from_date' => '2020-01-01', 'published' => '1' ],
			[ 'title' => 'First title', 'slug' => 'first-title', 'excerpt' => 'Excerpt', 'contents' => 'Contents' ]);

		$this->rebootApplication();
		$this->get('/en/news')->assertStatus(200)->assertSee('Changed title');
		$this->get('/en/news/first-title')->assertStatus(200)->assertSee('Changed title');

		$this->login();
		$this->deleteItem('news', $id);
	}

	public function testCheckSlug()
	{
		$this->requirePackage('news');

		$this->login();
		$this->post('/en/admin/news/add', [
			'_token' => $this->app['session']->token(),
			'field' => [ 
				-1 => [ 'published_from_date' => '2020-01-01', 'published' => '1' ], 
				1 => [ 'title' => 'Title', 'slug' => 'taken' ] 
			]
		]);
		$id = DB::table('news')->value('id_news');

		$this->assertFalse($this->isSlugValid('taken', -1));
		$this->assertFalse($this->isSlugValid('taken', null));
		$this->assertTrue($this->isSlugValid('taken', $id));
		$this->assertTrue($this->isSlugValid('free', -1));
	}

	private function isSlugValid($slug, $id_item)
	{
		return $this->post('/en/admin/news/check-slug', [
			'_token' => $this->app['session']->token(),
			'id_language' => 1, 'name' => 'slug', 'value' => $slug, 'id_item' => $id_item
		])->assertStatus(200)->json('valid');
	}

	public function testNewsPreview()
	{
		$this->requirePackage('news');

		$this->login();
		$response = $this->post('/en/admin/news/add', [
			'_token' => $this->app['session']->token(),
			'preview' => '1',
			'field' => [ -1 => [ 'published_from_date' => '2020-01-01' ], 1 => [ 'title' => 'Previewed title' ] ]
		]);
		$this->assertStringContainsString('/en/news/preview/', $response->headers->get('Location'));
		$this->get($response->headers->get('Location'))->assertStatus(200)->assertSee('Previewed title');
		$this->assertSame(0, DB::table('news')->count());
	}

	public function testText()
	{
		$this->requirePackage('text');

		$id = $this->addEditItem('text', [],
			[ 'title' => 'First title', 'slug' => 'first-title', 'contents' => 'Contents' ]);

		$this->rebootApplication();
		$this->get('/en/text/first-title')->assertStatus(200)->assertSee('Contents');

		$this->login();
		$this->deleteItem('text', $id);
	}

	public function testMenu()
	{
		$this->requirePackage('menu');

		$id = $this->addEditItem('menu', [ 'visible' => '1', 'ord' => '10' ], [ 'title' => 'First title' ],
			[ 'menu_link' => [ 1 => [ 'link' => [ 'internal' => '', 'external' => 'https://example.com' ] ] ] ]);
		$this->assertSame('https://example.com', $this->resourceValue('menu', $id, 'link'));

		$this->deleteItem('menu', $id);
	}

	public function testContactForm()
	{
		$this->requirePackage('contact_form');

		$id = $this->addEditItem('contact_form', [ 'recepients' => 'a@example.com', 'config' => 'default' ],
			[ 'title' => 'First title', 'slug' => 'first-title' ]);
		$this->deleteItem('contact_form', $id);
	}

	public function testGallery()
	{
		$this->requirePackage('gallery');

		// images are uploaded separately, before the form is submitted
		mkdir('uploads/gallery/temp/123', 0777, true);
		copy($this->createImage(), 'uploads/gallery/temp/123/inside.jpg');

		$id = $this->addEditItem('gallery',
			[ 'published' => '1', 'ord' => '10',
				'main_image' => new UploadedFile($this->createImage('main.jpg'), 'main.jpg', 'image/jpeg', null, true) ],
			[ 'title' => 'First title', 'slug' => 'first-title', 'contents' => 'Contents' ],
			[ 'gallery_image' => [ -1 => [ 'images' => [ 'images' => [ '123/inside.jpg' ] ] ] ] ],
			[ 'gallery_image' => [ -1 => [ 'images' => [ 'images' => [ 'inside.jpg' ] ] ] ] ]);

		$image = 'uploads/gallery/' . $id . '/0/images/inside.jpg';
		$this->assertFileExists('uploads/gallery/main.jpg');
		$this->assertFileExists($image);
		$this->assertSame(1, DB::table('gallery_image')->where('id_row', $id)->count());
		$this->get('/en/admin/gallery/list-api')->assertStatus(200)->assertJsonFragment([ 'title' => 'Changed title' ]);

		$this->rebootApplication();
		$this->get('/en/gallery/first-title')->assertStatus(200)->assertSee('inside-180x120.jpg');

		$this->login();
		$this->deleteItem('gallery', $id);
		clearstatcache();
		$this->assertFalse(file_exists($image));
		$this->assertSame(0, DB::table('gallery_image')->count());
	}

	public function testItemOrder()
	{
		$this->requirePackage('gallery');

		$ids = [];
		foreach ([ 'a', 'b' ] as $title)
		{
			$ids[] = $this->addEditItem('gallery', [ 'published' => '1', 'ord' => '10', 'main_image' => 'a.jpg' ],
				[ 'title' => $title, 'slug' => $title ]);
		}
		$this->post('/en/admin/gallery/save-item-order',
			[ '_token' => $this->app['session']->token(), 'ids' => $ids[1] . ',' . $ids[0] ])
			->assertStatus(200)->assertJson([ 'success' => true ]);
		$this->assertEquals([ $ids[1], $ids[0] ], DB::table('gallery')->orderBy('ord')->pluck('id_gallery')->all());
	}

	public function testUser()
	{
		$admin_role = [ 'admin_role' => [ -1 => [ 'role' => 'true' ] ] ];

		$this->login();
		$this->get('/en/admin/user/add')->assertStatus(200);
		$this->submit('user', 'add',
			[ 'username' => 'editor', 'password' => 'secret', 'name' => 'Editor' ], [], $admin_role);
		$id = DB::table('user')->where('username', 'editor')->value('id_user');
		$this->assertSame('admin', DB::table('user_role')->where('id_user', $id)->value('id_role'));

		// empty password keeps the old one
		$this->get('/en/admin/user/edit/' . $id)->assertStatus(200)->assertSee('editor');
		$this->submit('user', 'edit/' . $id,
			[ 'username' => 'editor', 'password' => '', 'name' => 'Changed' ], [], $admin_role);
		$this->get('/en/admin/user/list')->assertStatus(200)->assertSee('Changed');

		// duplicate username is reported, not thrown
		$this->submit('user', 'add', [ 'username' => 'editor', 'password' => 'secret', 'name' => 'Editor' ])
			->assertSessionHasErrors('general');

		$this->get('/en/admin/logout');
		$this->login('editor', 'secret')->assertRedirect(route('admin-home'));
		$this->get('/en/admin/logout');

		$this->login();
		$this->deleteItem('user', $id);
	}

	public function testUserRolesAreEnforced()
	{
		$this->requirePackage('news');

		$this->login();
		$this->submit('user', 'add', [ 'username' => 'editor', 'password' => 'secret', 'name' => 'Editor' ], [],
			[ 'role' => [ -1 => [ 'role' => [ 'news' ] ] ] ]);
		$this->get('/en/admin/logout');

		$this->login('editor', 'secret');
		$this->get('/en/admin/news/list')->assertStatus(200);
		$this->get('/en/admin/user/list')->assertStatus(302);
	}

	public function testTranslation()
	{
		$key = 'common::admin.main.messages.saved';
		$original = trans($key);
		$this->assertNotSame($key, $original);

		$this->login();
		$this->get('/en/admin/translation/list')->assertStatus(200)->assertSee('main.messages.saved');
		$this->get('/en/admin/translation/edit/' . $key)->assertStatus(200);

		$this->submit('translation', 'edit/' . $key, [], [ 'translation' => 'Changed translation' ]);
		$this->rebootApplication();
		$changed = trans($key);
		DB::table('translation')->where('id_translation_source', $key)->where('id_language', 1)
			->update([ 'value' => $original ]);
		$this->assertSame('Changed translation', $changed);
	}

	//== helpers ==

	private function addEditItem($package, array $fields, array $lang_fields, array $add_data = [], $edit_data = null)
	{
		$this->login();
		$this->get('/en/admin/' . $package . '/add')->assertStatus(200);
		$this->submit($package, 'add', $fields, $lang_fields, $add_data)
			->assertRedirect(route($package . '::admin::add'))->assertSessionHas('messages');

		$id = DB::table($package)->max('id_' . $package);
		$this->assertNotNull($id);
		$this->assertSame($lang_fields['title'], $this->resourceValue($package, $id, 'title'));
		
		$this->rebootApplication();
		$this->login();

		$this->get('/en/admin/' . $package . '/list')->assertStatus(200)->assertSee($lang_fields['title']);
		$this->get('/en/admin/' . $package . '/edit/' . $id)->assertStatus(200)->assertSee($lang_fields['title']);

		$lang_fields['title'] = 'Changed title';
		$fields = array_filter($fields, 'is_string'); // files are only uploaded once
		$this->submit($package, 'edit/' . $id, $fields, $lang_fields, $edit_data === null ? $add_data : $edit_data)
			->assertRedirect(route($package . '::admin::edit', [ $id ]));
		$this->assertSame('Changed title', $this->resourceValue($package, $id, 'title'));

		return $id;
	}

	private function submit($package, $action, array $fields, array $lang_fields = [], array $data = [])
	{
		return $this->post('/en/admin/' . $package . '/' . $action, $data + [
			'_token' => $this->app['session']->token(),
			'field'  => [ -1 => $fields, 1 => $lang_fields ]
		])->assertStatus(302);
	}

	private function deleteItem($package, $id)
	{
		$this->post('/en/admin/' . $package . '/delete', [ '_token' => $this->app['session']->token(), 'id' => $id ])
			->assertStatus(200)->assertJson([ 'success' => true ]);
		$this->assertSame(0, DB::table($package)->where('id_' . $package, $id)->count());
		$this->assertSame(0, DB::table('resource')->where('table_name', $package)->where('id_row', $id)->count());
	}

	private function resourceValue($package, $id, $column)
	{
		return DB::table('resource')->where('table_name', $package)->where('id_row', $id)
			->where('id_language', 1)->where('column_name', $column)->value('value');
	}

}
