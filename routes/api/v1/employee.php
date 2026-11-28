<?php

use Illuminate\Support\Facades\Route;

// Controllers
use App\Http\Controllers\Api\Employee\ProfileController;
use App\Http\Controllers\Api\Employee\ScheduleController;
use App\Http\Controllers\Api\Employee\AttendanceController;

Route::prefix("employee")->middleware("api-role:employee")->group(function (): void {
    Route::get("/profile", [ProfileController::class, "show"]);

    Route::get("/schedules/today", [ScheduleController::class, "today"]);
    Route::get("/schedules", [ScheduleController::class, "index"]);
    Route::get("/schedules/{schedule}", [ScheduleController::class, "show"])
        ->whereNumber("schedule");

    Route::get("/attendances/today", [AttendanceController::class, "today"]);
    Route::get("/attendances", [AttendanceController::class, "index"]);
    Route::get("/attendances/{attendance}", [AttendanceController::class, "show"])
        ->whereNumber("attendance");
    Route::post("/attendances/check-in", [AttendanceController::class, "checkIn"]);
    Route::post("/attendances/check-out", [AttendanceController::class, "checkOut"]);
});
