<?php

namespace App\Modules\Shared\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ApplySecurityHeaders
{
    public const POLICY = "default-src 'self'; script-src 'self' 'unsafe-inline' 'unsafe-eval'; style-src 'self' 'unsafe-inline'; font-src 'self' data:; worker-src 'self' blob:; img-src 'self' data: blob: https://mt0.google.com https://mt1.google.com https://mt2.google.com https://mt3.google.com https://services.arcgisonline.com https://tile.openstreetmap.org; connect-src 'self' ws: wss: https://mt0.google.com https://mt1.google.com https://mt2.google.com https://mt3.google.com https://services.arcgisonline.com https://tile.openstreetmap.org https://router.project-osrm.org https://nominatim.openstreetmap.org https://geocode.arcgis.com https://photon.komoot.io https://api.open-meteo.com; object-src 'none'; base-uri 'self'; frame-ancestors 'none'";

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $isSignedPreference = $request->routeIs('landing.delivery-preference')
            || str_starts_with($request->path(), 'delivery-preference/');
        $headers = [
            'X-Frame-Options' => 'DENY',
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => $isSignedPreference
                ? 'no-referrer'
                : $response->headers->get('Referrer-Policy', 'strict-origin-when-cross-origin'),
            'Permissions-Policy' => 'camera=(self), geolocation=(self), microphone=()',
            'Content-Security-Policy' => self::POLICY,
        ];
        if ($isSignedPreference) {
            $headers['Cache-Control'] = 'no-store';
        }
        $response->headers->add($headers);

        if (app()->isLocal() && str_starts_with((string) $response->headers->get('Content-Type'), 'text/html')) {
            $webSocketOrigin = ($request->isSecure() ? 'wss://' : 'ws://').$request->getHttpHost();
            $reportPolicy = str_replace(
                ["script-src 'self' 'unsafe-inline' 'unsafe-eval'", "connect-src 'self' ws: wss:", "; frame-ancestors 'none'"],
                ["script-src 'self'", "connect-src 'self' ".$webSocketOrigin, ''],
                self::POLICY,
            );
            $response->headers->set(
                'Content-Security-Policy-Report-Only',
                $reportPolicy."; form-action 'self'; require-trusted-types-for 'script'"
            );
        }

        return $response;
    }
}
