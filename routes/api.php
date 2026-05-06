<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\AdminMessagesController;
use App\Http\Controllers\Admin\AdminPanelController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BuildController;
use App\Http\Controllers\Api\CategoriesController;
use App\Http\Controllers\Api\CouponsController;
use App\Http\Controllers\Api\CustomersController;
use App\Http\Controllers\Api\DeliveriesController;
use App\Http\Controllers\Api\DriversController;
use App\Http\Controllers\Api\DriverDeliveryController;
use App\Http\Controllers\Api\OrdersController;
use App\Http\Controllers\Api\PaymentsController;
use App\Http\Controllers\Api\ProductsController;
use App\Http\Controllers\Api\ProjectImagesController;
use App\Http\Controllers\Api\PublicController;
use App\Http\Controllers\Api\ReportsController;
use App\Http\Controllers\Api\SettingsController;
use App\Http\Controllers\Api\ShippingMethodsController;
use App\Http\Controllers\Api\StockController;
use App\Http\Controllers\Api\UploadController;
use App\Http\Controllers\Api\VariationsController;
use App\Http\Controllers\Api\PrinterController;
use Illuminate\Support\Facades\DB;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "api" middleware group. Make something great!
|
*/

Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
    return $request->user();
});

Route::middleware('web')->post('login', [AuthController::class, 'login']);
Route::middleware('web')->post('logout', [AuthController::class, 'logout']);
Route::middleware('web')->get('me', [AuthController::class, 'me']);

Route::prefix('public')->group(function () {
    Route::get('config', [PublicController::class, 'config']);
    Route::get('categories', [PublicController::class, 'categories']);
    Route::get('products', [PublicController::class, 'products']);
    Route::get('bootstrap', [PublicController::class, 'bootstrap']);
    Route::get('addons', [PublicController::class, 'addons']);
    Route::get('orders/{orderId}', [PublicController::class, 'showOrder']);
    Route::post('backup/generate', [PaymentsController::class, 'generateBackup']);

    Route::middleware('web')->group(function () {
        Route::post('customers/register', [PublicController::class, 'registerCustomer']);
        Route::post('customers/login', [PublicController::class, 'loginCustomer']);
        Route::post('driver/login', [DriverDeliveryController::class, 'login']);
        Route::get('customer/me', [PublicController::class, 'customerMe']);
        Route::post('customer/logout', [PublicController::class, 'customerLogout']);
        Route::post('driver/logout', [DriverDeliveryController::class, 'logout']);
        Route::post('orders', [PublicController::class, 'createOrder']);
    });

    Route::middleware(['web', 'require.customer'])->group(function () {
        Route::get('customer/messages', [PublicController::class, 'customerMessages']);
        Route::post('customer/messages', [PublicController::class, 'customerMessagesSend']);
    });

    Route::middleware(['web', 'require.driver'])->group(function () {
        Route::get('driver/me', [DriverDeliveryController::class, 'me']);
        Route::get('driver/available-orders', [DriverDeliveryController::class, 'availableOrders']);
        Route::get('driver/my-orders', [DriverDeliveryController::class, 'myOrders']);
        Route::post('driver/orders/{orderId}/accept', [DriverDeliveryController::class, 'acceptOrder']);
        Route::put('driver/orders/{orderId}/status', [DriverDeliveryController::class, 'updateOrderStatus']);
    });
});

Route::middleware(['web', 'require.admin'])->group(function () {
    Route::get('settings', [SettingsController::class, 'index']);
    Route::put('settings', [SettingsController::class, 'update']);

    Route::post('upload', [UploadController::class, 'store']);

    Route::get('project-images', [ProjectImagesController::class, 'index']);
    Route::post('project-images', [ProjectImagesController::class, 'store']);
    Route::post('project-images/bulk-delete', [ProjectImagesController::class, 'bulkDestroy']);
    Route::put('project-images/{imageId}', [ProjectImagesController::class, 'update']);
    Route::delete('project-images/{imageId}', [ProjectImagesController::class, 'destroy']);

    Route::get('products', [ProductsController::class, 'index']);
    Route::post('products', [ProductsController::class, 'store']);
    Route::put('products/{id}', [ProductsController::class, 'update']);
    Route::post('products/{id}/duplicate', [ProductsController::class, 'duplicate']);
    Route::delete('products/{id}', [ProductsController::class, 'destroy']);
    Route::post('products/bulk-delete', [ProductsController::class, 'bulkDestroy']);
    Route::post('products/price-bulk', [ProductsController::class, 'priceBulk']);
    Route::post('products/import', [ProductsController::class, 'import']);
    Route::get('products/template', [ProductsController::class, 'downloadTemplate']);

    Route::get('categories', [CategoriesController::class, 'index']);
    Route::post('categories', [CategoriesController::class, 'store']);
    Route::put('categories/{id}', [CategoriesController::class, 'update']);
    Route::delete('categories/{id}', [CategoriesController::class, 'destroy']);
    Route::post('categories/bulk-delete', [CategoriesController::class, 'bulkDestroy']);

    Route::get('variations', [VariationsController::class, 'index']);
    Route::post('variations', [VariationsController::class, 'store']);
    Route::put('variations/{id}', [VariationsController::class, 'update']);
    Route::delete('variations/{id}', [VariationsController::class, 'destroy']);
    Route::post('variations/bulk-delete', [VariationsController::class, 'bulkDestroy']);

    Route::get('coupons', [CouponsController::class, 'index']);
    Route::post('coupons', [CouponsController::class, 'store']);
    Route::put('coupons/{id}', [CouponsController::class, 'update']);
    Route::delete('coupons/{id}', [CouponsController::class, 'destroy']);
    Route::post('coupons/bulk-delete', [CouponsController::class, 'bulkDestroy']);

    Route::get('customers', [CustomersController::class, 'index']);
    Route::post('customers', [CustomersController::class, 'store']);
    Route::put('customers/{id}', [CustomersController::class, 'update']);
    Route::delete('customers/{id}', [CustomersController::class, 'destroy']);

    Route::get('admin/messages', [AdminMessagesController::class, 'index']);
    Route::get('admin/messages/{customerId}', [AdminMessagesController::class, 'show']);
    Route::post('admin/messages', [AdminMessagesController::class, 'store']);
    Route::get('admin/chat/{customerId}', [AdminMessagesController::class, 'popup']);
    Route::post('admin/chats/{customerId}/archive', [AdminMessagesController::class, 'archive']);
    Route::delete('admin/chats/{customerId}', [AdminMessagesController::class, 'destroy']);
    Route::get('admin/chats/{customerId}/report', [AdminMessagesController::class, 'report']);

    Route::get('orders', [OrdersController::class, 'index']);
    Route::put('orders/{id}', [OrdersController::class, 'update']);
    Route::delete('orders/{id}', [OrdersController::class, 'destroy']);
    Route::post('orders/bulk-delete', [OrdersController::class, 'bulkDestroy']);

    // Route::get('deliveries', [DeliveriesController::class, 'index']);

    Route::get('drivers', [DriversController::class, 'index']);
    Route::post('drivers', [DriversController::class, 'store']);
    Route::put('drivers/{id}', [DriversController::class, 'update']);
    Route::delete('drivers/{id}', [DriversController::class, 'destroy']);

    Route::get('shipping-methods', [ShippingMethodsController::class, 'index']);
    Route::post('shipping-methods', [ShippingMethodsController::class, 'store']);
    Route::put('shipping-methods/{id}', [ShippingMethodsController::class, 'update']);
    Route::delete('shipping-methods/{id}', [ShippingMethodsController::class, 'destroy']);

    Route::get('stock', [StockController::class, 'index']);
    Route::post('stock', [StockController::class, 'store']);
    Route::put('stock/{id}', [StockController::class, 'update']);
    Route::delete('stock/{id}', [StockController::class, 'destroy']);

    Route::get('reports/sales', [ReportsController::class, 'sales']);
    Route::get('reports/dashboard', [ReportsController::class, 'dashboard']);
    Route::get('reports/overview', [ReportsController::class, 'overview']);
    Route::get('reports/pulse', [ReportsController::class, 'pulse']);
    Route::get('reports/export/{format}', [ReportsController::class, 'export']);

    Route::post('payments/mercadopago/preference', [PaymentsController::class, 'mercadopagoPreference']);
    Route::get('payments/summary', [PaymentsController::class, 'summary']);
    Route::put('payments/settings', [PaymentsController::class, 'saveSettings']);
    Route::post('payments/generate-backup', [PaymentsController::class, 'generateBackup']);

    Route::post('build/deploy', [BuildController::class, 'deploy']);
    Route::get('builds', [BuildController::class, 'index']);
    Route::post('builds/bulk-delete', [BuildController::class, 'bulkDestroy']);
    Route::get('builds/{id}', [BuildController::class, 'show']);
    Route::delete('builds/{id}', [BuildController::class, 'destroy']);
    Route::post('builds/clear-cache', [BuildController::class, 'clearCache']);
    Route::post('builds/cleanup-old', [BuildController::class, 'cleanupOld']);

    // Rotas para impressora térmica
    Route::get('printer/list', [PrinterController::class, 'listPrinters']);
    Route::post('printer/configure', [PrinterController::class, 'configurePrinter']);
    Route::get('printer/config', [PrinterController::class, 'getPrinterConfig']);
    Route::post('printer/test', [PrinterController::class, 'testPrinter']);
    Route::post('printer/print/{orderId}', [PrinterController::class, 'printOrder']);
    Route::post('printer/register-desktop', [PrinterController::class, 'registerDesktop']);
    Route::delete('printer/config', [PrinterController::class, 'removePrinterConfig']);
});

Route::get('all-data', function () {
    return response()->json([
        'admins' => App\Models\Admin::all(),
        'categories' => App\Models\Category::all(),
        'products' => App\Models\Product::all(),
        'variations' => App\Models\Variation::all(),
        'product_variations' => DB::table('product_variations')->get(),
        'coupons' => App\Models\Coupon::all(),
        'customers' => App\Models\Customer::all(),
        'orders' => App\Models\Order::all(),
        'order_items' => App\Models\OrderItem::all(),
        'shipping_methods' => App\Models\ShippingMethod::all(),
        'stock_movements' => App\Models\StockMovement::all(),
        'messages' => App\Models\Message::all(),
        'settings' => App\Models\Setting::all(),
        'drivers' => App\Models\Driver::all(),
        'builds' => App\Models\Build::all(),
    ]);
});

// API routes for deliveries
Route::get('deliveries', [DeliveriesController::class, 'index']);
Route::post('deliveries/{orderId}/assign-driver', [DeliveriesController::class, 'assignDriver']);

// Build routes moved to web.php