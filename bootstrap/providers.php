<?php
$cli_args = $_SERVER['argv'] ?? [];
$artisan_command = (($cli_args[0] ?? '') == 'artisan' ? ($cli_args[1] ?? '') : '');

// these commands have to work before translations are in the database
$translation_provider = (in_array($artisan_command, [ 'migrate', 'vendor:publish', 'clear-compiled', 'key:generate', 'package:discover' ]) ?
	Neonbug\Common\Translation\MockTranslationServiceProvider::class :
	Neonbug\Common\Translation\TranslationServiceProvider::class);

return [
	$translation_provider, // replaces Laravel's
	App\Providers\AppServiceProvider::class, // has to be before packages, because it loads languages
	Neonbug\Common\Providers\ServiceProvider::class,
	Neonbug\Translation\Providers\ServiceProvider::class,
	Neonbug\User\Providers\ServiceProvider::class,
	Neonbug\News\Providers\ServiceProvider::class,
	Neonbug\Text\Providers\ServiceProvider::class,
	Neonbug\Gallery\Providers\ServiceProvider::class,
	Neonbug\Menu\Providers\ServiceProvider::class,
	Neonbug\ContactForm\Providers\ServiceProvider::class,
];
