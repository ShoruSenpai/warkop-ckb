<?php

use App\Http\Controllers\Api\Cashier\CashierProductController;
// Controllers
use App\Http\Controllers\Api\Cashier\CashierShiftController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Cashier API
|--------------------------------------------------------------------------
| Accessible only by Cashier POS device accounts.
*/

Route::prefix('cashier')
    ->middleware('api-role:cashier')
    ->group(function () {
        Route::controller(CashierShiftController::class)->group(function () {
            Route::get('/store-status', 'storeStatus');
            Route::post('/terminal/logout', 'terminalLogout');
            Route::get('/shifts/current', 'current');
            Route::post('/shifts/open', 'open');
            Route::post('/shifts/close', 'close');
        });

        Route::controller(CashierProductController::class)->group(function () {
            Route::get('/orders', 'indexOrders');
            Route::get('/orders/{order}', 'showOrder')->whereNumber('order');
            Route::post('/orders', 'storeOrder');
        });
    });
