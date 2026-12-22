<?php

use App\Modules\Operator\Controllers\Auth\ForgotPasswordController;
use App\Modules\Operator\Controllers\Auth\LoginController;
use App\Modules\Operator\Controllers\Auth\ResetPasswordController;
use App\Modules\Operator\Controllers\BookingEtaController;
use App\Modules\Operator\Controllers\BookingOpsController;
use App\Modules\Operator\Controllers\BulkLegActionController;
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
use App\Modules\Shared\Controllers\CargoPhotoController;
use App\Modules\Shared\Controllers\CustomsDocumentController;
use App\Modules\Shared\Controllers\NotificationController;
use App\Modules\Shared\Controllers\SmartRerouteController;
use Illuminate\Support\Facades\Route;

// Operator auth routes are gated by the VPN IP whitelist middleware in routes/web.php.
Route::middleware('guest:operator')->group(function () {
    Route::get('/login', [LoginController::class, 'showForm'])->name('operator.login');
    Route::post('/login', [LoginController::class, 'login'])->middleware('throttle:20,1,login:');
    // Invitation token onboarding for approved Country Operators.
    Route::get('/register/{token}', [LoginController::class, 'showRegister'])->name('operator.register');
    Route::post('/register/{token}', [LoginController::class, 'register']);

    Route::get('/forgot-password', [ForgotPasswordController::class, 'showLinkRequestForm'])->name('operator.password.request');
    Route::post('/forgot-password', [ForgotPasswordController::class, 'sendResetLinkEmail'])->middleware('throttle:5,1,forgot:')->name('operator.password.email');
    Route::get('/reset-password/{token}', [ResetPasswordController::class, 'showResetForm'])->name('operator.password.reset');
    Route::post('/reset-password', [ResetPasswordController::class, 'reset'])->name('operator.password.update');
});

Route::post('/logout', [LoginController::class, 'logout'])->name('operator.logout');

Route::middleware(['auth:operator', 'auth.session'])->group(function () {
    Route::prefix('profile')->name('operator.profile.')->group(function () {
        Route::get('/', [ProfileController::class, 'show'])->name('show');
        Route::put('/', [ProfileController::class, 'update'])->name('update');
        Route::put('/password', [ProfileController::class, 'updatePassword'])->middleware('throttle:6,1')->name('password');
        Route::post('/duty', [ProfileController::class, 'toggleDuty'])->name('duty');
    });

    Route::prefix('notifications')->name('operator.notifications.')->group(function () {
        Route::get('/', [NotificationController::class, 'index'])->name('index');
        Route::post('/read-all', [NotificationController::class, 'markAllRead'])->name('read-all');
        Route::post('/{id}/read', [NotificationController::class, 'markRead'])->name('read');
        Route::put('/preferences', [NotificationController::class, 'updatePreferences'])->name('preferences');
    });

    Route::get('/photos/{photo}', [CargoPhotoController::class, 'stream'])->name('operator.photos.show');
});

Route::middleware(['auth:operator', 'auth.session', 'operator.scope:country'])->group(function () {
    Route::get('/', [DashboardController::class, 'index'])->name('operator.dashboard');
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('operator.hub.dashboard');
    Route::get('/map-data', [DashboardController::class, 'mapData'])->name('operator.dashboard.map');

    Route::prefix('maps')->name('operator.maps.')->group(function () {
        Route::get('/routes', [DashboardController::class, 'routesMap'])->name('routes');
        Route::get('/routes/data', [DashboardController::class, 'routesMapData'])->name('routes.data');
        Route::get('/hubs', [DashboardController::class, 'hubsMap'])->name('hubs');
        Route::get('/hubs/data', [DashboardController::class, 'hubsMapData'])->name('hubs.data');
    });

    Route::post('/hubs/propose', [CountryHubController::class, 'proposeHub'])->name('operator.hubs.propose');
    Route::post('/hubs/{hub}/toggle', [CountryHubController::class, 'toggleActive'])->name('operator.hubs.toggle');

    Route::get('/earnings', [EarningsController::class, 'index'])->name('operator.earnings.index');
    Route::get('/scanner/lookup', [ScannerLookupController::class, 'lookup'])->name('operator.scanner.lookup');
    Route::delete('/photos/{photo}', [CargoPhotoController::class, 'destroy'])->name('operator.photos.destroy');

    Route::prefix('epod')->name('operator.epod.')->group(function () {
        Route::get('/{booking}', [EpodController::class, 'showForm'])->name('form');
        Route::post('/{booking}', [EpodController::class, 'store'])->name('store');
    });

    Route::prefix('manifests')->name('operator.manifests.')->group(function () {
        Route::get('/', [ManifestController::class, 'index'])->name('index');
        Route::get('/create', [ManifestController::class, 'create'])->name('create');
        Route::post('/', [ManifestController::class, 'store'])->name('store');
        Route::get('/{manifest}', [ManifestController::class, 'show'])->name('show');
        Route::put('/{manifest}', [ManifestController::class, 'update'])->name('update');
        Route::delete('/{manifest}', [ManifestController::class, 'destroy'])->name('destroy');
        Route::post('/{manifest}/arrival-seal', [ManifestArrivalSealController::class, 'verify'])->name('arrival-seal');
        Route::post('/{manifest}/seal', [ManifestController::class, 'seal'])->name('seal');
        Route::post('/{manifest}/depart', [ManifestController::class, 'depart'])->name('depart');
        Route::post('/{manifest}/arrive', [ManifestController::class, 'arrive'])->name('arrive');
        Route::post('/{manifest}/assign-leg', [ManifestController::class, 'assignLeg'])->name('assignLeg');
        Route::delete('/{manifest}/items/{item}', [ManifestController::class, 'removeItem'])->name('items.destroy');
        Route::post('/{manifest}/gps-push', [ManifestController::class, 'gpsPush'])->name('gps-push');
    });

    Route::prefix('legs')->name('operator.legs.')->group(function () {
        Route::post('/bulk-action', [BulkLegActionController::class, 'handle'])->name('bulk-action');
        Route::post('/{leg}/dispatch', [LegDispatchController::class, 'dispatch'])->name('dispatch');
        Route::post('/{leg}/handover', [LegDispatchController::class, 'handover'])->name('handover');
        Route::post('/{leg}/handover-dispatch', [LegDispatchController::class, 'handoverAndDispatch'])->name('handover-dispatch');
        Route::put('/{leg}/customs', [CustomsClearanceController::class, 'update'])->name('customs.update');
        Route::post('/{leg}/gps-push', [LiveGpsPushController::class, 'push'])->name('gps-push');
    });

    Route::prefix('bookings')->name('operator.bookings.')->group(function () {
        Route::get('/', [BookingOpsController::class, 'index'])->name('index');
        Route::get('/customs-review', [CustomsDocumentController::class, 'operatorIndex'])->name('customs.index');
        Route::get('/{booking}/customs', [CustomsDocumentController::class, 'operatorShow'])->name('customs.show');
        Route::get('/{booking}', [BookingOpsController::class, 'show'])->name('show');
        Route::post('/{booking}/pickup', [BookingOpsController::class, 'inspectPickup'])->name('pickup');
        Route::get('/{booking}/eta', [BookingEtaController::class, 'edit'])->name('eta.edit');
        Route::patch('/{booking}/eta', [BookingEtaController::class, 'update'])->name('eta.update');
        Route::get('/{booking}/live', [BookingOpsController::class, 'live'])->name('live');
        Route::get('/{booking}/label', [BookingOpsController::class, 'downloadLabel'])->name('label');
        Route::get('/{booking}/customs/{document}', [CustomsDocumentController::class, 'operatorDownload'])->name('customs.download');
        Route::put('/{booking}/customs/{document}', [CustomsDocumentController::class, 'review'])->name('customs.review');
        Route::post('/{booking}/photos', [CargoPhotoController::class, 'storeForOperator'])->name('photos.store');
        Route::delete('/{booking}/photos/{photo}', [CargoPhotoController::class, 'destroyForOperator'])->name('photos.destroy');
        Route::post('/{booking}/approve', [BookingOpsController::class, 'approve'])->name('approve');
        Route::post('/{booking}/reject', [BookingOpsController::class, 'reject'])->name('reject');
        Route::post('/{booking}/assign', [BookingOpsController::class, 'assignToManifest'])->name('assign');
        Route::post('/{booking}/reroute', [SmartRerouteController::class, 'forOperatorBooking'])->name('reroute');
    });

    Route::prefix('tracking')->name('operator.tracking.')->group(function () {
        Route::get('/', [TrackingOpsController::class, 'index'])->name('index');
        Route::post('/{booking}/event', [TrackingOpsController::class, 'addEvent'])->name('event');
    });

    Route::prefix('incidents')->name('operator.incidents.')->group(function () {
        Route::get('/', [IncidentController::class, 'index'])->name('index');
        Route::get('/create/{booking?}', [IncidentController::class, 'create'])->name('create');
        Route::post('/', [IncidentController::class, 'store'])->name('store');
        Route::get('/{incident}', [IncidentController::class, 'show'])->name('show');
        Route::patch('/{incident}/handling', [IncidentController::class, 'advance'])->name('handling');
    });

    Route::prefix('fleet')->name('operator.fleet.')->group(function () {
        Route::get('/', [FleetTelemetryController::class, 'index'])->name('index');
    });

    // Compatibility redirects for legacy /country/* bookmarks.
    Route::prefix('country')->group(function () {
        Route::get('/dashboard', fn () => redirect()->route('operator.dashboard'));
        Route::get('/maps/routes', fn () => redirect()->route('operator.maps.routes'));
        Route::get('/maps/hubs', fn () => redirect()->route('operator.maps.hubs'));
        Route::get('/bookings', fn () => redirect()->route('operator.bookings.index'));
        Route::get('/bookings/{booking}', fn (string $booking) => redirect()->route('operator.bookings.show', $booking));
        Route::get('/profile', fn () => redirect()->route('operator.profile.show'));
    });
});
