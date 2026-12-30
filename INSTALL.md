# Installation #

## 1. Requirements ##

* PHP >= 8.3
* OpenSSL PHP Extension
* Mbstring PHP Extension
* Tokenizer PHP Extension
* Intl PHP extension
* GD PHP extension

## 2. Download ##

### 2.1. Install using composer

* Issue this command in your terminal:
	
	To install the latest stable version, issue this:
		
		composer create-project neonbug/meexo {directory}

	To install the latest dev version, issue this:
		
		composer create-project -s dev neonbug/meexo {directory}
		# answer Yes when asked "Do you want to remove the existing VCS (.git, .svn..) history?"

### 2.2. Manual install

* Download the files from `https://github.com/neonbug/meexo` into a directory. 

* Copy `.env.example` file and name it `.env`.

* Issue `composer update` command in your terminal.
 
## 3. Configure

### 3.1. .env file

* Change `APP_URL` to match your environment.

* Change `APP_KEY` constant to a random value of 32 characters (only necessary when manually installing).

* Change `DB_*` constants.

* To use Google Analytics 4, set `GOOGLE_ANALYTICS_MEASUREMENT_ID` (counts visits). To also show visits on the dashboard, set `GOOGLE_ANALYTICS_PROPERTY_ID` and `GOOGLE_ANALYTICS_KEY_FILE_NAME`. See `config/neonbug/common.php` for where to get them. The file is created in step 5.

### 3.2. config/app.php file

* Add available languages to `available_locales` and `admin_available_locales` arrays and change the default languages by changing `default_locale` and `admin_default_locale` values.

## 4. Add packages

* Open `bootstrap/providers.php` file and add packages to `$package_providers` array. E.g. for News package add `Neonbug\News\Providers\ServiceProvider::class`.

* Add packages to `composer.json` file (e.g. for News package add `"neonbug/meexo-news": "^2.0"` to `require`). See `https://packagist.org/packages/neonbug/` for a list of all Neonbug packages. 

* **Issue `composer update` command in your terminal to install newly added packages.**

### 4.1. Export to Excel (optional)

To show an "Export to Excel" button on admin lists, install PhpSpreadsheet:

```
composer require phpoffice/phpspreadsheet
```

It needs the zip and XML PHP extensions. Without it, the button isn't shown.

The file contains all items, regardless of filters. It has the same columns as the list, and a separate column for each language of the site. To change that for a package, edit its config:

```
'list' => [
	'fields' => [ ... ],

	// other columns, in the same format as in list; their titles are taken from the list or from the add form
	'export' => [ 'fields' => [
		'title'    => [ 'type' => 'text' ],
		'contents' => [ 'type' => 'rich_text' ] // removes HTML
	] ]

	// or hide the button
	'export' => false
]
```

* Custom field types are exported as text from their views, only in the list's language.

* Passwords are never exported.

* Packages that don't use the common list, i.e. Menu and Translation, don't have the button.

* If the site has its own `resources/views/vendor/common_admin/list.blade.php`, add the button to it:

	```
	@if (($export_url ?? null) !== null)
		<a href="{{ $export_url }}" class="ui large label grey">{{ trans('common::admin.list.export-action') }}</a>
	@endif
	```

## 5. Copy package files to proper locations and initialize database

Issue these commands in your terminal:
```
composer dump-autoload
php artisan vendor:publish --all
```

### 5.1. Add languages

Open `config/neonbug/common.php` file and add any languages to the `languages` array.

E.g. if you add Slovenščina, the file will look like this:

```
<?php

return [
	
	'languages' => [
		'en' => 'English', 
		'sl' => 'Slovenščina'
	]
	
];
```

**Make sure the database you set in `.env` file exists**, then issue this command in your terminal:

```
php artisan migrate
```

**Save the password that is shown at the end.** It belongs to the default user `admin`, it's different for each site and won't be shown again.

## 6. Writable directories

//TODO: write this section

### 6.1. Disable scripts in uploads directory

The server must never run scripts from `public/uploads`. On Apache, the file manager takes care of this by creating a `.htaccess` file there. **Nginx ignores that file**, so add this to the site's `server` block, above the location that runs PHP:

```
location ~* ^/uploads/.*\.(php[0-9]*|phps|pht|phtml?|phar)(\.|/|$) {
	deny all;
}
```

## 7. Test

Migration created a default user, named Administrator. You can use it to log into the admin area.

Visit `http://yoursite/admin`, enter `admin` as username and the password that `php artisan migrate` showed in step 5.1. Click Login.

If you don't have the password anymore, set a new one:

```
php artisan tinker --execute="DB::table('user')->where('username', 'admin')->update(['password' => bcrypt('your-new-password')]);"
```

After five failed logins, you have to wait for up to a minute before trying again.

## 8. Start coding

You can start by customizing the News package views. Since you can not modify any files in `vendor/neonbug` directory, `migrate` command copies those files into your app.

E.g. you can find News views in `resources/views/vendor/news/` directory.

### 8.1. Running tests

The template comes with smoke tests for the site and installed Neonbug packages. They need a separate database, since **they delete everything in it on each run**. By default it's a PostgreSQL database named `meexo_test`. Host, port, username and password are read from the `.env` file.

To run the tests, issue this command in your terminal:

```
vendor/bin/phpunit
```

To use another database, change `DB_DATABASE` in `phpunit.xml` file. **Never set it to a database you want to keep.**

## 9. Extending Meexo packages

//TODO: extend this section

### 9.1. Customizing package admin views

To modify a package's admin views, you need to publish them first (i.e. copy them to appropriate folder).

To make it easier, you can use `vendor:publish-admin` artisan command. Views are copied to `/resources/views/vendor/packagename` folder.

Example:

Running `php artisan vendor:publish-admin --provider="Neonbug\Gallery\Providers\ServiceProvider"` copies Gallery views to folder `/resources/views/vendor/gallery_admin`.

## 10. Writing your own Meexo packages

There are two types of packages: Neonbug packages and App packages.

Neonbug packages are meant to be used on multiple sites, they reside in separate Git repositories, they are published to Packagist and installed using Composer, which installs them under `vendor/` folder.

On the other hand, App packages are meant for one specific site and they reside in `app/Packages/` folder. They are also meant to be commited to site's repository.

Both types of packages can be created using `make:meexo-package` command and the only difference (besides the above ones) is the namespace: Neonbug packages are created in `\Neonbug\` namespace, while App packages are created in `\App\Packages\` namespace. 

### 10.1. Creating your own package

To create your own package, issue this command in your terminal:

```
php artisan make:meexo-package PackageName
```

Now simply follow the instructions.

### 10.2. Creating your own add/edit field type
  
To create your own field type, copy an existing field view from `/vendor/neonbug/meexo-common/resources/admin_views/add_fields/` to your package's views directory, e.g. `/app/Packages/YourPackageName/resources/admin_views/add_fields/`.

To use it, edit the appropriate config file. Instead of using a common field type (e.g. `single_line_text`) in field's `type` property, enter the full path to your field view, e.g. `your_package_name_admin::add_fields.custom_field_type`.

## 11. FAQ

### 11.1. What happens if I already migrated everything and want to add another language?

As stated in sections `3.2. config/app.php file` and `5.1. Add languages` you need to add the new language to `config/app.php` and `config/neonbug/common.php` files.

Afterwards, you will need to rerun the migrations. But since those migrations have already been ran, you first need to remove them manually from the DB (there will be an artisan command for this in the future).

To remove existing migrations from DB, execute this query: `DELETE FROM migrations WHERE migration LIKE '%_insert_%_translations'`.

When done, you can now rerun the migrations by issuing `php artisan migrate` in your terminal.
