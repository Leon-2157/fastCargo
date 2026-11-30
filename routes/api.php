<?php

use App\Modules\Api\Controllers\AuthController;
use App\Modules\Api\Controllers\ExceptionController;
use App\Modules\Api\Controllers\MasterDataController;
use App\Modules\Api\Controllers\ShipmentController;
use App\Modules\Api\Controllers\ShipmentEtaController;
use App\Modules\Api\Controllers\ShipmentPickupController;
use App\Modules\Api\Controllers\TrackingController;
use App\Modules\Api\Middleware\EnsureApiAccount;
use Illuminate\Support\Facades\Route;

Route::post('register', [AuthController::class, 'register'])->middleware('throttle:5,1,api-register:');
Route::post('login', [AuthController::class, 'login'])->middleware('throttle:20,1,api-login:');

Route::middleware(['auth:sanctum', EnsureApiAccount::class])->group(function () {
    Route::post('logout', [AuthController::class, 'logout']);
    Route::get('user', [AuthController::class, 'user']);
    Route::get('shipments', [ShipmentController::class, 'index']);
    Route::post('shipments', [ShipmentController::class, 'store']);
    Route::get('shipments/{id}', [ShipmentController::class, 'show']);
    Route::match(['put', 'patch'], 'shipments/{id}', [ShipmentController::class, 'update']);
    Route::patch('shipments/{id}/eta', [ShipmentEtaController::class, 'update']);
    Route::post('shipments/{id}/ready-for-pickup', [ShipmentPickupController::class, 'ready']);
    Route::post('shipments/{id}/pickup', [ShipmentPickupController::class, 'inspect']);
    Route::delete('shipments/{id}', [ShipmentController::class, 'cancel']);
    Route::get('shipments/{id}/tracking', [TrackingController::class, 'index']);
    Route::post('shipments/{id}/tracking', [TrackingController::class, 'store']);
    Route::get('shipments/{id}/exceptions', [ExceptionController::class, 'index']);
    Route::post('shipments/{id}/exceptions', [ExceptionController::class, 'store']);
    Route::patch('exceptions/{id}', [ExceptionController::class, 'update']);
    Route::get('carriers', [MasterDataController::class, 'carriers']);
    Route::post('carriers', [MasterDataController::class, 'storeCarrier']);
    Route::get('locations', [MasterDataController::class, 'locations']);
    Route::post('locations', [MasterDataController::class, 'storeLocation']);
});
