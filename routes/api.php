<?php

// Laravel Package
use Illuminate\Support\Facades\Route;

// Controller & Middleware
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\Employee\AttendanceController;
use App\Http\Middleware\ExtendTokenActivity;

/*
|--------------------------------------------------------------------------
| Public API routes
|--------------------------------------------------------------------------
*/

require __DIR__ . "/api/v1/auth.php";

Route::get("/employee/attendances/{attendance}/selfie", [
    AttendanceController::class,
    "selfie",
])
    ->whereNumber("attendance")
    ->middleware("signed")
    ->name("api.employee.attendances.selfie");

/*
|--------------------------------------------------------------------------
| Authenticated API routes
|--------------------------------------------------------------------------
*/

Route::middleware(["auth:sanctum", ExtendTokenActivity::class])->group(function () {
        Route::post("/logout", [AuthController::class, "logout"]);

        require __DIR__ . "/api/v1/admin.php";
        require __DIR__ . "/api/v1/employee.php";
        require __DIR__ . "/api/v1/cashier.php";
        require __DIR__ . "/api/v1/shared.php";

    },
);
