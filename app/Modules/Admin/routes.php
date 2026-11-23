<?php

use App\Modules\Admin\Controllers\AdminHubController;
use App\Modules\Admin\Controllers\AdminMapController;
use App\Modules\Admin\Controllers\AuditTrailController;
use App\Modules\Admin\Controllers\Auth\LoginController;
use App\Modules\Admin\Controllers\Auth\TwoFactorController;
use App\Modules\Admin\Controllers\CorridorTariffController;
use App\Modules\Admin\Controllers\CustomerGovernanceController;
use App\Modules\Admin\Controllers\CustomsGovernanceController;
use App\Modules\Admin\Controllers\DashboardController;
use App\Modules\Admin\Controllers\FinanceController;
use App\Modules\Admin\Controllers\IncidentReviewController;
use App\Modules\Admin\Controllers\InvoiceAdminController;
use App\Modules\Admin\Controllers\OperatorInvitationController;
use App\Modules\Admin\Controllers\ReportExportController;
use App\Modules\Admin\Controllers\SystemHealthController;
use App\Modules\Admin\Controllers\SystemSettingsController;
use App\Modules\Admin\Controllers\UserManagementController;
use App\Modules\Admin\Controllers\WaGatewayController;
use App\Modules\Shared\Controllers\AccountSecurityController;
use App\Modules\Shared\Controllers\CargoPhotoController;
use App\Modules\Shared\Controllers\NotificationController;
use App\Modules\Shared\Controllers\SmartRerouteController;
use App\Modules\Shared\Controllers\TwoFactorResetController;
use App\Modules\Shared\Middleware\TrackActiveSession;
use Illuminate\Support\Facades\Route;

// Auth — direct redirect to /login
Route::middleware('guest:admin')->group(function () {
    Route::get('/', fn () => redirect()->route('admin.login'));
    Route::get('/login', [LoginController::class, 'showForm'])->name('admin.login');
    Route::post('/login', [LoginController::class, 'login'])->middleware('throttle:5,1,login:');
});

Route::post('/logout', [LoginController::class, 'logout'])->name('admin.logout');

Route::middleware(['auth:admin', 'auth.session'])->group(function () {
    Route::get('/two-factor/setup', [TwoFactorController::class, 'showSetup'])->name('admin.2fa.setup');
    Route::post('/two-factor/enable', [TwoFactorController::class, 'enable'])->middleware('throttle:6,1,2fa:')->name('admin.2fa.enable');
    Route::get('/two-factor/challenge', [TwoFactorController::class, 'showChallenge'])->name('admin.2fa.challenge');
    Route::post('/two-factor/verify', [TwoFactorController::class, 'verify'])->middleware('throttle:6,1,2fa:')->name('admin.2fa.verify');
    Route::get('/two-factor/reset', [TwoFactorResetController::class, 'showResetForm'])->name('admin.2fa.reset');
    Route::post('/two-factor/reset/send', [TwoFactorResetController::class, 'sendOtp'])->middleware('throttle:6,1,2fa:')->name('admin.2fa.reset.send');
    Route::get('/two-factor/reset/verify', [TwoFactorResetController::class, 'showVerifyForm'])->name('admin.2fa.reset.verify.form');
    Route::post('/two-factor/reset/verify', [TwoFactorResetController::class, 'verifyOtp'])->middleware('throttle:6,1,2fa:')->name('admin.2fa.reset.verify');
});

// Dashboard & Governance Modules — requires auth:admin + verified 2FA
Route::middleware(['auth:admin', 'auth.session', 'admin.2fa.verified', TrackActiveSession::class])->group(function () {
    Route::get('/two-factor/recovery-codes', [AccountSecurityController::class, 'showCodes'])->name('admin.2fa.recovery.show');
    Route::post('/two-factor/recovery-codes', [AccountSecurityController::class, 'regenerate'])->middleware('throttle:6,1,security:')->name('admin.2fa.recovery.regenerate');
    Route::post('/profile/sessions/revoke', [AccountSecurityController::class, 'revoke'])->middleware('throttle:6,1,security:')->name('admin.sessions.revoke');
    Route::get('/profile', [AccountSecurityController::class, 'profile'])->name('admin.profile.show');

    Route::prefix('system-health')->name('admin.health.')->group(function () {
        Route::get('/', [SystemHealthController::class, 'index'])->name('index');
        Route::get('/json', [SystemHealthController::class, 'json'])->name('json');
        Route::post('/jobs/retry-all', [SystemHealthController::class, 'retryAll'])->name('jobs.retry-all');
        Route::post('/jobs/flush', [SystemHealthController::class, 'flush'])->name('jobs.flush');
        Route::post('/jobs/{job}/retry', [SystemHealthController::class, 'retry'])->whereUuid('job')->name('jobs.retry');
    });

    Route::get('/dashboard', [DashboardController::class, 'index'])->name('admin.dashboard');
    Route::get('/dashboard/map-data', [DashboardController::class, 'mapData'])->name('admin.dashboard.map');

    Route::prefix('maps')->name('admin.maps.')->group(function () {
        Route::get('/routes', [AdminMapController::class, 'routes'])->name('routes');
        Route::get('/routes/data', [AdminMapController::class, 'routesData'])->name('routes.data');
        Route::get('/network', [AdminMapController::class, 'network'])->name('network');
        Route::get('/network/data', [AdminMapController::class, 'networkData'])->name('network.data');
    });

    Route::prefix('hubs')->name('admin.hubs.')->group(function () {
        Route::post('/{hub}/approve', [AdminHubController::class, 'approve'])->name('approve');
        Route::post('/{hub}/reject', [AdminHubController::class, 'reject'])->name('reject');
        Route::post('/{hub}/toggle', [AdminHubController::class, 'toggleActive'])->name('toggle');
    });

    Route::prefix('governance/{catalog}')->where(['catalog' => 'promos|articles|announcements'])->name('admin.governance.')
        ->controller(CustomerGovernanceController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'save')->name('store');
            Route::put('/{record}', 'save')->whereUuid('record')->name('update');
            Route::delete('/{record}', 'delete')->whereUuid('record')->name('destroy');
        });

    Route::prefix('customs')->name('admin.customs.')->controller(CustomsGovernanceController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/rules', 'saveRule')->name('rules.store');
        Route::put('/rules/{rule}', 'saveRule')->name('rules.update');
        Route::delete('/rules/{rule}', 'deleteRule')->name('rules.destroy');
        Route::post('/profiles', 'saveProfile')->name('profiles.store');
        Route::put('/profiles/{country}', 'saveProfile')->name('profiles.update');
        Route::delete('/profiles/{country}', 'deleteProfile')->name('profiles.destroy');
    });

    Route::prefix('corridors')->name('admin.corridors.')->group(function () {
        Route::get('/', [CorridorTariffController::class, 'index'])->name('index');
        Route::post('/', [CorridorTariffController::class, 'store'])->name('store');
        Route::put('/surcharges', [CorridorTariffController::class, 'updateSurcharges'])->name('surcharges.update');
        Route::put('/{route}', [CorridorTariffController::class, 'update'])->name('update');
        Route::post('/{route}/toggle', [CorridorTariffController::class, 'toggle'])->name('toggle');
    });
    Route::prefix('users')->name('admin.users.')->group(function () {
        Route::get('/', [UserManagementController::class, 'index'])->name('index');
        Route::get('/{user}', [UserManagementController::class, 'show'])->name('show');
        Route::post('/{user}/suspend', [UserManagementController::class, 'suspend'])->name('suspend');
        Route::post('/{user}/restore', [UserManagementController::class, 'restore'])->name('restore');
        Route::post('/{user}/block', [UserManagementController::class, 'block'])->name('block');
        Route::post('/{user}/reset-2fa', [UserManagementController::class, 'resetTwoFactor'])->name('reset-2fa');
    });

    Route::prefix('invitations')->name('admin.invitations.')->group(function () {
        Route::get('/', [OperatorInvitationController::class, 'index'])->name('index');
        Route::post('/', [OperatorInvitationController::class, 'store'])->name('store');
        Route::get('/{invitation}', [OperatorInvitationController::class, 'show'])->name('show');
        Route::post('/{invitation}/approve', [OperatorInvitationController::class, 'approve'])->name('approve');
        Route::post('/{invitation}/reject', [OperatorInvitationController::class, 'reject'])->name('reject');
        Route::post('/{invitation}/resend', [OperatorInvitationController::class, 'resend'])->name('resend');
    });

    Route::prefix('finance')->name('admin.finance.')->group(function () {
        Route::get('/', [FinanceController::class, 'index'])->name('index');
        Route::get('/payouts/export', [FinanceController::class, 'exportPayouts'])->name('payouts.export');
        Route::put('/payout-accounts/{profile}', [FinanceController::class, 'updatePayoutAccount'])->name('payouts.account');
        Route::post('/payouts/{payout}/disburse', [FinanceController::class, 'markPayoutDisbursed'])->name('payouts.disburse');
        Route::get('/escrow', [FinanceController::class, 'escrow'])->name('escrow');
        Route::post('/escrow/{escrow}/release', [FinanceController::class, 'releaseEscrow'])->name('escrow.release');
    });

    Route::prefix('invoices')->name('admin.invoices.')->group(function () {
        Route::get('/', [InvoiceAdminController::class, 'index'])->name('index');
        Route::get('/{invoice}', [InvoiceAdminController::class, 'show'])->name('show');
        Route::post('/{invoice}/mark-paid', [InvoiceAdminController::class, 'markPaid'])->name('markPaid');
    });

    Route::prefix('incidents')->name('admin.incidents.')->group(function () {
        Route::get('/', [IncidentReviewController::class, 'index'])->name('index');
        Route::get('/{incident}', [IncidentReviewController::class, 'show'])->name('show');
        Route::post('/{incident}/reroute', [SmartRerouteController::class, 'forIncident'])->name('reroute');
        Route::post('/{incident}/approve', [IncidentReviewController::class, 'approve'])->name('approve');
        Route::post('/{incident}/refund', [IncidentReviewController::class, 'approveRefund'])->name('refund');
        Route::post('/{incident}/demurrage', [IncidentReviewController::class, 'authorizeDemurrage'])->name('demurrage');
        Route::post('/{incident}/reject', [IncidentReviewController::class, 'reject'])->name('reject');
    });

    Route::prefix('reports')->name('admin.reports.')->group(function () {
        Route::get('/', [ReportExportController::class, 'index'])->name('index');
        Route::get('/export-pdf', [ReportExportController::class, 'exportPdf'])->name('export-pdf');
        Route::get('/export/{category}', [ReportExportController::class, 'export'])->name('export');
    });

    Route::prefix('audit')->name('admin.audit.')->group(function () {
        Route::get('/', [AuditTrailController::class, 'index'])->name('index');
    });

    Route::prefix('settings')->name('admin.settings.')->group(function () {
        Route::get('/', [SystemSettingsController::class, 'index'])->name('index');
        Route::put('/', [SystemSettingsController::class, 'update'])->name('update');
        Route::post('/payment/qr-preview', [SystemSettingsController::class, 'previewPaymentQr'])->name('payment.qr-preview');
        Route::post('/payment/webhook-test', [SystemSettingsController::class, 'testWebhookExtraction'])->name('payment.webhook-test');
        Route::post('/payment/reveal-secret', [SystemSettingsController::class, 'revealPaymentSecret'])->name('payment.reveal-secret');
        Route::post('/ai/switch', [SystemSettingsController::class, 'switchAiProvider'])->name('ai.switch');
        Route::post('/ai/test', [SystemSettingsController::class, 'testAiConnection'])->name('ai.test');
        Route::post('/ai/models', [SystemSettingsController::class, 'addAiModel'])->name('ai.models.add');
        Route::delete('/ai/models', [SystemSettingsController::class, 'deleteAiModel'])->name('ai.models.delete');
    });

    Route::prefix('wa-gateway')->name('admin.wa.')->group(function () {
        Route::get('/status', [WaGatewayController::class, 'status'])->name('status');
        Route::get('/qr', [WaGatewayController::class, 'getQr'])->name('qr');
        Route::post('/reset', [WaGatewayController::class, 'resetSession'])->name('reset');
    });

    Route::prefix('notifications')->name('admin.notifications.')->group(function () {
        Route::get('/', [NotificationController::class, 'index'])->name('index');
        Route::post('/read-all', [NotificationController::class, 'markAllRead'])->name('read-all');
        Route::post('/{id}/read', [NotificationController::class, 'markRead'])->name('read');
        Route::put('/preferences', [NotificationController::class, 'updatePreferences'])->name('preferences');
    });

    Route::get('/photos/{photo}', [CargoPhotoController::class, 'stream'])->name('admin.photos.show');
});
