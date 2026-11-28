<?php

// Laravel Package
use Illuminate\Support\Facades\Route;

// Controller
use App\Http\Controllers\Api\AuthController;

Route::post("/login", [AuthController::class, "login"])->middleware("throttle:5,1");
