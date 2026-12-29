<?php namespace Tests\Feature;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class UploadTest extends TestCase {

	public static function forbiddenFiles()
	{
		return array_map(function($name) { return [ $name ]; }, [ 'script.php', 'script.PHP', 'script.php83', 'script.phtml',
			'photo.php.jpg', 'page.html', 'image.svg', '.htaccess', '.jpg', 'noextension', 'script.php.' ]);
	}

	#[DataProvider('forbiddenFiles')]
	public function testForbiddenFilesAreRejected($name)
	{
		$this->requirePackage('news');
		$this->login();

		$this->saveNews('add', $name)->assertRedirect(route('news::admin::add'))->assertSessionHasErrors();
		$this->assertSame(0, DB::table('news')->count());
		$this->assertFileDoesNotExist('uploads/news/' . $name);
	}

	public function testRejectedFileDoesNotChangeItem()
	{
		$this->requirePackage('news');
		$this->login();

		$this->saveNews('add', 'My photo.JPG', 'Original')->assertSessionHasNoErrors();
		$news = DB::table('news')->first();
		$this->assertStringEndsWith('My photo.JPG', $news->main_image);
		$this->assertFileExists('uploads/news/' . $news->main_image);

		$this->saveNews('edit/' . $news->id_news, 'script.php', 'Changed')
			->assertRedirect(route('news::admin::edit', [ $news->id_news ]))->assertSessionHasErrors();
		$this->assertSame($news->main_image, DB::table('news')->value('main_image'));
		$this->assertSame('Original', DB::table('resource')->where('table_name', 'news')
			->where('column_name', 'title')->value('value'));
	}

	public function testFieldCanAllowOtherTypes()
	{
		$this->requirePackage('news');
		$key = 'neonbug.news.add.language_independent_fields';
		$key .= '.' . array_search('main_image', array_column(config($key), 'name'));
		$this->login();

		config([ $key . '.type' => 'file' ]);
		$this->saveNews('add', 'document.pdf')->assertSessionHasNoErrors();
		$this->saveNews('add', 'script.php')->assertSessionHasErrors();

		// scripts are never allowed
		config([ $key . '.allowed_extensions' => [ 'svg', 'php' ] ]);
		$this->get('/en/admin/news/add')->assertStatus(200)->assertSee('accept=".svg,.php"', false);
		$this->saveNews('add', 'image.svg')->assertSessionHasNoErrors();
		$this->saveNews('add', 'document.pdf')->assertSessionHasErrors();
		$this->saveNews('add', 'script.php')->assertSessionHasErrors();
	}

	public function testGalleryRejectsForbiddenFiles()
	{
		$this->requirePackage('gallery');
		$this->login();

		$old_request = $_REQUEST;
		$_REQUEST = [ 'flowFilename' => 'script.php' ]; // read directly by the upload library
		try
		{
			$this->post('/en/admin/gallery/upload-gallery-file/456', [ '_token' => $this->app['session']->token() ])
				->assertStatus(415);
		}
		finally
		{
			$_REQUEST = $old_request;
		}

		// files that were already in the temporary directory
		mkdir('uploads/gallery/temp/456', 0777, true);
		touch('uploads/gallery/temp/456/script.php');
		copy($this->createImage(), 'uploads/gallery/temp/456/photo.jpg');
		$this->post('/en/admin/gallery/add', [
			'_token' => $this->app['session']->token(),
			'field'  => [
				-1 => [ 'published' => '1', 'ord' => '10', 'main_image' => 'a.jpg' ],
				1 => [ 'title' => 'a', 'slug' => 'a' ]
			],
			'gallery_image' => [ -1 => [ 'images' => [ 'images' => [ '456/script.php', '456/photo.jpg' ] ] ] ]
		])->assertStatus(302);
		$this->assertSame([ 'photo.jpg' ], DB::table('gallery_image')->pluck('image')->all());
	}

	private function saveNews($action, $filename, $title = 'Title')
	{
		$this->app['session']->forget('errors');
		return $this->post('/en/admin/news/' . $action, [
			'_token' => $this->app['session']->token(),
			'field'  => [
				-1 => [
					'published' => '1', 'published_from_date' => '2020-01-01',
					'main_image' => new UploadedFile($this->createImage('source.jpg'), $filename, 'image/jpeg', null, true)
				],
				1 => [ 'title' => $title, 'slug' => 'a' ]
			]
		])->assertStatus(302);
	}

}
