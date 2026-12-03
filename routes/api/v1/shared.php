<?php

use Illuminate\Support\Facades\Route;

// Controllers
use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\ProductController;

/*
|--------------------------------------------------------------------------
| Shared API
|--------------------------------------------------------------------------
| Accessible by Owner, Admin, and Cashier.
*/

Route::middleware('api-role:owner,admin,cashier')->group(function () {
    Route::get('/categories', [CategoryController::class, 'index']);
    Route::get('/products', [ProductController::class, 'index']);
});

