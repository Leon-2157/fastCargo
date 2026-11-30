<?php

use App\Modules\Shared\Controllers\PayGWebhookController;
use App\Modules\Shared\Controllers\WaGatewayWebhookController;
use Illuminate\Support\Facades\Route;

// Each endpoint is verified with its own secret header or signature.
Route::post('/payg/webhook', [PayGWebhookController::class, 'handle'])
    ->middleware('api.payg.webhook');

Route::middleware('api.wa.webhook')->group(function (): void {
    Route::post('/wag/status', [WaGatewayWebhookController::class, 'handle']);
    Route::post('/wag/webhook', [WaGatewayWebhookController::class, 'handleIncoming']);
});
