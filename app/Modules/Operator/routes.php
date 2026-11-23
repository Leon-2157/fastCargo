<?php

use App\Modules\Operator\Controllers\Auth\ForgotPasswordController;
use App\Modules\Operator\Controllers\Auth\LoginController;
use App\Modules\Operator\Controllers\Auth\ResetPasswordController;
use App\Modules\Operator\Controllers\Auth\TwoFactorController;
use App\Modules\Operator\Controllers\BookingOpsController;
use App\Modules\Operator\Controllers\BulkLegActionController;
use App\Modules\Operator\Controllers\CountryBookingController;
use App\Modules\Operator\Controllers\CountryDashboardController;
use App\Modules\Operator\Controllers\CountryFallbackController;
use App\Modules\Operator\Controllers\CountryHubController;
use App\Modules\Operator\Controllers\CustomsClearanceController;
use App\Modules\Operator\Controllers\DashboardController;
use App\Modules\Operator\Controllers\EarningsController;
use App\Modules\Operator\Controllers\EpodController;
use App\Modules\Operator\Controllers\FleetTelemetryController;
use App\Modules\Operator\Controllers\IncidentController;
use App\Modules\Operator\Controllers\LegDispatchController;
use App\Modules\Operator\Controllers\LiveGpsPushController;
use App\Modules\Operator\Controllers\ManifestArrivalSealController;
use App\Modules\Operator\Controllers\ManifestController;
use App\Modules\Operator\Controllers\ProfileController;
use App\Modules\Operator\Controllers\ScannerLookupController;
use App\Modules\Operator\Controllers\TrackingOpsController;
use App\Modules\Shared\Controllers\AccountSecurityController;
use App\Modules\Shared\Controllers\CargoPhotoController;
use App\Modules\Shared\Controllers\CustomsDocumentController;
use App\Modules\Shared\Controllers\NotificationController;
use App\Modules\Shared\Controllers\SmartRerouteController;
use App\Modules\Shared\Controllers\TwoFactorResetController;
use App\Modules\Shared\Middleware\TrackActiveSession;
use Illuminate\Support\Facades\Route;

// Operator auth routes are gated by the VPN IP whitelist middleware in routes/web.php.
Route::middleware('guest:operator')->group(function () {
    Route::get('/login', [LoginController::class, 'showForm'])->name('operator.login');
    Route::post('/login', [LoginController::class, 'login'])->middleware('throttle:5,1,login:');
    // Invitation token onboarding for approved hub operators.
    Route::get('/register/{token}', [LoginController::class, 'showRegister'])->name('operator.register');
    Route::post('/register/{token}', [LoginController::class, 'register']);

    Route::get('/forgot-password', [ForgotPasswordController::class, 'showLinkRequestForm'])->name('operator.password.request');
    Route::post('/forgot-password', [ForgotPasswordController::class, 'sendResetLinkEmail'])->middleware('throttle:5,1,forgot:')->name('operator.password.email');
    Route::get('/reset-password/{token}', [ResetPasswordController::class, 'showResetForm'])->name('operator.password.reset');
    Route::post('/reset-password', [ResetPasswordController::class, 'reset'])->name('operator.password.update');
});

Route::post('/logout', [LoginController::class, 'logout'])->name('operator.logout');

// Require 2FA verification before granting access to terminal operations.
Route::middleware(['auth:operator', 'auth.session'])->group(function () {
    Route::get('/two-factor/challenge', [TwoFactorController::class, 'showChallenge'])->name('operator.2fa.challenge');
    Route::post('/two-factor/verify', [TwoFactorController::class, 'verify'])->middleware('throttle:6,1,2fa:')->name('operator.2fa.verify');
    Route::get('/two-factor/setup', [TwoFactorController::class, 'showSetup'])->name('operator.2fa.setup');
    Route::post('/two-factor/enable', [TwoFactorController::class, 'enable'])->middleware('throttle:6,1,2fa:')->name('operator.2fa.enable');
    Route::get('/two-factor/reset', [TwoFactorResetController::class, 'showResetForm'])->name('operator.2fa.reset');
    Route::post('/two-factor/reset/send', [TwoFactorResetController::class, 'sendOtp'])->middleware('throttle:6,1,2fa:')->name('operator.2fa.reset.send');
    Route::get('/two-factor/reset/verify', [TwoFactorResetController::class, 'showVerifyForm'])->name('operator.2fa.reset.verify.form');
    Route::post('/two-factor/reset/verify', [TwoFactorResetController::class, 'verifyOtp'])->middleware('throttle:6,1,2fa:')->name('operator.2fa.reset.verify');
});

// Protect operator dashboards and cargo actions behind verified 2FA and strict scope isolation.
Route::middleware(['auth:operator', 'auth.session', 'operator.2fa.verified', TrackActiveSession::class])->group(function () {
    Route::get('/two-factor/recovery-codes', [AccountSecurityController::class, 'showCodes'])->name('operator.2fa.recovery.show');
    Route::post('/two-factor/recovery-codes', [AccountSecurityController::class, 'regenerate'])->middleware('throttle:6,1,security:')->name('operator.2fa.recovery.regenerate');
    Route::post('/profile/sessions/revoke', [AccountSecurityController::class, 'revoke'])->middleware('throttle:6,1,security:')->name('operator.sessions.revoke');
    Route::get('/earnings', [EarningsController::class, 'index'])->name('operator.earnings.index');
    Route::get('/', [DashboardController::class, 'entry'])->name('operator.dashboard');

    Route::middleware('operator.scope:hub')->group(function () {
        Route::get('/dashboard', [DashboardController::class, 'index'])->name('operator.hub.dashboard');
        Route::get('/map-data', [DashboardController::class, 'mapData'])->name('operator.dashboard.map');

        Route::prefix('manifests')->name('operator.manifests.')->group(function () {
            Route::get('/', [ManifestController::class, 'index'])->name('index');
            Route::get('/create', [ManifestController::class, 'create'])->name('create');
            Route::post('/', [ManifestController::class, 'store'])->name('store');
            Route::get('/{manifest}', [ManifestController::class, 'show'])->name('show');
            Route::post('/{manifest}/arrival-seal', [ManifestArrivalSealController::class, 'verify'])->name('arrival-seal');
            Route::post('/{manifest}/seal', [ManifestController::class, 'seal'])->name('seal');
            Route::post('/{manifest}/assign-leg', [ManifestController::class, 'assignLeg'])->name('assignLeg');
        });

        Route::prefix('legs')->name('operator.legs.')->group(function () {
            Route::post('/bulk-action', [BulkLegActionController::class, 'handle'])->name('bulk-action');
            Route::post('/{leg}/dispatch', [LegDispatchController::class, 'dispatch'])->name('dispatch');
            Route::post('/{leg}/handover', [LegDispatchController::class, 'handover'])->name('handover');
            Route::put('/{leg}/customs', [CustomsClearanceController::class, 'update'])->name('customs.update');
            Route::post('/{leg}/gps-push', [LiveGpsPushController::class, 'push'])->name('gps-push');
        });

        Route::get('/scanner/lookup', [ScannerLookupController::class, 'lookup'])->name('operator.scanner.lookup');

        Route::prefix('bookings')->name('operator.bookings.')->group(function () {
            Route::get('/', [BookingOpsController::class, 'index'])->name('index');
            Route::get('/{booking}', [BookingOpsController::class, 'show'])->name('show');
            Route::get('/{booking}/label', [BookingOpsController::class, 'downloadLabel'])->name('label');
            Route::get('/{booking}/customs/{document}', [CustomsDocumentController::class, 'operatorDownload'])->name('customs.download');
            Route::put('/{booking}/customs/{document}', [CustomsDocumentController::class, 'review'])->name('customs.review');
            Route::post('/{booking}/photos', [CargoPhotoController::class, 'storeForOperator'])->name('photos.store');
            Route::post('/{booking}/approve', [BookingOpsController::class, 'approve'])->name('approve');
            Route::post('/{booking}/reject', [BookingOpsController::class, 'reject'])->name('reject');
            Route::post('/{booking}/assign', [BookingOpsController::class, 'assignToManifest'])->name('assign');
        });

        Route::prefix('tracking')->name('operator.tracking.')->group(function () {
            Route::get('/', [TrackingOpsController::class, 'index'])->name('index');
            Route::post('/{booking}/event', [TrackingOpsController::class, 'addEvent'])->name('event');
        });

        Route::prefix('epod')->name('operator.epod.')->group(function () {
            Route::get('/{booking}', [EpodController::class, 'showForm'])->name('form');
            Route::post('/{booking}', [EpodController::class, 'store'])->name('store');
        });

        Route::prefix('incidents')->name('operator.incidents.')->group(function () {
            Route::get('/', [IncidentController::class, 'index'])->name('index');
            Route::get('/create/{booking}', [IncidentController::class, 'create'])->name('create');
            Route::post('/', [IncidentController::class, 'store'])->name('store');
            Route::get('/{incident}', [IncidentController::class, 'show'])->name('show');
        });

        Route::prefix('fleet')->name('operator.fleet.')->group(function () {
            Route::get('/', [FleetTelemetryController::class, 'index'])->name('index');
        });

        Route::prefix('profile')->name('operator.profile.')->group(function () {
            Route::get('/', [ProfileController::class, 'show'])->name('show');
            Route::put('/', [ProfileController::class, 'update'])->name('update');
            Route::post('/duty', [ProfileController::class, 'toggleDuty'])->name('duty');
        });
    });

    Route::prefix('country')->name('operator.country.')->middleware('operator.scope:country')->group(function () {
        Route::get('/dashboard', [CountryDashboardController::class, 'index'])->name('dashboard');

        Route::prefix('maps')->name('maps.')->group(function () {
            Route::get('/routes', [CountryDashboardController::class, 'routesMap'])->name('routes');
            Route::get('/routes/data', [CountryDashboardController::class, 'routesMapData'])->name('routes.data');
            Route::get('/hubs', [CountryDashboardController::class, 'hubsMap'])->name('hubs');
            Route::get('/hubs/data', [CountryDashboardController::class, 'hubsMapData'])->name('hubs.data');
        });

        Route::post('/hubs/propose', [CountryHubController::class, 'proposeHub'])->name('hubs.propose');
        Route::post('/hubs/{hub}/toggle', [CountryHubController::class, 'toggleActive'])->name('hubs.toggle');
        Route::post('/pjh/propose', [CountryHubController::class, 'proposePjh'])->name('pjh.propose');

        Route::prefix('bookings')->name('bookings.')->group(function () {
            Route::get('/', [CountryBookingController::class, 'index'])->name('index');
            Route::get('/{booking}', [CountryBookingController::class, 'show'])->name('show');
            Route::get('/{booking}/live', [CountryBookingController::class, 'liveTelemetry'])->name('live');
            Route::post('/legs/{leg}/dispatch', [LegDispatchController::class, 'dispatch'])->name('legs.dispatch');
            Route::post('/legs/{leg}/handover', [LegDispatchController::class, 'handover'])->name('legs.handover');
        });

        Route::prefix('fallback')->name('fallback.')->group(function () {
            Route::get('/', [CountryFallbackController::class, 'index'])->name('index');
            Route::post('/{booking}/reroute', [SmartRerouteController::class, 'forFallback'])->name('reroute');
            Route::post('/{booking}/approve', [CountryFallbackController::class, 'approveBooking'])->name('approve');
            Route::post('/{booking}/event', [CountryFallbackController::class, 'addTrackingEvent'])->name('event');
            Route::post('/legs/{leg}/dispatch', [LegDispatchController::class, 'dispatch'])->name('legs.dispatch');
            Route::post('/legs/{leg}/handover', [LegDispatchController::class, 'handover'])->name('legs.handover');
        });

        Route::prefix('profile')->name('profile.')->group(function () {
            Route::get('/', [CountryDashboardController::class, 'profile'])->name('show');
            Route::put('/', [CountryDashboardController::class, 'updateProfile'])->name('update');
            Route::post('/duty', [CountryDashboardController::class, 'toggleDuty'])->name('duty');
        });
    });

    Route::prefix('notifications')->name('operator.notifications.')->group(function () {
        Route::get('/', [NotificationController::class, 'index'])->name('index');
        Route::post('/read-all', [NotificationController::class, 'markAllRead'])->name('read-all');
        Route::post('/{id}/read', [NotificationController::class, 'markRead'])->name('read');
        Route::put('/preferences', [NotificationController::class, 'updatePreferences'])->name('preferences');
    });

    Route::get('/photos/{photo}', [CargoPhotoController::class, 'stream'])->name('operator.photos.show');
});
