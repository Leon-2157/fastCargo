<?php

namespace App\Modules\Shared\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

// Protect internal microservice endpoints from unauthorized public requests.
class VerifyInternalSecret
{
    public function handle(Request $request, Closure $next): Response
    {
        $secret = (string) config('app.internal_secret', '');
        $provided = (string) $request->header('X-Internal-Secret', '');

        if ($secret === '' || ! hash_equals($secret, $provided)) {
            abort(403, __('Forbidden: Invalid internal secret.'));
        }

        return $next($request);
    }
}
