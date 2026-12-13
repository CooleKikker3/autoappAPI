<?php

use App\Http\Controllers\Api\AchievementController;
use App\Http\Controllers\Api\AdminFuelController;
use App\Http\Controllers\Api\AdminOdometerController;
use App\Http\Controllers\Api\ColorController;
use App\Http\Controllers\Api\FuelController;
use App\Http\Controllers\Api\LeaderboardController;
use App\Http\Controllers\Api\OdometerController;
use App\Http\Controllers\Api\ReservationController;
use App\Http\Controllers\Api\TokenController;
use App\Http\Controllers\Api\UserController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
| Openbaar: geen API-token nodig.
| Wissel de persoonlijke user_token in voor een API-token.
*/
Route::post('/token', [TokenController::class, 'store'])->middleware('throttle:5,1');

/*
| Beschermd: vereist een geldig API-token.
| Stuur mee als header "X-API-TOKEN: <token>" of "Authorization: Bearer <token>".
*/
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/me', [TokenController::class, 'me']);
    Route::delete('/token', [TokenController::class, 'destroy']);

    // Iedereen die de auto deelt, met naam en kleur.
    Route::get('/users', [UserController::class, 'index']);

    // Kleuren: het palet en de kleur van de ingelogde gebruiker.
    Route::get('/colors', [ColorController::class, 'index']);
    Route::put('/me/color', [ColorController::class, 'update']);

    Route::get('/ping', fn (Request $request) => [
        'pong' => true,
        'user' => $request->user()->name,
    ]);

    // Kilometerstand: de geschiedenis en een nieuwe stand doorgeven.
    Route::get('/odometer', [OdometerController::class, 'index']);
    Route::post('/odometer', [OdometerController::class, 'store']);
    Route::delete('/odometer/{odometer}', [OdometerController::class, 'destroy']);

    // Brandstof: het overzicht en een tankbeurt doorgeven.
    Route::get('/fuel', [FuelController::class, 'index']);
    Route::post('/fuel', [FuelController::class, 'store']);

    // Prestaties: wat je hebt gehaald en hoe ver je met de rest bent.
    Route::get('/achievements', [AchievementController::class, 'index']);

    // Klassement: hoe iedereen ervoor staat, naast elkaar.
    Route::get('/leaderboard', [LeaderboardController::class, 'index']);

    /*
    | Beheer: alleen voor wie `is_admin` heeft staan. Bedoeld om standen recht
    | te zetten die iemand anders vergeten is door te geven.
    */
    Route::middleware('admin')->prefix('admin')->group(function () {
        Route::post('/odometer', [AdminOdometerController::class, 'store']);
        Route::delete('/odometer/{odometer}', [AdminOdometerController::class, 'destroy']);
        Route::post('/fuel', [AdminFuelController::class, 'store']);
        Route::patch('/fuel/{fuelUp}', [AdminFuelController::class, 'update']);
    });

    // Reserveringen: index, store, show, update en destroy.
    Route::apiResource('reservations', ReservationController::class);
});
