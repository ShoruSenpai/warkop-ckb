<?php

use Illuminate\Support\Facades\Route;

// Controllers
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\RawMaterialController;
use App\Http\Controllers\Api\SupplierPurchaseController;
use App\Http\Controllers\Api\PurchaseReportController;
use App\Http\Controllers\Api\SalesReportController;


/*
|--------------------------------------------------------------------------
| Admin API
|--------------------------------------------------------------------------
| Accessible by Owner and Admin.
*/

Route::middleware('api-role:owner,admin')->group(function () {


    /*
    |--------------------------------------------------------------------------
    | Category Management
    |--------------------------------------------------------------------------
    */

    Route::controller(CategoryController::class)->group(function () {

        Route::get('/categories', 'index');

        // Owner only.
        Route::middleware('api-role:owner')->group(function () {
            Route::post('/categories', 'store');
        });

    });


    /*
    |--------------------------------------------------------------------------
    | Product Management
    |--------------------------------------------------------------------------
    */

    Route::controller(ProductController::class)->group(function () {

        // Product CRUD.
        Route::get('/products', 'index');
        Route::post('/products', 'store');
        Route::get('/products/{product}', 'show');
        Route::put('/products/{product}', 'update');
        Route::delete('/products/{product}', 'destroy');

        // Product packagings.
        Route::get('/products/{product}/packagings', 'packagingIndex');
        Route::post('/products/{product}/packagings', 'packagingStore');
        Route::put('/products/{product}/packagings/{packaging}', 'packagingUpdate');
        Route::delete('/products/{product}/packagings/{packaging}', 'packagingDestroy');

    });


    /*
    |--------------------------------------------------------------------------
    | Raw Material Management
    |--------------------------------------------------------------------------
    */

    Route::controller(RawMaterialController::class)->group(function () {

        // Raw material CRUD.
        Route::get('/raw-materials', 'index');
        Route::post('/raw-materials', 'store');
        Route::put('/raw-materials/{rawMaterial}', 'update');
        Route::delete('/raw-materials/{rawMaterial}', 'destroy');

        // Raw material packagings.
        Route::get('/raw-materials/{rawMaterial}/packagings', 'packagingIndex');
        Route::post('/raw-materials/{rawMaterial}/packagings', 'packagingStore');
        Route::put('/raw-materials/{rawMaterial}/packagings/{packaging}', 'packagingUpdate');
        Route::delete('/raw-materials/{rawMaterial}/packagings/{packaging}', 'packagingDestroy');

    });


    /*
    |--------------------------------------------------------------------------
    | Supplier Purchase Management
    |--------------------------------------------------------------------------
    */

    Route::controller(SupplierPurchaseController::class)->group(function () {

        Route::get('/inventory-items', 'getInventoryItems');
        Route::get('/supplier-suggestions', 'getSupplierSuggestions');
        Route::post('/supplier-purchases', 'store');
        Route::put('/supplier-purchases/{purchase}/status', 'updateStatus')->whereNumber('purchase');
        Route::delete('/supplier-purchases/{purchase}', 'destroy')->whereNumber('purchase');

    });


    /*
    |--------------------------------------------------------------------------
    | Purchase Reports
    |--------------------------------------------------------------------------
    */

    Route::controller(PurchaseReportController::class)->group(function () {

        Route::get('/reports/purchases/summary', 'summary');
        Route::get('/reports/purchases', 'index');
        Route::get('/reports/purchases/{purchase}', 'show')->whereNumber('purchase');

    });


    /*
    |--------------------------------------------------------------------------
    | Sales Reports
    |--------------------------------------------------------------------------
    */

    Route::controller(SalesReportController::class)->group(function () {

        Route::get('/reports/sales/summary', 'summary');
        Route::get('/reports/sales', 'index');
        Route::get('/reports/sales/{order}', 'show')->whereNumber('order');

    });

});
