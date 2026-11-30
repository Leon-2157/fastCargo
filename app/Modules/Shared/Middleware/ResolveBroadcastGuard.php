<?php

namespace App\Modules\Shared\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ResolveBroadcastGuard
{
    public function handle(Request $request, Closure $next): Response
    {
        $host = $request->getHost();
        $guards = match (true) {
            str_starts_with($host, 'admin.') => ['admin', 'web'],
            str_starts_with($host, 'operator.') => ['operator', 'web'],
            default => ['customer', 'web'],
        };

        foreach ($guards as $guard) {
            if (auth($guard)->check()) {
                auth()->shouldUse($guard);
                break;
            }
        }

        return $next($request);
    }
}
