<?php

use App\Modules\Landing\Controllers\DeliveryPreferenceController;
use App\Modules\Landing\Controllers\TrackingPublicController;
use App\Modules\Shared\Controllers\CurrencyController;
use App\Modules\Shared\Controllers\GeoLookupController;
use App\Modules\Shared\Controllers\LocaleController;
use Illuminate\Support\Facades\Route;

// Locale, currency & offline PWA shell work uniformly across all subdomains.
Route::post('/locale/{locale}', [LocaleController::class, 'switch'])
    ->where('locale', 'en|id')
    ->name('locale.switch');
Route::post('/currency/{currency}', [CurrencyController::class, 'switch'])
    ->where('currency', 'IDR|SGD|MYR|THB|USD|idr|sgd|myr|thb|usd')
    ->name('currency.switch');
Route::view('/offline', 'offline')->name('offline');
Route::prefix('geo')->name('geo.')->middleware('throttle:90,1')->group(function (): void {
    Route::get('/search', [GeoLookupController::class, 'search'])->name('search');
    Route::get('/reverse', [GeoLookupController::class, 'reverse'])->name('reverse');
});

// Each module owns its routes.php and is mounted per subdomain.
Route::domain(config('app.domains.landing', 'fastcargo.local'))
    ->group(base_path('app/Modules/Landing/routes.php'));

Route::match(['get', 'post'], '/delivery-preference/{booking}', [DeliveryPreferenceController::class, 'show'])
    ->middleware(['signed:relative', 'throttle:20,1'])->whereUuid('booking')->name('delivery-preference');

// Public tracking must resolve on every subdomain.
Route::get('/track/{trackingNumber}', [TrackingPublicController::class, 'show'])
    ->middleware('throttle:30,1,tracking:')->name('tracking.public');
Route::get('/track/{trackingNumber}/live', [TrackingPublicController::class, 'liveTelemetry'])
    ->name('tracking.public.live');

Route::domain(config('app.domains.customer', 'customer.fastcargo.local'))
    ->group(base_path('app/Modules/Customer/routes.php'));

// Operator portal is restricted by the VPN/IP whitelist middleware.
Route::domain(config('app.domains.operator', 'operator.fastcargo.local'))
    ->middleware(['operator.vpn'])
    ->group(base_path('app/Modules/Operator/routes.php'));

Route::domain(config('app.domains.admin', 'admin.fastcargo.local'))
    ->group(base_path('app/Modules/Admin/routes.php'));

// Internal API for PayG and WA gateway callbacks; auth middleware is applied per route.
Route::prefix('api/internal')
    ->group(base_path('routes/internal.php'));
