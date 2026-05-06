<?php

namespace Tests;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Application;

trait CreatesApplication
{
  public function createApplication(): Application
  {
    foreach (
      [
        __DIR__ . '/../bootstrap/cache/config.php',
        __DIR__ . '/../bootstrap/cache/packages.php',
        __DIR__ . '/../bootstrap/cache/services.php',
        __DIR__ . '/../bootstrap/cache/routes-v7.php',
        __DIR__ . '/../bootstrap/cache/events.php',
      ] as $cacheFile
    ) {
      if (is_file($cacheFile)) {
        @unlink($cacheFile);
      }
    }

    foreach (
      [
        __DIR__ . '/../storage/logs',
        __DIR__ . '/../storage/framework/cache',
        __DIR__ . '/../storage/framework/sessions',
        __DIR__ . '/../storage/framework/views',
        __DIR__ . '/../bootstrap/cache',
      ] as $directory
    ) {
      if (!is_dir($directory)) {
        @mkdir($directory, 0777, true);
      }

      @chmod($directory, 0777);
    }

    $app = require __DIR__ . '/../bootstrap/app.php';

    $app->make(Kernel::class)->bootstrap();

    return $app;
  }
}
