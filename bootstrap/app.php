<?php

use App\Modules\Shared\Middleware\ApplySecurityHeaders;
use App\Modules\Shared\Middleware\EnsureOperatorIpWhitelist;
use App\Modules\Shared\Middleware\EnsureOperatorScope;
use App\Modules\Shared\Middleware\ResolvePortalSessionCookie;
use App\Modules\Shared\Middleware\SetApplicationLocale;
use App\Modules\Shared\Middleware\VerifyInternalSecret;
use App\Modules\Shared\Middleware\VerifyPayGSignature;
use App\Modules\Shared\Middleware\VerifyWaWebhookSecret;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Spatie\Permission\Middleware\PermissionMiddleware;
use Spatie\Permission\Middleware\RoleMiddleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__.'/../routes/api.php',
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        then: static function (): void {
            Route::get('/up', static fn () => response()->json(['status' => 'ok']))->name('health.public');
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(ApplySecurityHeaders::class);
        $middleware->preventRequestsDuringMaintenance(except: ['up']);
        // Middleware aliases untuk route groups
        $middleware->alias([
            'operator.vpn' => EnsureOperatorIpWhitelist::class,
            'operator.scope' => EnsureOperatorScope::class,
            'api.internal.secret' => VerifyInternalSecret::class,
            'api.wa.webhook' => VerifyWaWebhookSecret::class,
            'api.payg.webhook' => VerifyPayGSignature::class,
            'role' => RoleMiddleware::class,
            'permission' => PermissionMiddleware::class,
        ]);

        // Isolate session cookie per portal host before StartSession runs (works under config:cache and PHPUnit).
        $middleware->prependToGroup('web', ResolvePortalSessionCookie::class);
        $middleware->prependToPriorityList(StartSession::class, ResolvePortalSessionCookie::class);
        $middleware->appendToGroup('web', SetApplicationLocale::class);

        $middleware->validateCsrfTokens(except: [
            'api/internal/*',
            'api/webhooks/*',
        ]);

        $middleware->redirectGuestsTo(function (Request $request): string {
            $host = $request->getHost();

            if ($host === config('app.domains.admin', 'admin.fastcargo.local') || str_starts_with($host, 'admin.')) {
                return route('admin.login');
            }

            if ($host === config('app.domains.operator', 'operator.fastcargo.local') || str_starts_with($host, 'operator.')) {
                return route('operator.login');
            }

            if ($host === config('app.domains.customer', 'customer.fastcargo.local') || str_starts_with($host, 'customer.')) {
                return route('customer.login');
            }

            return config('app.portal_urls.customer', 'http://customer.fastcargo.local:8080').'/login';
        });

        $middleware->redirectUsersTo(function (Request $request): string {
            $host = $request->getHost();

            if ($host === config('app.domains.admin', 'admin.fastcargo.local') || str_starts_with($host, 'admin.')) {
                return route('admin.dashboard');
            }

            if ($host === config('app.domains.operator', 'operator.fastcargo.local') || str_starts_with($host, 'operator.')) {
                $opUser = $request->user('operator');
                if ($opUser?->operatorProfile?->isCountryOperator()) {
                    return route('operator.country.dashboard');
                }

                return route('operator.dashboard');
            }

            return route('customer.dashboard');
        });
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->render(function (Throwable $error, Request $request) {
            if (! $request->is('api/*') || $request->is('api/internal/*')) {
                return null;
            }
            if ($error instanceof Illuminate\Validation\ValidationException) {
                return response()->json(['message' => $error->getMessage(), 'errors' => $error->errors()], 422);
            }
            if ($error instanceof Illuminate\Auth\AuthenticationException) {
                return response()->json(['message' => 'Unauthenticated.'], 401);
            }
            $http = $error instanceof Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
            $status = $http ? $error->getStatusCode() : 500;
            $message = match (true) {
                $status >= 500 => 'Server error.',
                $status === 404 => 'Resource not found.',
                default => $error->getMessage() ?: 'Request rejected.',
            };

            return response()->json(['message' => $message], $status, $http ? $error->getHeaders() : []);
        });
        $exceptions->dontFlash(['code', 'secret', 'payout_account']);
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
