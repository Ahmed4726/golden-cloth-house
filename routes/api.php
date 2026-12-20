<?php

use App\Http\Controllers\Api\MobileAdminController;
use App\Http\Controllers\Api\MobileCheckoutController;
use App\Http\Controllers\Api\MobileScannerAuthController;
use App\Http\Controllers\Api\MobileStorefrontController;
use App\Http\Controllers\CatalogImportController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\ProductBarcodeScannerController;
use App\Http\Middleware\AuthenticateScannerApi;
use Illuminate\Support\Facades\Route;

Route::prefix('storefront')->group(function () {
    Route::get('/home', [MobileStorefrontController::class, 'home'])
        ->name('mobile-storefront.home');
    Route::get('/products', [MobileStorefrontController::class, 'products'])
        ->name('mobile-storefront.products');
    Route::get('/products/{product}', [MobileStorefrontController::class, 'show'])
        ->name('mobile-storefront.product');
    Route::post('/checkout', [MobileCheckoutController::class, 'store'])
        ->middleware('throttle:10,1')
        ->name('mobile-storefront.checkout');
});

Route::prefix('mobile')->group(function () {
    Route::post('/login', [MobileScannerAuthController::class, 'login'])
        ->middleware('throttle:6,1')
        ->name('mobile-scanner.login');

    Route::middleware(AuthenticateScannerApi::class)->group(function () {
        Route::get('/dashboard', [MobileAdminController::class, 'dashboard'])
            ->name('mobile-scanner.dashboard');
        Route::get('/orders', [MobileAdminController::class, 'orders'])
            ->name('mobile-scanner.orders');
        Route::patch('/orders/{order}', [OrderController::class, 'update'])
            ->name('mobile-scanner.orders.update');
        Route::get('/products/list', [MobileAdminController::class, 'products'])
            ->name('mobile-scanner.products');
        Route::patch('/products/{product}', [MobileAdminController::class, 'updateProduct'])
            ->name('mobile-scanner.products.update');
        Route::post('/products/bulk-sale', [OrderController::class, 'storeBulkSale'])
            ->name('mobile-scanner.products.bulk-sale');
        Route::get('/customers', [MobileAdminController::class, 'customers'])
            ->name('mobile-scanner.customers');
        Route::get('/management-data', [MobileAdminController::class, 'managementData'])
            ->name('mobile-scanner.management-data');
        Route::get('/catalog-imports', [CatalogImportController::class, 'mobileIndex'])
            ->name('mobile-scanner.catalog-imports');
        Route::post('/catalog-imports', [CatalogImportController::class, 'store'])
            ->middleware('throttle:10,1')
            ->name('mobile-scanner.catalog-imports.store');
        Route::get('/catalog-imports/{catalogImport}', [CatalogImportController::class, 'mobileShow'])
            ->name('mobile-scanner.catalog-imports.show');
        Route::get('/catalog-imports/{catalogImport}/pdf', [CatalogImportController::class, 'pdf'])
            ->name('mobile-scanner.catalog-imports.pdf');
        Route::post('/catalog-imports/{catalogImport}/finalize', [CatalogImportController::class, 'finalize'])
            ->middleware('throttle:10,1')
            ->name('mobile-scanner.catalog-imports.finalize');
        Route::post('/catalog-imports/{catalogImport}/publish', [CatalogImportController::class, 'publish'])
            ->name('mobile-scanner.catalog-imports.publish');
        Route::delete('/catalog-imports/{catalogImport}', [CatalogImportController::class, 'destroy'])
            ->name('mobile-scanner.catalog-imports.destroy');
        Route::post('/logout', [MobileScannerAuthController::class, 'logout'])
            ->name('mobile-scanner.logout');
        Route::get('/products', [ProductBarcodeScannerController::class, 'lookup'])
            ->name('mobile-scanner.lookup');
        Route::post('/products/{product}/sale', [OrderController::class, 'storeSale'])
            ->name('mobile-scanner.sale');
        Route::post('/order-items/{orderItem}/return', [OrderController::class, 'returnSale'])
            ->name('mobile-scanner.return');
    });
});
