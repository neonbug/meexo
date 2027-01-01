# Upgrading a site from 1.x to 2.x #

Version 2 of the Meexo template and Neonbug packages runs on Laravel 13 and needs PHP 8.3 or newer. Version 1 runs on Laravel 7.

A site is a copy of the template, so you need to make these changes in the site itself. The template's `Upgrade to Laravel ...` commits show each of them, one Laravel version at a time.

**Back up the database and `public/uploads` directory first.**

## 1. composer.json

* Copy `require`, `require-dev` and `autoload` changes from the template's `composer.json`. `fideloper/proxy`, `fruitcake/laravel-cors`, `facade/ignition` and `fzaninotto/faker` are no longer used.

* Set all `neonbug/*` packages to `^2.0`.

## 2. Files to change

The template uses the smaller file layout from Laravel 11, but **sites don't have to**. Packages work with both, so keep the site's files and only make the changes below. If you'd rather move to the new layout, see section 9.

* `app/Http/Kernel.php`:
	* use `\Illuminate\Http\Middleware\HandleCors` instead of `\Fruitcake\Cors\HandleCors`
	* use `PreventRequestsDuringMaintenance` instead of `CheckForMaintenanceMode`, and rename the class in `app/Http/Middleware` as well
	* rename `$routeMiddleware` to `$middlewareAliases`

* `app/Http/Middleware/TrustProxies.php`: extend `Illuminate\Http\Middleware\TrustProxies` instead of `Fideloper\Proxy\TrustProxies`. Keep your `$proxies` and set `$headers` to:

	```
	protected $headers =
		Request::HEADER_X_FORWARDED_FOR |
		Request::HEADER_X_FORWARDED_HOST |
		Request::HEADER_X_FORWARDED_PORT |
		Request::HEADER_X_FORWARDED_PROTO |
		Request::HEADER_X_FORWARDED_AWS_ELB;
	```

* `app/Providers/RouteServiceProvider.php`: call `parent::register()` in `register()`. Without it, all pages return 404.

* `config/app.php`:
	* replace `Neonbug\Common\Mail\MailServiceProvider` with `Illuminate\Mail\MailServiceProvider`
	* replace `Bkwld\Croppa\ServiceProvider` with `Bkwld\Croppa\CroppaServiceProvider`
	* remove `$is_artisan_optimize` and both conditions that use it. Otherwise `php artisan optimize` caches the config without Neonbug packages, which breaks the site. If that happens, delete `config.php` and `routes-v7.php` from `bootstrap/cache`, since artisan might not work either.

* `config/database.php`: rename `schema` to `search_path` in the `pgsql` connection.

* `resources/views/layouts/master.blade.php`: if it loads `vendor/contact_form/assets/js/partial.js`, change it to `vendor/contact_form/js/partial.js`, as in the template. Remove `site::frontend.header.title` from the page title, since that translation doesn't exist.

* `public/check-token.php`: copy it from the template. The old one keeps showing the login dialog in the admin area if `APP_NAME` or `SESSION_COOKIE` is set in `.env`.

* `database/seeds`: rename to `database/seeders` and add `namespace Database\Seeders;` to the classes.

## 3. Images (Croppa)

Croppa now uses filesystem disks instead of directories.

* Add the `uploads` disk from the template to `config/filesystems.php`.

* Copy `config/croppa.php` from the template. If you've changed the old one, move your changes over. `src_dir` and `crops_dir` are now `src_disk` and `crops_disk`, and contain the name of a disk. `jpeg_quality` is now `quality`, and `upscale` is now `upsize`.

Existing images and their crops stay where they are.

## 4. Mail

* The SendGrid mail transport has been removed. Set `MAIL_MAILER` to one of Laravel's mailers, e.g. `smtp`. `MAIL_DRIVER` is not used.

* Laravel now uses Symfony Mailer instead of SwiftMailer, so you need to rewrite any custom mail transports and code that uses `Swift_*` classes.

* `MAIL_ENCRYPTION` is not used anymore. In `config/mail.php`, replace `encryption` with `'scheme' => env('MAIL_SCHEME')`. Leave `MAIL_SCHEME` empty to use TLS from the start on port 465, and STARTTLS on other ports if the server supports it.

* `Mail::failures()` has been removed. Laravel throws an exception if a message can't be sent.

## 5. Google Analytics

The old Google Analytics doesn't work anymore, so the site now uses Google Analytics 4.

* Copy the `analytics` array and its description from the package's `src/config/common.php` to `config/neonbug/common.php`. The description explains where to get the new values.

* In `.env`, replace `GOOGLE_ANALYTICS_ACCOUNT`, `GOOGLE_ANALYTICS_CERTIFICATE_NAME` and `GOOGLE_ANALYTICS_DEFAULT_PROFILE_ID` with `GOOGLE_ANALYTICS_MEASUREMENT_ID`, `GOOGLE_ANALYTICS_PROPERTY_ID` and `GOOGLE_ANALYTICS_KEY_FILE_NAME`. The key is now a JSON file instead of `.p12`.

* In `resources/views/layouts/master.blade.php`, replace the Google Analytics script with the one from the template. It doesn't save any cookies.

* In `composer.json`, `google/apiclient` has been replaced with `google/auth`. If your own code uses `Google_*` classes, keep `google/apiclient`.

## 6. App packages

* In repositories created by `make:meexo-package`, remove default values from the constructor. Laravel would otherwise pass `null` instead of the dependencies:

	```
	public function __construct(Language $language, ResourceRepository $resource_repository)
	```

* Create an empty `resources/admin_views` directory (with a `.gitkeep` file) in packages that don't have one. Otherwise `php artisan view:cache` fails.

* If you extend classes from Neonbug packages or Croppa, check that your methods still match. `url` and `url_resize` in `CroppaHelpers` now have a `string` return type.

* Cached items now have a separate key for each language. Before, all languages in production showed the one that was opened first. If a package's `Controller` caches items, add `use Neonbug\Common\Helpers\ItemCache;` and change the keys:

	```
	Cache::rememberForever(ItemCache::itemsKey(static::PACKAGE_NAME), $get_items)
	Cache::rememberForever(ItemCache::itemKey(static::PACKAGE_NAME, $id), $get_item)
	```

	If an admin controller clears these keys by itself, use `ItemCache::forgetItems($package_name)` and `ItemCache::forgetItem($package_name, $id)`.

* Image and file fields only accept file types listed in `config/neonbug/file_manager.php`. Image fields and galleries don't accept SVG by default. To allow other types in an image or file field, add e.g. `'allowed_extensions' => [ 'jpg', 'png', 'svg' ]` to it in the package's config, both under `add` and `edit`. Files that are already uploaded aren't affected.

* Users don't have public pages (`/en/user`) anymore. If the site uses `Neonbug\User\Controllers\Controller`, routes like `user::index` or `user::item`, or public views from the User package, move them to your own package. Otherwise you can delete `resources/views/vendor/user`.

* For everything else, see Laravel's upgrade guides for versions 8 to 13.

## 7. Admin lists

Admin lists can now be filtered, sorted and split into pages. Existing packages work without changes, but note that:

* Lists show the newest items (by ID) first, 25 per page. Before, they were in the order returned by `getForAdminList()`. You can change this for each package in its config:

	```
	'list' => [
		'page_size'    => 50,
		'default_sort' => [ 'title' => 'asc' ], // false keeps the order from getForAdminList()
		'fields'       => [ ... ]
	]
	```

* To set a fixed width of a column, add `column_width` (in pixels, including padding) to its field in the config, e.g. `'ord' => [ 'type' => 'text', 'column_width' => 120 ]`. Without it, the width depends on the contents. In galleries, the order column has it by default, but if the site has its own `config/neonbug/gallery.php`, you have to add it there.

* Lists with manual order (e.g. galleries) show all items in their saved order. Items can only be dragged while the list isn't sorted, filtered or split into pages.

* On sites with several languages, the `content-link` field type shows a link for each language. Languages in which the item doesn't have a slug are greyed out.

* Custom field types still work, but they're slower than built-in ones, because a view is rendered for each item. The same goes for built-in field types that you've changed in `resources/views/vendor/common_admin/list_fields`. Their scripts have to handle rows being redrawn: use delegated events, or listen to `list:draw` on `.items-table`.

* If the site has its own `resources/views/vendor/common_admin/list.blade.php`, it keeps the old list. Delete that file to get the new one.

## 8. Finish

Issue these commands in your terminal:

```
composer update
php artisan vendor:publish --tag=public --force
php artisan vendor:publish --tag=migrations
php artisan migrate
php artisan cache:clear
php artisan view:clear
```

`vendor:publish` replaces package scripts and styles in `public/vendor`. If you've changed any of them there, move your changes over afterwards.

KCFinder has been replaced by a new file manager, which only works for users who are logged in to the admin area. **Delete KCFinder from the site**, because `vendor:publish` doesn't. The version in old sites lets anyone upload and delete files:

```
rm -r public/vendor/common/admin_assets/js/ckeditor/plugins/kcfinder
```

The new file manager uses the same `public/uploads/images` and `public/uploads/files` directories, so existing files and links keep working. Thumbnails are now in `public/uploads/file_manager_thumbs`, so you can delete `public/uploads/.thumbs`.

If you've changed KCFinder's settings, set them again in `config/neonbug/file_manager.php`. You get this file by running `php artisan vendor:publish --provider="Neonbug\Common\Providers\ServiceProvider"`. Only file types listed there can be uploaded.

If your own scripts open KCFinder, change their URLs to `/admin/file-manager/images/browse?editor=ckeditor` and `/admin/file-manager/files/browse?editor=ckeditor`. For uploads from dialogs, use `/admin/file-manager/images/upload` and `/admin/file-manager/files/upload`.

If the site runs on nginx, also see section `6.1. Disable scripts in uploads directory` in the template's `INSTALL.md`.

Clearing the cache is important, since it contains items saved by the old version.

Sites made with version 1 started with username `admin` and password `admin`. If the password is still the same, change it.

Then check that you can log in, edit and save an item, see images on the site and send a contact form.

## 9. New file layout (optional)

Do this only after the site already works on version 2.

* Copy `artisan`, `public/index.php`, `bootstrap/app.php`, `bootstrap/providers.php` and `app/Providers/AppServiceProvider.php` from the template.

* Move your changes from the old files:

	| From | To |
	|---|---|
	| `$package_providers` and `providers` in `config/app.php` | `bootstrap/providers.php` |
	| `app/Http/Kernel.php` and `app/Http/Middleware` | `withMiddleware()` in `bootstrap/app.php` |
	| `$proxies` in `TrustProxies.php` | `$middleware->trustProxies(at: ...)` in `bootstrap/app.php` |
	| `app/Exceptions/Handler.php` | `withExceptions()` in `bootstrap/app.php` |
	| scheduled commands in `app/Console/Kernel.php` | `routes/console.php`, with `Schedule::command(...)` |
	| other providers in `app/Providers` | `AppServiceProvider` |
	| `routes/api.php` and `routes/channels.php` | `api:` and `channels:` in `withRouting()` in `bootstrap/app.php` |

* In `config/app.php`, remove everything before `return [`, remove `providers` and copy `aliases` from the template. Keep your own aliases.

* In `routes/web.php`, change `[ 'as' => 'home', 'uses' => 'HomeController@index' ]` to `[ HomeController::class, 'index' ]` and add `->name('home')` after `Route::get(...)`, as in the template.

* Keep `routes/web.php` in `AppServiceProvider`. If you move it to `withRouting()`, packages don't get the current language and the site stops working.

* Keep `app/Http/Controllers/Controller.php` as it is. Packages use it, and Laravel's new version is missing methods that they need.

* Delete the files that you've moved, and `config/compile.php`. Then run `composer dump-autoload` and `php artisan optimize:clear`.

## 10. Year and month in URLs of news (optional)

URLs of news can contain year and month from `published_from_date`, e.g. `/en/news/2027/1/my-title` instead of `/en/news/my-title`. To turn this on, add `'slug_year_month' => true` to `config/neonbug/news.php`. Before you do:

* In the site's views, replace `route('news::slug::' . $item->slug)` with `route('news::slug::item-' . $item->id_news)`. Several items can now have the same slug, so the old names cause an error. The new ones work with the option on or off. Start with `resources/views/vendor/news/index.blade.php`.

* Old URLs aren't redirected, so they return 404. The same happens if you later change the year or month of an item.

* Slugs only have to be unique within a month. If you turn the option off later, make them unique first. Otherwise only one of the items with the same slug is accessible.

## 11. Versions of content

News, Text and Contact form packages can keep all versions of each item. Editors can then save drafts, open old versions and choose which version is live.

**Tables of these packages get new columns even if you don't turn versions on**, so run the commands from section 8 on every site. Until you do, pages with news, texts and contact forms don't work.

### Changes in tables

Each version is a row in item's table (`news`, `text` or `contact_form`), and its texts are in `resource` under ID of that row. `resource` itself hasn't changed. New columns are:

| Column | Meaning |
|---|---|
| `version` | number of the version, starting with 1 for each item |
| `is_live` | whether visitors see this version; only one row of each item can have it set |
| `is_draft` | whether this version was saved as a draft and hasn't been live since |
| `id_item` | ID of the item that an old version or a draft belongs to; empty for the main row |
| `version_id_user` | who saved this version; empty for items saved before versions were turned on |

The main row keeps item's ID and always contains the live version. If an item hasn't been live yet, its main row contains the newest draft and `is_live` is false.

### Changing site's queries

Without these changes, visitors could see drafts and old versions.

* **Queries with models don't have to be changed.** `News`, `Text` and `ContactForm` only return live versions, e.g. `News::find($id)` or `News::where('published', true)->get()`. To get other rows as well, use:

	```
	News::mainRows()->get();     // one row for each item, including those that haven't been live yet
	News::withVersions()->get(); // all versions of all items
	```

* **Queries without models need a condition:**

	```
	DB::table('news')->where('is_live', true)->get();
	```

* **Queries that read `resource` for a whole table need a join**, since it also contains texts of old versions and drafts:

	```
	DB::table('resource')
		->join('news', 'news.id_news', '=', 'resource.id_row')
		->where('resource.table_name', 'news')
		->where('news.is_live', true)
		->where('resource.column_name', 'title')
		->get();
	```

	Queries for one item (`->where('id_row', $item->id_news)`) and methods of `ResourceRepository` work without changes.

* If the site has its own model that doesn't extend the one from the package, add `VersionTrait` to it, as described below for app packages.

* If the site has its own repository for one of these packages, use `mainRows()` in `getForAdminList()`, e.g. `News::mainRows()->get()` instead of `News::all()`. Otherwise drafts of new items aren't on the admin list.

* If the site has its own controller with a `preview` method, replace `$model::findOrFail($id_item)` in it with `App::make('\Neonbug\Common\Repositories\VersionRepository')->findForPreview($model, $id_item)`.

### Turning versions on

Add `'versioning' => true` to the package's config, e.g. `config/neonbug/news.php`. Existing content becomes version 1. If the site has its own `resources/views/vendor/common_admin/add.blade.php`, copy the parts with `$versions` and `$supports_versions` from the package.

* An item can't go live if another live item already uses its URL. In that case, it's saved as a draft. Drafts and old versions don't take up URLs.

* If you turn versions off later, saving overwrites the live version again. Old versions stay in the database.

* All versions are kept until the item is deleted.

### App packages

To support versions in an app package, e.g. one with `team` table and `Team` model:

* Add columns in a new migration:

	```
	public function up()
	{
		App::make('\Neonbug\Common\Helpers\MigrationHelper')->addVersionColumns('team');
	}

	public function down()
	{
		App::make('\Neonbug\Common\Helpers\MigrationHelper')->removeVersionColumns('team', 'id_team');
	}
	```

* Change the model:

	```
	class Team extends \Neonbug\Common\Models\BaseModel implements \Neonbug\Common\Traits\VersionTraitInterface {

		use \Neonbug\Common\Traits\VersionTrait;

	}
	```

* In the service provider, call `$this->registerVersions(config('neonbug.team.model'));` in `register()`, and `$this->setVersionRoutes($router);` in the admin group that contains `check-slug`.

* Change queries, repository and `preview` method as described above, and add `'versioning' => true` to the package's config.

Packages with gallery images can't have versions yet, because removed images are deleted from disk. The same goes for packages that save data to other tables, since only item's row and its texts are kept for each version.
