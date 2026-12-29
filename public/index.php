<?php

use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

// maintenance mode (php artisan down)
if (file_exists($maintenance = __DIR__ . '/../storage/framework/maintenance.php'))
{
	require $maintenance;
}

require __DIR__ . '/../vendor/autoload.php';

$app = require_once __DIR__ . '/../bootstrap/app.php';

$app->handleRequest(Request::capture());
