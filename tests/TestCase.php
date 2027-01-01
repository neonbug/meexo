<?php namespace Tests;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Bootstrap\RegisterProviders;
use Illuminate\Support\Facades\DB;

/**
 * Smoke tests for the Meexo template and whichever Neonbug packages are installed.
 *
 * WARNING: the database named by DB_DATABASE (meexo_test by default, see phpunit.xml)
 * is WIPED on every run.
 */
abstract class TestCase extends \Illuminate\Foundation\Testing\TestCase {

	protected $baseUrl = 'http://localhost';

	// package name => provider namespace
	const PACKAGES = [
		'common'       => 'Common',
		'translation'  => 'Translation',
		'user'         => 'User',
		'news'         => 'News',
		'text'         => 'Text',
		'gallery'      => 'Gallery',
		'menu'         => 'Menu',
		'contact_form' => 'ContactForm',
	];

	private static $migrated = false;
	protected static $default_password_hash = null;
	private static $public_dir = null;
	protected static $package_config = []; // [ 'news' => [ 'option' => value ] ], used on next reboot

	public function createApplication()
	{
		self::preparePublicDir();
		chdir(self::$public_dir); // PHPUnit restores the current directory after each test
		if (!self::$migrated)
		{
			self::migrate();
			self::$migrated = true;
		}

		return self::bootApplication(true);
	}

	protected function setUp(): void
	{
		parent::setUp();
		$this->deleteContent();
	}

	protected function tearDown(): void
	{
		if ($this->app) $this->deleteContent();
		self::$package_config = [];
		parent::tearDown();
	}

	protected static function packageDir($package)
	{
		return __DIR__ . '/../vendor/neonbug/meexo-' . str_replace('_', '-', $package) . '/src';
	}

	protected static function installedPackages()
	{
		return array_filter(array_keys(self::PACKAGES), function($package) {
			return is_dir(self::packageDir($package));
		});
	}

	protected function requirePackage($package)
	{
		if (!in_array($package, self::installedPackages()))
		{
			$this->markTestSkipped('Package ' . $package . ' is not installed.');
		}
	}

	/**
	 * Slug routes are registered while booting, so content saved by a test is only
	 * reachable by its slug after a reboot.
	 */
	protected function rebootApplication()
	{
		$this->refreshApplication();
	}

	private static function bootApplication($with_packages)
	{
		// gallery upload routes are registered only once per process, unless this flag is reset
		$gallery_provider = '\Neonbug\Gallery\Providers\ServiceProvider';
		if (class_exists($gallery_provider))
		{
			\Closure::bind(function() { static::$booted_gallery_images_trait = false; }, null, $gallery_provider)();
		}

		$app = require __DIR__ . '/../bootstrap/app.php';
		$app->usePublicPath(self::$public_dir);

		$app->beforeBootstrapping(RegisterProviders::class, function($app) use ($with_packages) {
			$config = $app['config'];
			$providers = array_merge($config->get('app.providers'), require $app->getBootstrapProvidersPath());

			foreach (self::installedPackages() as $package)
			{
				// use default package configs, because they're only published in actual sites
				$config->set('neonbug.' . $package, (self::$package_config[$package] ?? []) +
					require self::packageDir($package) . '/config/' . $package . '.php');
				$providers[] = 'Neonbug\\' . self::PACKAGES[$package] . '\Providers\ServiceProvider';
			}

			// test database only has English, but sites can use other languages
			foreach ([ '', 'admin_' ] as $prefix)
			{
				$config->set('app.' . $prefix . 'available_locales', [ 'en' ]);
				$config->set('app.' . $prefix . 'default_locale', 'en');
			}

			if ($with_packages) $config->set('app.providers', array_values(array_unique($providers)));

			$config->set('filesystems.disks.uploads.root', self::$public_dir . '/uploads');
		});

		$app->make(Kernel::class)->bootstrap();

		return $app;
	}

	/**
	 * Migrates the same way as "php artisan migrate" does, i.e. with package providers disabled (see config/app.php).
	 */
	private static function migrate()
	{
		$argv = $_SERVER['argv'];
		$_SERVER['argv'] = [ 'artisan', 'migrate' ];
		self::setRunningInConsole('true');

		try
		{
			$app = self::bootApplication(false);
			$paths = [ __DIR__ . '/../database/migrations' ];
			foreach (self::installedPackages() as $package)
			{
				$paths[] = self::packageDir($package) . '/database/migrations';
			}
			$app->make(Kernel::class)->call('migrate:fresh', [ '--path' => $paths, '--realpath' => true, '--force' => true ]);

			// migration creates a random password
			$admin = DB::table('user')->where('username', 'admin');
			self::$default_password_hash = $admin->value('password');
			$admin->update([ 'password' => bcrypt('admin') ]);

			$app->flush();
		}
		finally
		{
			$_SERVER['argv'] = $argv;
			self::setRunningInConsole('false');
		}
	}

	// Language is only resolved for web requests, so tests must not look like they're run from a console
	private static function setRunningInConsole($value)
	{
		$_SERVER['APP_RUNNING_IN_CONSOLE'] = $_ENV['APP_RUNNING_IN_CONSOLE'] = $value;
		putenv('APP_RUNNING_IN_CONSOLE=' . $value);
	}

	/**
	 * Packages read and write files relative to the current directory (e.g. uploads/news),
	 * so give them a disposable public directory.
	 */
	private static function preparePublicDir()
	{
		if (self::$public_dir !== null) return;

		$files = new Filesystem();
		$dir = str_replace('\\', '/', realpath(__DIR__ . '/../storage/framework')) . '/testing/public';
		$files->deleteDirectory($dir);
		$files->makeDirectory($dir . '/uploads', 0777, true);

		// cached_asset needs assets to exist
		$view_dirs = [ __DIR__ . '/../resources/views' ];
		foreach (self::installedPackages() as $package) $view_dirs[] = self::packageDir($package) . '/resources';
		foreach (array_filter($view_dirs, 'is_dir') as $view_dir)
		{
			foreach ($files->allFiles($view_dir) as $file)
			{
				preg_match_all('/cached_asset\(\'([^\']+)\'\)/', $file->getContents(), $matches);
				foreach ($matches[1] as $asset)
				{
					if (!is_dir(dirname($dir . '/' . $asset))) mkdir(dirname($dir . '/' . $asset), 0777, true);
					touch($dir . '/' . $asset);
				}
			}
		}

		// login page reads descriptions of its background images
		$files->copyDirectory(self::packageDir('common') . '/assets/admin_assets/images/login', 
			$dir . '/vendor/common/admin_assets/images/login');

		$files->copyDirectory(self::packageDir('common') . '/assets/admin_assets/js/fileimagemanager', 
			$dir . '/vendor/common/admin_assets/js/fileimagemanager');

		self::$public_dir = $dir;
	}

	private function deleteContent()
	{
		foreach ([ 'gallery_image', 'gallery', 'news', 'text', 'menu', 'contact_form', 'resource' ] as $table)
		{
			if (DB::getSchemaBuilder()->hasTable($table)) DB::table($table)->delete();
		}
		DB::table('user_role')->where('id_user', '!=', 1)->delete();
		DB::table('user')->where('id_user', '!=', 1)->delete();
	}

	//== helpers ==

	protected function login($username = 'admin', $password = 'admin')
	{
		return $this->post('/en/admin/login', [
			'username' => $username, 'password' => $password, '_token' => $this->csrfToken()
		]);
	}

	protected function csrfToken()
	{
		$this->get('/en/admin/login')->assertStatus(200);
		return $this->app['session']->token();
	}

	protected function createImage($name = 'photo.jpg', $width = 600, $height = 400)
	{
		$path = self::$public_dir . '/' . $name;
		$image = imagecreatetruecolor($width, $height);
		imagefilledrectangle($image, 0, 0, $width, $height, imagecolorallocate($image, 200, 30, 30));
		imagejpeg($image, $path);

		return $path;
	}

}
