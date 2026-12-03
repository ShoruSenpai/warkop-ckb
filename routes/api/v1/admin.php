<?php

use Illuminate\Support\Facades\Route;

// Controllers
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\RawMaterialController;
use App\Http\Controllers\Api\SupplierPurchaseController;
use App\Http\Controllers\Api\PurchaseReportController;
use App\Http\Controllers\Api\SalesReportController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\EmployeeScheduleController;
use App\Http\Controllers\Api\UserManagementController;
use App\Http\Controllers\Api\AttendanceReportController;


/*
|--------------------------------------------------------------------------
| Admin API
|--------------------------------------------------------------------------
| Accessible by Owner and Admin.
*/

Route::middleware('api-role:owner,admin')->group(function () {

    Route::get('/reports/attendance/overview', [AttendanceReportController::class, 'overview']);
    Route::get('/reports/attendance', [AttendanceReportController::class, 'index']);
    Route::get('/reports/attendance/{attendance}', [AttendanceReportController::class, 'show'])
        ->whereNumber('attendance');

    Route::get('/users', [UserManagementController::class, 'index']);
    Route::get('/users/{user}', [UserManagementController::class, 'show'])->whereNumber('user');
    Route::get('/employees/inactive', [UserManagementController::class, 'inactiveEmployees']);

    Route::middleware('api-role:owner')->group(function (): void {
        Route::post('/users', [UserManagementController::class, 'store']);
        Route::post('/users/{user}/resign', [UserManagementController::class, 'resign'])->whereNumber('user');
        Route::post('/employees/{employee}/reactivate', [UserManagementController::class, 'reactivate'])->whereNumber('employee');
    });

    Route::get('/dashboard/employees/today', [DashboardController::class, 'employeesOnDutyToday']);

    Route::get('/employee-schedules', [EmployeeScheduleController::class, 'index']);
    Route::get('/employee-schedules/{schedule}', [EmployeeScheduleController::class, 'show'])->whereNumber('schedule');
    Route::get('/employees', [EmployeeScheduleController::class, 'employees']);

    Route::middleware('api-role:owner')->group(function (): void {
        Route::post('/employee-schedules', [EmployeeScheduleController::class, 'store']);
        Route::put('/employee-schedules/{schedule}', [EmployeeScheduleController::class, 'update'])->whereNumber('schedule');
        Route::delete('/employee-schedules/{schedule}', [EmployeeScheduleController::class, 'destroy'])->whereNumber('schedule');
    });


    /*
    |--------------------------------------------------------------------------
    | Category Management
    |--------------------------------------------------------------------------
    */

    Route::controller(CategoryController::class)->group(function () {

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
