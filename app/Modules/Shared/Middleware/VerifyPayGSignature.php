<?php

namespace App\Modules\Shared\Middleware;

use App\Modules\Shared\Services\PayGPaymentGatewayService;
use App\Modules\Shared\Services\SettingsMode;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class VerifyPayGSignature
{
    /**
     * Handle an incoming request and verify the HMAC-SHA256 signature from PayG microservice.
     */
    public function __construct(private readonly WebhookReplayGuard $replay) {}

    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(config('payg.enabled'), 403);

        $internalSecret = (string) config('app.internal_secret', '');
        $providedInternal = (string) $request->header('X-Internal-Secret', '');

        // 1. Check if authenticated via internal secret (e.g. internal tests / dispatchers)
        if ($internalSecret !== '' && hash_equals($internalSecret, $providedInternal)) {
            return $this->replay->handle($request, $next, 'payg');
        }

        $sharedSecret = PayGPaymentGatewayService::configuredSharedSecret();

        // 3. Check direct X-PayG-Secret header (zero-code MacroDroid Free integration)
        $providedPaygSecret = trim((string) $request->header('X-PayG-Secret', ''));
        if ($sharedSecret !== '' && $providedPaygSecret !== '' && hash_equals($sharedSecret, $providedPaygSecret)) {
            return $this->replay->handle($request, $next, 'payg');
        }

        if (SettingsMode::productionOverrides()) {
            $sharedSecret = trim((string) config('payg.secret', ''));
        }

        $signatureV2 = (string) $request->header('X-PayG-Signature-V2', '');
        if ($sharedSecret !== '' && $signatureV2 !== '') {
            $timestamp = (string) $request->header('X-Webhook-Timestamp', '');
            $nonce = (string) $request->header('X-Webhook-Nonce', '');
            $expected = 'sha256='.hash_hmac('sha256', $timestamp.'.'.$nonce.'.'.$request->getContent(), $sharedSecret);
            if ($timestamp === '' || $nonce === '' || ! hash_equals($expected, $signatureV2)) {
                return response()->json(['success' => false, 'message' => __('Unauthorized: Invalid PayG HMAC signature.')], 403);
            }

            return $this->replay->handle($request, $next, 'payg');
        }

        // 4. Check X-PayG-Signature HMAC-SHA256
        $signatureHeader = trim((string) $request->header('X-PayG-Signature', ''));
        if ($sharedSecret !== '' && $signatureHeader !== '') {
            $rawSignature = str_starts_with($signatureHeader, 'sha256=')
                ? substr($signatureHeader, 7)
                : $signatureHeader;

            $payload = $request->getContent();
            $expectedSignature = hash_hmac('sha256', $payload, $sharedSecret);

            if (! hash_equals(strtolower($expectedSignature), strtolower($rawSignature))) {
                return response()->json([
                    'success' => false,
                    'message' => __('Unauthorized: Invalid PayG HMAC signature.'),
                ], 403);
            }

            if ($request->hasHeader('X-Webhook-Timestamp') || $request->hasHeader('X-Webhook-Nonce')) {
                return response()->json(['success' => false, 'message' => __('Unauthorized: Signed webhook metadata is required.')], 403);
            }

            return $this->replay->handle($request, $next, 'payg');
        }

        if ($providedPaygSecret !== '') {
            return response()->json([
                'success' => false,
                'message' => __('Unauthorized: Invalid PayG secret header.'),
            ], 401);
        }

        return response()->json([
            'success' => false,
            'message' => __('Unauthorized: Missing PayG signature or secret header.'),
        ], 401);
    }
}
