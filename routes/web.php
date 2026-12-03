<?php

use App\Http\Controllers\Web\AuthController;
use App\Http\Controllers\Api\PurchaseReportController;
use App\Http\Controllers\Api\SalesReportController;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Guest routes
|--------------------------------------------------------------------------
*/

Route::middleware("guest")->group(function () {
    Route::get("/login", [AuthController::class, "showLogin"])->name("login");
    Route::post("/login", [AuthController::class, "processLogin"])->name(
        "login.process",
    );
});

Route::get("/", function () {
    return Auth::check()
        ? redirect()->route("dashboard.index")
        : redirect()->route("login");
})->name("home");

/*
|--------------------------------------------------------------------------
| Admin panel routes
|--------------------------------------------------------------------------
|
| Keep the permitted admin roles in this middleware declaration. To adjust
| access later, update this role list or add a nested role group below.
*/

Route::middleware(["auth", "role:owner,admin"])->group(function () {
    Route::post("/logout", [AuthController::class, "logout"])->name("logout");

    Route::get("/dashboard", fn() => view("dashboard.index"))->name("dashboard.index",);

    // Employee Schedule
    Route::get('/schedule', fn() => view("schedule.index"))->name("schedule.index");

    // Product pages.
    Route::get("/products", fn() => view("products.index"))->name("products.index",);
    Route::get("/products/create", fn() => view("products.create"))->name("products.create",);
    Route::get("/products/{product}/edit", fn($product) => view("products.edit", ["productId" => $product]),)->name("products.edit");

    // Inventory and supplier pages.
    Route::get("/raw-materials", fn() => view("raw-materials.index"))->name("raw-material.index",);
    Route::get("/suppliers", fn() => view("suppliers.index"))->name("supplier.index",);

    // Reports.
    Route::get("/reports/sales/pdf", [SalesReportController::class, "pdf"])->name("reports.sales.pdf");
    Route::get("/reports/purchases/pdf", [PurchaseReportController::class, "pdf"])->name("reports.purchases.pdf");
    Route::get("/reports/sales", fn() => view("reports.sales.index"))->name("reports.sales.index",);
    Route::get("/reports/purchases", fn() => view("reports.purchases.index"),)->name("reports.purchases.index");
    Route::get("/reports/purchases/invoices", fn() => view("reports.purchases.invoices"),)->name("reports.purchases.invoices");
    Route::get("/reports/purchases/invoices/{purchase}", fn($purchase) => view("reports.purchases.show", ["purchaseId" => $purchase]))->whereNumber("purchase")->name("reports.purchases.show");
    Route::get("/reports/attendance/pdf", [\App\Http\Controllers\Api\AttendanceReportController::class, "pdf"])->name("reports.attendance.pdf");
    Route::get("/reports/attendance", fn() => view("reports.attendance.index"),)->name("reports.attendance.index");
    Route::get("/reports/attendance/history", fn() => view("reports.attendance.history"),)->name("reports.attendance.history");
    Route::get("/reports/attendance/{attendance}", fn($attendance) => view("reports.attendance.detail", ["attendanceId" => $attendance]))->whereNumber("attendance")->name("reports.attendance.show");

    // System route
    Route::get("/users", fn() => view("users.index"))->name("users.index");
    Route::get("/notification", fn() => view("notification.index"))->name("notification.index",);
    Route::get("/settings", fn() => view("settings.index"))->name("settings.index");

    // Testing route
    Route::get('/testing-503', fn() => view("testing.503"))->name("testing.index");
    // Add owner-only pages in a nested role:owner group when needed.
});
