<?php

use App\Modules\Customer\Controllers\Auth\ForgotPasswordController;
use App\Modules\Customer\Controllers\Auth\LoginController;
use App\Modules\Customer\Controllers\Auth\RegisterController;
use App\Modules\Customer\Controllers\Auth\ResetPasswordController;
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
use App\Modules\Shared\Controllers\CargoPhotoController;
use App\Modules\Shared\Controllers\CustomsDocumentController;
use App\Modules\Shared\Controllers\NotificationController;
use App\Modules\Shared\Models\KnowledgeArticle;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// Public authentication and password recovery routes for unauthenticated customers.
Route::middleware('guest:customer')->group(function () {
    Route::get('/login', [LoginController::class, 'showForm'])->name('customer.login');
    Route::post('/login', [LoginController::class, 'login'])->middleware('throttle:20,1,login:');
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
    ->middleware(['signed', 'throttle:6,1'])
    ->name('verification.verify');
Route::post('/email/verification-notification', function (Request $request) {
    if ($request->user('customer')->hasVerifiedEmail()) {
        return redirect()->route('customer.dashboard');
    }

    $request->user('customer')->sendEmailVerificationNotification();

    return back()->with('status', __('Verification link sent.'));
})->middleware(['auth:customer', 'throttle:6,1'])->name('customer.verification.send');

Route::post('/logout', [LoginController::class, 'logout'])->name('customer.logout');

Route::middleware(['auth:customer', 'auth.session', 'verified'])->group(function () {
    Route::get('/', [DashboardController::class, 'index'])->name('customer.dashboard');
    Route::get('/map-data', [DashboardController::class, 'mapData'])->name('customer.dashboard.map');
    Route::get('/guides', fn () => view('customer.guides.index', [
        'role' => 'customer',
        'articles' => KnowledgeArticle::where('is_published', true)->where('locale', app()->getLocale())
            ->orderBy('category')->orderBy('title')->paginate(12),
    ]))->name('customer.guides.index');

    Route::prefix('bookings')->name('customer.bookings.')->group(function () {
        Route::get('/', [BookingController::class, 'index'])->name('index');
        Route::get('/create', [BookingController::class, 'create'])->name('create');
        Route::prefix('bulk')->name('bulk.')->controller(BulkBookingImportController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/template', 'template')->name('template');
            Route::post('/preview', 'preview')->block(30, 10)->name('preview');
            Route::delete('/preview', 'clearPreview')->name('preview.clear');
            Route::post('/commit', 'commit')->block(30, 10)->name('commit');
        });
        Route::post('/{booking}/rating', [ShipmentRatingController::class, 'store'])->name('rating');
        Route::put('/{booking}/delivery-preference', [BookingController::class, 'updateDeliveryPreference'])->name('delivery-preference.update');
        Route::get('/{booking}', [BookingController::class, 'show'])->name('show');
        Route::post('/{booking}/ready-for-pickup', [BookingController::class, 'readyForPickup'])->name('ready-for-pickup');
        Route::get('/{booking}/label', [BookingController::class, 'downloadLabel'])->name('label');
        Route::get('/{booking}/epod/signature', [BookingController::class, 'epodSignature'])->name('epod.signature');
        Route::post('/{booking}/claims', [ClaimController::class, 'store'])->name('claims.store');
        Route::post('/{booking}/customs', [CustomsDocumentController::class, 'store'])->name('customs.store');
        Route::get('/{booking}/customs/{document}', [CustomsDocumentController::class, 'customerDownload'])->name('customs.download');
        Route::delete('/{booking}/customs/{document}', [BookingController::class, 'deleteCustomsDocument'])->name('customs.destroy');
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
        Route::put('/password', [ProfileController::class, 'updatePassword'])->middleware('throttle:6,1')->name('password');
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
