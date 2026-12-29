<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: $_ENV['APP_BASE_PATH'] ?? dirname(__DIR__))
	->withRouting(
		// routes/web.php is loaded in AppServiceProvider, because packages need it before they boot
		commands: __DIR__ . '/../routes/console.php',
	)
	->withMiddleware(function(Middleware $middleware) {
		// package routes aren't in the "web" group, so all requests need a session
		$middleware->insertBefore(\Illuminate\Http\Middleware\ValidatePostSize::class, [
			\Illuminate\Cookie\Middleware\EncryptCookies::class,
			\Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse::class,
			\Illuminate\Session\Middleware\StartSession::class,
			\Illuminate\View\Middleware\ShareErrorsFromSession::class,
			\Neonbug\Common\Http\Middleware\VerifyCsrfToken::class,
		]);
		$middleware->group('web', [
			\Illuminate\Routing\Middleware\SubstituteBindings::class,
		]);

		// packages save empty strings
		$middleware->remove(\Illuminate\Foundation\Http\Middleware\ConvertEmptyStringsToNull::class);

		$middleware->redirectGuestsTo(fn() => route('admin-login'));

		// if the site is behind a proxy or Cloudflare, list its addresses here
		//$middleware->trustProxies(at: [ '192.168.1.1' ]);
	})
	->withExceptions(function(Exceptions $exceptions) {
		//
	})
	->create();
