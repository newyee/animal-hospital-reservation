<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\AvailabilityController;
use App\Http\Controllers\ReservationController;
use Illuminate\Support\Facades\Route;

Route::post('/login', [AuthController::class, 'login']);

// ここから下は、ログインしていないと 401 を返す
Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout']);
    Route::get('/user', [AuthController::class, 'user']);

    // 飼い主だけ。スタッフには 403 を返す
    Route::middleware('can:act-as-owner')->group(function () {
        Route::get('/availability', [AvailabilityController::class, 'show']);
        Route::get('/reservations', [ReservationController::class, 'index']);
        Route::post('/reservations', [ReservationController::class, 'store']);
        Route::delete('/reservations/{reservation}', [ReservationController::class, 'destroy'])->where('reservation', '[0-9]{1,18}');
    });
});
