<?php

use App\Modules\Landing\Controllers\LandingController;
use App\Modules\Landing\Controllers\OperatorApplicationController;
use Illuminate\Support\Facades\Route;

Route::get('/', [LandingController::class, 'index'])->name('landing');
Route::post('/apply/operator', [OperatorApplicationController::class, 'store'])->name('operator.apply');
