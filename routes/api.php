<?php

use App\Http\Controllers\Api\AdminReportController;
use App\Http\Controllers\Api\AlertSubscriptionController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\PanelController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\ReverseGeocodeController;
use App\Http\Controllers\Api\ZoneController;
use App\Http\Controllers\Api\ZoneStatusController;
use Illuminate\Support\Facades\Route;

Route::post('register', [AuthController::class, 'register']);
Route::post('login', [AuthController::class, 'login']);

// Públicos
Route::get('reports', [ReportController::class, 'index']);
Route::get('zones', [ZoneController::class, 'index']);
Route::get('zones/status', ZoneStatusController::class);
Route::get('geocode/reverse', ReverseGeocodeController::class)->middleware('throttle:30,1');

Route::middleware('auth:sanctum')->group(function () {
    Route::get('me', [AuthController::class, 'me']);
    Route::post('logout', [AuthController::class, 'logout']);

    Route::post('reports', [ReportController::class, 'store'])->middleware('throttle:20,1');
    Route::patch('reports/{report}/review', [ReportController::class, 'review']);

    Route::get('subscriptions', [AlertSubscriptionController::class, 'index']);
    Route::post('subscriptions', [AlertSubscriptionController::class, 'store']);
    Route::delete('subscriptions/{id}', [AlertSubscriptionController::class, 'destroy']);

    Route::get('panel/summary', [PanelController::class, 'summary']);
    Route::get('admin/reports', [AdminReportController::class, 'index']);
});
