<?php namespace App\Providers;

use App\Http\RouteCollection;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider {

	/**
	 * Register any application services.
	 *
	 * @return void
	 */
	public function register()
	{
		// replace route collection, to prevent Laravel removing duplicate routes (albeit with different names)
		Route::setRoutes(new RouteCollection());
	}

	/**
	 * Bootstrap any application services.
	 *
	 * @return void
	 */
	public function boot()
	{
		$this->loadTranslationsFrom('/', 'site'); //enables site translations, such as site::frontend.main.title

		// loaded here instead of in bootstrap/app.php, because packages need the current language when they boot
		Route::middleware('web')->group(base_path('routes/web.php'));

		// packages can change the language while booting
		$this->app->booted(function() {
			try
			{
				View::share('language', $this->app->make('Language'));
			}
			catch (\Exception $ex)
			{
			}
		});
	}

}
