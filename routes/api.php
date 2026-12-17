<?php

use App\Http\Controllers\Api\MobileScannerAuthController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\ProductBarcodeScannerController;
use App\Http\Middleware\AuthenticateScannerApi;
use Illuminate\Support\Facades\Route;

Route::prefix('mobile')->group(function () {
    Route::post('/login', [MobileScannerAuthController::class, 'login'])
        ->middleware('throttle:6,1')
        ->name('mobile-scanner.login');

    Route::middleware(AuthenticateScannerApi::class)->group(function () {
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
