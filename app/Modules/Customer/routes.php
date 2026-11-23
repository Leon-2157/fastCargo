<?php

use App\Modules\Customer\Controllers\Auth\ForgotPasswordController;
use App\Modules\Customer\Controllers\Auth\LoginController;
use App\Modules\Customer\Controllers\Auth\RegisterController;
use App\Modules\Customer\Controllers\Auth\ResetPasswordController;
use App\Modules\Customer\Controllers\Auth\TwoFactorController;
use App\Modules\Customer\Controllers\BookingController;
use App\Modules\Customer\Controllers\BulkBookingImportController;
use App\Modules\Customer\Controllers\ClaimController;
use App\Modules\Customer\Controllers\CustomerPrivacyController;
use App\Modules\Customer\Controllers\DashboardController;
use App\Modules\Customer\Controllers\InvoiceController;
use App\Modules\Customer\Controllers\OnboardingController;
use App\Modules\Customer\Controllers\ProfileController;
use App\Modules\Customer\Controllers\ShipmentRatingController;
use App\Modules\Customer\Controllers\TrackingController;
use App\Modules\Shared\Controllers\AccountSecurityController;
use App\Modules\Shared\Controllers\CargoPhotoController;
use App\Modules\Shared\Controllers\CustomsDocumentController;
use App\Modules\Shared\Controllers\NotificationController;
use App\Modules\Shared\Controllers\TwoFactorResetController;
use App\Modules\Shared\Middleware\TrackActiveSession;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// Public authentication and password recovery routes for unauthenticated customers.
Route::middleware('guest:customer')->group(function () {
    Route::get('/login', [LoginController::class, 'showForm'])->name('customer.login');
    Route::post('/login', [LoginController::class, 'login'])->middleware('throttle:5,1,login:');
    Route::get('/register', [RegisterController::class, 'showForm'])->name('customer.register');
    Route::post('/register', [RegisterController::class, 'register']);

    Route::get('/forgot-password', [ForgotPasswordController::class, 'showLinkRequestForm'])->name('customer.password.request');
    Route::post('/forgot-password', [ForgotPasswordController::class, 'sendResetLinkEmail'])->middleware('throttle:5,1,forgot:')->name('customer.password.email');
    Route::get('/reset-password/{token}', [ResetPasswordController::class, 'showResetForm'])->name('customer.password.reset');
    Route::post('/reset-password', [ResetPasswordController::class, 'reset'])->name('customer.password.update');
});

Route::get('/email/verify', fn () => view('customer.auth.verify-email'))
    ->middleware('auth:customer')
    ->name('verification.notice');
Route::get('/email/verify/{id}/{hash}', [RegisterController::class, 'verifyEmail'])
    ->middleware(['auth:customer', 'signed', 'throttle:6,1'])
    ->name('verification.verify');
Route::post('/email/verification-notification', function (Request $request) {
    if ($request->user('customer')->hasVerifiedEmail()) {
        return redirect()->route('customer.login');
    }

    $request->user('customer')->sendEmailVerificationNotification();

    return back()->with('status', 'Verification link sent.');
})->middleware(['auth:customer', 'throttle:6,1'])->name('customer.verification.send');

Route::post('/logout', [LoginController::class, 'logout'])->name('customer.logout');

// Require email verification before allowing 2FA setup or recovery.
Route::middleware(['auth:customer', 'auth.session', 'verified'])->group(function () {
    Route::get('/two-factor/setup', [TwoFactorController::class, 'showSetup'])->name('customer.2fa.setup');
    Route::post('/two-factor/enable', [TwoFactorController::class, 'enable'])->middleware('throttle:6,1,2fa:')->name('customer.2fa.enable');
    Route::get('/two-factor/challenge', [TwoFactorController::class, 'showChallenge'])->name('customer.2fa.challenge');
    Route::post('/two-factor/verify', [TwoFactorController::class, 'verify'])->middleware('throttle:6,1,2fa:')->name('customer.2fa.verify');
    Route::get('/two-factor/reset', [TwoFactorResetController::class, 'showResetForm'])->name('customer.2fa.reset');
    Route::post('/two-factor/reset/send', [TwoFactorResetController::class, 'sendOtp'])->middleware('throttle:6,1,2fa:')->name('customer.2fa.reset.send');
    Route::get('/two-factor/reset/verify', [TwoFactorResetController::class, 'showVerifyForm'])->name('customer.2fa.reset.verify.form');
    Route::post('/two-factor/reset/verify', [TwoFactorResetController::class, 'verifyOtp'])->middleware('throttle:6,1,2fa:')->name('customer.2fa.reset.verify');
});

// Protect customer dashboard and booking actions behind verified 2FA sessions.
Route::middleware(['auth:customer', 'auth.session', 'customer.2fa.verified', TrackActiveSession::class])->group(function () {
    Route::get('/two-factor/recovery-codes', [AccountSecurityController::class, 'showCodes'])->name('customer.2fa.recovery.show');
    Route::post('/two-factor/recovery-codes', [AccountSecurityController::class, 'regenerate'])->middleware('throttle:6,1,security:')->name('customer.2fa.recovery.regenerate');
    Route::post('/profile/sessions/revoke', [AccountSecurityController::class, 'revoke'])->middleware('throttle:6,1,security:')->name('customer.sessions.revoke');
    Route::get('/', [DashboardController::class, 'index'])->name('customer.dashboard');
    Route::get('/map-data', [DashboardController::class, 'mapData'])->name('customer.dashboard.map');

    Route::prefix('bookings')->name('customer.bookings.')->group(function () {
        Route::get('/', [BookingController::class, 'index'])->name('index');
        Route::get('/create', [BookingController::class, 'create'])->name('create');
        Route::prefix('bulk')->name('bulk.')->controller(BulkBookingImportController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/template', 'template')->name('template');
            Route::post('/preview', 'preview')->block(30, 10)->name('preview');
            Route::post('/commit', 'commit')->block(30, 10)->name('commit');
        });
        Route::post('/{booking}/rating', [ShipmentRatingController::class, 'store'])->name('rating');
        Route::get('/{booking}', [BookingController::class, 'show'])->name('show');
        Route::get('/{booking}/label', [BookingController::class, 'downloadLabel'])->name('label');
        Route::post('/{booking}/claims', [ClaimController::class, 'store'])->name('claims.store');
        Route::post('/{booking}/customs', [CustomsDocumentController::class, 'store'])->name('customs.store');
        Route::get('/{booking}/customs/{document}', [CustomsDocumentController::class, 'customerDownload'])->name('customs.download');
        Route::delete('/{booking}', [BookingController::class, 'cancel'])->name('cancel');
    });

    Route::get('/photos/{photo}', [CargoPhotoController::class, 'stream'])->name('customer.photos.show');

    Route::prefix('tracking')->name('customer.tracking.')->group(function () {
        Route::get('/', [TrackingController::class, 'index'])->name('index');
        Route::get('/{booking}', [TrackingController::class, 'show'])->name('show');
        Route::get('/{booking}/live', [TrackingController::class, 'liveTelemetry'])->name('live');
    });

    Route::prefix('invoices')->name('customer.invoices.')->group(function () {
        Route::get('/', [InvoiceController::class, 'index'])->name('index');
        Route::get('/{invoice}', [InvoiceController::class, 'show'])->name('show');
        Route::get('/{invoice}/status', [InvoiceController::class, 'status'])->name('status');
        Route::get('/{invoice}/pdf', [InvoiceController::class, 'downloadPdf'])->name('pdf');
        Route::post('/{invoice}/pay', [InvoiceController::class, 'initPayment'])->name('pay');
    });

    Route::post('/onboarding/complete', [OnboardingController::class, 'complete'])->name('customer.onboarding.complete');

    Route::prefix('profile')->name('customer.profile.')->group(function () {
        Route::get('/', [ProfileController::class, 'show'])->name('show');
        Route::put('/', [ProfileController::class, 'update'])->name('update');
        Route::get('/export-data', [CustomerPrivacyController::class, 'export'])->name('export-data');
        Route::post('/anonymize', [CustomerPrivacyController::class, 'anonymize'])->middleware('throttle:6,1')->name('anonymize');
    });

    Route::prefix('notifications')->name('customer.notifications.')->group(function () {
        Route::get('/', [NotificationController::class, 'index'])->name('index');
        Route::post('/read-all', [NotificationController::class, 'markAllRead'])->name('read-all');
        Route::post('/{id}/read', [NotificationController::class, 'markRead'])->name('read');
        Route::put('/preferences', [NotificationController::class, 'updatePreferences'])->name('preferences');
    });
});
