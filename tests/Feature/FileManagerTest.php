<?php namespace Tests\Feature;

use Illuminate\Filesystem\Filesystem;
use Tests\TestCase;

/**
 * File manager opens from the text editor. Successful uploads aren't tested, because PHP only accepts files from real requests.
 */
class FileManagerTest extends TestCase {

	const HEADERS = [ 'X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json' ];

	private $token;

	protected function setUp(): void
	{
		parent::setUp();
		$this->deleteUploads();
	}

	protected function tearDown(): void
	{
		$this->deleteUploads();
		unset($_COOKIE['ckCsrfToken'], $_FILES['upload'], $_FILES['files']);
		parent::tearDown();
	}

	private function deleteUploads()
	{
		(new Filesystem())->cleanDirectory(public_path('uploads'));
	}

	public function testRequiresLogin()
	{
		$this->get('/admin/file-manager/images/api/files', self::HEADERS)->assertStatus(401);
		$this->post('/admin/file-manager/images/api/operations/delete', [ 'path' => 'a.jpg' ], self::HEADERS)->assertStatus(401);
		$this->post('/admin/file-manager/images/upload')->assertRedirectContains('/en/admin/login');

		// login form returns to the same page, including parameters set by the text editor
		$this->get('/admin/file-manager/images/browse?editor=ckeditor&CKEditorFuncNum=1')
			->assertRedirectContains(urlencode('/admin/file-manager/images/browse?CKEditorFuncNum=1&editor=ckeditor'));

		$this->openFileManager();
		$this->api('files')->assertStatus(200);
		$this->get('/en/admin/logout');
		$this->api('files')->assertStatus(401);
	}

	public function testPage()
	{
		$this->login();
		$page = $this->get('/admin/file-manager/images/browse')->assertStatus(200)->getContent();
		preg_match_all('#(?:src|href)="http://localhost/([^"]+)"#', $page, $matches);
		$this->assertCount(2, $matches[1]);
		foreach ($matches[1] as $asset) $this->assertFileExists(public_path($asset));

		$this->get('/admin/file-manager/other/browse')->assertStatus(404);
		$this->api('files', [], 'other')->assertStatus(404);
		$this->api('unknown')->assertStatus(404);
	}

	// images and files are in separate directories
	public function testListsFiles()
	{
		$this->openFileManager();
		$this->addImage('images/holiday/a.jpg');
		$this->addFile('files/b.txt', 'text');

		$this->assertSame([ 'holiday' ], array_column($this->api('files')->json('items'), 'name'));
		$items = $this->api('files', [ 'path' => 'holiday/' ])->json('items');
		$this->assertSame([ 'holiday/a.jpg' ], array_column($items, 'path'));
		$this->assertFileExists(public_path(ltrim($items[0]['thumbnailUrl'], '/')));

		$this->assertSame([ 'b.txt' ], array_column($this->api('files', [], 'files')->json('items'), 'name'));
		$this->assertSame('/uploads/files/', $this->api('config', [], 'files')->json('config.uploadDir'));

		$download = $this->api('files/download', [ 'path' => 'b.txt' ], 'files')->assertStatus(200)->assertDownload('b.txt');
		$this->assertSame('text', $download->streamedContent());

		// other uploads aren't accessible
		$this->addFile('news/c.txt', 'text');
		$this->api('files', [ 'path' => '../news/' ])->assertStatus(403);
		$this->api('files/download', [ 'path' => '../news/c.txt' ])->assertStatus(403);
		$this->apiPost('operations/delete', [ 'path' => '../news/c.txt' ])->assertStatus(403);
		$this->assertFileExists(public_path('uploads/news/c.txt'));
	}

	public function testChangingFilesRequiresCsrfToken()
	{
		$this->openFileManager();
		$this->addImage('images/a.jpg');

		$this->post('/admin/file-manager/images/api/operations/delete', [ 'path' => 'a.jpg' ], self::HEADERS)->assertStatus(403);
		$this->post('/admin/file-manager/images/api/operations/delete', [ 'path' => 'a.jpg' ],
			self::HEADERS + [ 'X-CSRF-Token' => 'invalid' ])->assertStatus(403);
		$this->assertFileExists(public_path('uploads/images/a.jpg'));

		$this->apiPost('operations/delete', [ 'path' => 'a.jpg' ])->assertStatus(200);
		$this->assertFileDoesNotExist(public_path('uploads/images/a.jpg'));
	}

	public function testCopyAndMove()
	{
		$this->openFileManager();
		$this->addFile('files/a.txt', 'original');
		$this->apiPost('folders/create', [ 'path' => '', 'name' => 'folder' ], 'files')->assertStatus(200);

		$this->apiPost('operations/copy', [ 'paths' => [ 'a.txt' ] ], 'files')->assertStatus(200);
		$this->apiPost('operations/paste', [ 'path' => 'folder/' ], 'files')->assertStatus(200);
		$this->assertUploads([ 'a.txt' => 'original', 'folder/a.txt' => 'original' ]);

		// existing files are never replaced
		$this->addFile('files/a.txt', 'changed');
		$this->addFile('files/b.txt', 'other');
		$this->apiPost('operations/paste', [ 'path' => 'folder/' ], 'files')->assertStatus(400);
		$this->apiPost('operations/cut', [ 'paths' => [ 'a.txt' ] ], 'files')->assertStatus(200);
		$this->apiPost('operations/paste', [ 'path' => 'folder/' ], 'files')->assertStatus(400);
		$this->apiPost('operations/rename', [ 'path' => 'a.txt', 'name' => 'b.txt' ], 'files')->assertStatus(400);
		$this->apiPost('operations/duplicate', [ 'path' => 'a.txt', 'name' => 'b.txt' ], 'files')->assertStatus(400);
		$this->assertUploads([ 'a.txt' => 'changed', 'b.txt' => 'other', 'folder/a.txt' => 'original' ]);

		$this->apiPost('operations/rename', [ 'path' => 'b.txt', 'name' => 'c.txt' ], 'files')->assertStatus(200);
		$this->apiPost('operations/cut', [ 'paths' => [ 'c.txt' ] ], 'files')->assertStatus(200);
		$this->apiPost('operations/paste', [ 'path' => 'folder/' ], 'files')->assertStatus(200);
		$this->assertUploads([ 'a.txt' => 'changed', 'folder/a.txt' => 'original', 'folder/c.txt' => 'other' ]);
	}

	public function testScriptsAreRejected()
	{
		$this->openFileManager();
		$this->addFile('files/a.txt', '<?php echo 1;');

		foreach ([ 'x.php', 'x.PHP', 'x.phar', 'x.php.txt', 'x.php83.txt', 'x.php.', 'x.php::$DATA', '.htaccess' ] as $name)
		{
			$this->apiPost('operations/rename',    [ 'path' => 'a.txt', 'name' => $name ], 'files');
			$this->addFile('files/a.txt', '<?php echo 1;');
			$this->apiPost('operations/duplicate', [ 'path' => 'a.txt', 'name' => $name ], 'files');

			$_FILES['files'] = [ 'name' => [ $name ], 'type' => [ 'image/jpeg' ], 'tmp_name' => [ __FILE__ ],
				'error' => [ UPLOAD_ERR_OK ], 'size' => [ 10 ] ];
			$this->assertStringContainsString("Extension '", $this->apiPost('upload', [], 'files')->assertStatus(400)->json('error'), $name);
		}

		foreach (array_keys($this->uploads()) as $name)
		{
			$this->assertDoesNotMatchRegularExpression('/\.(php|phar|htaccess)(\.|$)/i', $name);
		}

		// Apache doesn't run scripts even if they're uploaded some other way
		$this->assertStringContainsString('php_flag engine Off', file_get_contents(public_path('uploads/.htaccess')));
	}

	// upload tab in dialogs of the text editor
	public function testEditorUpload()
	{
		$this->login();
		$url = '/admin/file-manager/images/upload?CKEditorFuncNum=5';
		$_FILES['upload'] = [ 'name' => 'x.php', 'type' => 'image/jpeg', 'tmp_name' => __FILE__, 'error' => UPLOAD_ERR_OK, 'size' => 10 ];

		$response = $this->post($url, [ 'ckCsrfToken' => 'token' ])->assertStatus(200);
		$this->assertStringContainsString('callFunction(5, "", "Upload failed, please try again")', $response->getContent());

		$_COOKIE['ckCsrfToken'] = 'token';
		$response = $this->post($url, [ 'ckCsrfToken' => 'token' ])->assertStatus(200);
		$this->assertStringContainsString('callFunction(5, "", "Extension \'php\' is blacklisted")', $response->getContent());
	}

	//== helpers ==

	private function openFileManager()
	{
		$this->login();
		$this->token = $this->api('session/init')->assertStatus(200)->json('csrfToken');
	}

	private function api($path, $params = [], $type = 'images')
	{
		return $this->get('/admin/file-manager/' . $type . '/api/' . $path . '?' . http_build_query($params), self::HEADERS);
	}

	private function apiPost($path, $data, $type = 'images')
	{
		return $this->post('/admin/file-manager/' . $type . '/api/' . $path, $data, self::HEADERS + [ 'X-CSRF-Token' => $this->token ]);
	}

	private function addFile($path, $contents)
	{
		$path = public_path('uploads/' . $path);
		if (!is_dir(dirname($path))) mkdir(dirname($path), 0777, true);
		file_put_contents($path, $contents);
	}

	private function addImage($path)
	{
		$this->addFile($path, file_get_contents($this->createImage()));
	}

	private function uploads()
	{
		$files = [];
		foreach ((new Filesystem())->allFiles(public_path('uploads/files'), true) as $file)
		{
			$files[str_replace('\\', '/', $file->getRelativePathname())] = $file->getContents();
		}
		ksort($files);
		return $files;
	}

	private function assertUploads(array $expected)
	{
		$this->assertSame($expected, $this->uploads());
	}

}
