<?php

namespace App\Modules\Shared\Middleware;

use Closure;
use DateTimeImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

class WebhookReplayGuard
{
    public function handle(Request $request, Closure $next, string $provider): Response
    {
        $timestamp = $request->header('X-Webhook-Timestamp', $provider === 'payg' ? $request->header('X-PayG-Timestamp') : null);
        $nonce = $request->header('X-Webhook-Nonce');
        if ($timestamp === null && $nonce === null) {
            return $next($request);
        }

        $timestamp = $this->parse((string) $timestamp);
        if ($timestamp === null || abs(now()->timestamp - $timestamp) > 300) {
            return response()->json(['status' => 'error', 'message' => __('Webhook timestamp is invalid or expired.')], 403);
        }

        $nonce ??= $request->header('Idempotency-Key') ?: hash('sha256', $request->getContent());
        if (! preg_match('/^[A-Za-z0-9_.:-]{1,160}$/D', $nonce)) {
            return response()->json(['status' => 'error', 'message' => __('Webhook nonce is invalid.')], 400);
        }

        $key = 'webhook_nonce:'.$provider.':'.hash('sha256', $nonce);
        if (Cache::has($key)) {
            return response()->json(['status' => 'duplicate']);
        }

        $lock = Cache::lock($key.':processing', 90);
        if (! $lock->get()) {
            return response()->json(['status' => 'processing'], 409);
        }

        try {
            if (Cache::has($key)) {
                return response()->json(['status' => 'duplicate']);
            }

            $response = $next($request);
            if ($response->isSuccessful()) {
                Cache::put($key, true, 601);
            }

            return $response;
        } finally {
            $lock->release();
        }
    }

    private function parse(string $value): ?int
    {
        if (preg_match('/^\d{1,11}$/D', $value)) {
            return (int) $value;
        }

        $iso = DateTimeImmutable::createFromFormat(DATE_RFC3339, $value);
        $errors = DateTimeImmutable::getLastErrors();

        return $iso && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0)) ? $iso->getTimestamp() : null;
    }
}
