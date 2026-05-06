<?php

use Illuminate\Http\Request;

define('LARAVEL_START', microtime(true));

foreach ([
    __DIR__.'/storage/logs',
    __DIR__.'/storage/framework/cache',
    __DIR__.'/storage/framework/views',
    __DIR__.'/storage/framework/sessions',
    __DIR__.'/bootstrap/cache',
] as $directory) {
    if (!is_dir($directory)) {
        @mkdir($directory, 0775, true);
    }
}

if (file_exists($maintenance = __DIR__.'/storage/framework/maintenance.php')) {
    require $maintenance;
}

require __DIR__.'/vendor/autoload.php';

(require_once __DIR__.'/bootstrap/app.php')
    ->handleRequest(Request::capture());