<?php

use App\Http\Controllers\Admin\AdminPanelController;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

$serveStaticFile = function (string $directory, string $file) {
    $file = ltrim($file, '/');
    $path = base_path($directory . '/' . $file);

    abort_unless(is_file($path), 404);

    $contentType = match (pathinfo($path, PATHINFO_EXTENSION)) {
        'css' => 'text/css; charset=UTF-8',
        'js' => 'application/javascript; charset=UTF-8',
        'json' => 'application/json; charset=UTF-8',
        'png' => 'image/png',
        'jpg', 'jpeg' => 'image/jpeg',
        'gif' => 'image/gif',
        'svg' => 'image/svg+xml',
        default => 'application/octet-stream',
    };

    return response()->file($path, [
        'Content-Type' => $contentType,
        'Cache-Control' => 'public, max-age=3600',
    ]);
};

$serveStorageUploadFile = function (string $file) use ($serveStaticFile) {
    $file = ltrim($file, '/');
    $candidates = [
        storage_path('uploads/' . $file),
        storage_path('app/public/uploads/' . $file),
    ];

    $path = null;
    foreach ($candidates as $candidate) {
        if (is_file($candidate)) {
            $path = $candidate;
            break;
        }
    }

    abort_unless($path && is_file($path), 404);

    $contentType = match (pathinfo($path, PATHINFO_EXTENSION)) {
        'css' => 'text/css; charset=UTF-8',
        'js' => 'application/javascript; charset=UTF-8',
        'json' => 'application/json; charset=UTF-8',
        'png' => 'image/png',
        'jpg', 'jpeg' => 'image/jpeg',
        'gif' => 'image/gif',
        'svg' => 'image/svg+xml',
        'ico' => 'image/x-icon',
        default => 'application/octet-stream',
    };

    return response()->file($path, [
        'Content-Type' => $contentType,
        'Cache-Control' => 'public, max-age=3600',
    ]);
};

Route::get('/css/{file}', fn(string $file) => $serveStaticFile('css', $file))
    ->where('file', '.+');

Route::get('/js/{file}', fn(string $file) => $serveStaticFile('js', $file))
    ->where('file', '.+');

Route::get('/build/{file}', fn(string $file) => $serveStaticFile('build', $file))
    ->where('file', '.+');

Route::get('/uploads/{file}', fn(string $file) => $serveStaticFile('uploads', $file))
    ->where('file', '.+');

Route::get('/storage/uploads/{file}', fn(string $file) => $serveStorageUploadFile($file))
    ->where('file', '.+');

Route::get('/products', [App\Http\Controllers\Api\ProductsController::class, 'index']);
Route::get('/products/{id}', [App\Http\Controllers\Api\ProductsController::class, 'show']);
Route::get('/categories', [App\Http\Controllers\Api\CategoriesController::class, 'index']);
Route::get('/orders', [App\Http\Controllers\Api\OrdersController::class, 'index']);

Route::get('/', fn() => view('store'));
Route::middleware('require.admin')->group(function () {
    Route::get('/admin', [AdminPanelController::class, 'index']);
    Route::get('/admin/{section}', [AdminPanelController::class, 'index'])
        ->where('section', 'dashboard|produtos|products|categorias|categories|variacoes|variations|estoque|stock|cupons|coupons|pedidos|orders|clientes|customers|imagens|images|frete|shipping|relatorios|reports|pagamentos|payments|whatsapp|chat|entregas|deliveries|motoristas|drivers|driverhub|central-entregador|settings|configuracoes|backup|branding|header-banner');
});
Route::get('/delivery', fn() => view('delivery'));
Route::get('/entregador', fn() => view('driver'));
Route::get('/driver', fn() => view('driver'));
Route::get('/track', fn() => view('track'));

Route::get('/index.php', fn() => view('store'));
Route::get('/admin.php', [AdminPanelController::class, 'index']);
Route::get('/delivery.php', fn() => view('delivery'));
Route::get('/entregador.php', fn() => view('driver'));
Route::get('/driver.php', fn() => view('driver'));
Route::get('/track.php', fn() => view('track'));
