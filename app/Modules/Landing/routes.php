<?php

use App\Modules\Landing\Controllers\HelpCenterController;
use App\Modules\Landing\Controllers\LandingController;
use App\Modules\Landing\Controllers\OperatorApplicationController;
use Illuminate\Support\Facades\Route;

Route::get('/', [LandingController::class, 'index'])->name('landing');
Route::post('/estimate-rate', [LandingController::class, 'estimateRate'])->middleware('throttle:20,1,estimator:')->name('landing.estimate-rate');
Route::post('/apply/operator', [OperatorApplicationController::class, 'store'])->middleware('throttle:5,10,operator-apply:')->name('operator.apply');

Route::get('/help', [HelpCenterController::class, 'index'])->name('landing.help');
Route::view('/privacy', 'landing.privacy')->name('landing.privacy');
Route::view('/terms', 'landing.terms')->name('landing.terms');
