<?php

namespace App\Modules\Shared\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

// Authenticate internal WhatsApp Gateway webhook calls via shared or internal secrets.
class VerifyWaWebhookSecret
{
    public function __construct(private readonly WebhookReplayGuard $replay) {}

    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(config('wagateway.enabled'), 403);

        $internalSecret = (string) config('app.internal_secret', '');
        $gatewaySecret = (string) config('wagateway.secret', '');

        $providedInternal = (string) $request->header('X-Internal-Secret', '');
        $providedGateway = (string) $request->header('X-Gateway-Secret', '');

        $validInternal = $internalSecret !== '' && hash_equals($internalSecret, $providedInternal);
        $validGateway = $gatewaySecret !== '' && hash_equals($gatewaySecret, $providedGateway);

        if (! $validInternal && ! $validGateway) {
            abort(403, __('Forbidden: Invalid webhook secret.'));
        }

        return $this->replay->handle($request, $next, 'wag');
    }
}
