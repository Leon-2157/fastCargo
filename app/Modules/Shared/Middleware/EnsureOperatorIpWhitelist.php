<?php

namespace App\Modules\Shared\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\IpUtils;
use Symfony\Component\HttpFoundation\Response;

// Restrict operator portal access to whitelisted VPN CIDR ranges managed in system settings.
class EnsureOperatorIpWhitelist
{
    public function handle(Request $request, Closure $next): Response
    {
        $this->assertAllowed($request);

        return $next($request);
    }

    public function assertAllowed(Request $request): void
    {
        // Skip IP filtering in local development or when delegated to Cloudflare Zero Trust.
        if ($this->appShouldBypassWhitelist()) {
            return;
        }

        $clientIp = $request->ip();
        $allowedRanges = $this->loadAllowedRanges();

        if (! empty($clientIp) && ! empty($allowedRanges) && IpUtils::checkIp($clientIp, $allowedRanges)) {
            return;
        }

        abort(403, __('Access denied: IP not in operator VPN whitelist.'));
    }

    private function appShouldBypassWhitelist(): bool
    {
        return app()->environment('local') || ! config('app.operator_ip_whitelist_enabled', true);
    }

    /**
     * @return array<int, string>
     */
    private function loadAllowedRanges(): array
    {
        // Cache CIDR ranges for 5 minutes to avoid querying the database on every request.
        $ranges = cache()->remember('operator_vpn_whitelist', 300, function (): array {
            $setting = DB::table('adm_system_settings')
                ->where('key', 'operator_vpn_whitelist')
                ->value('value');

            $decoded = $setting ? json_decode((string) $setting, true) : [];

            return is_array($decoded) ? $decoded : [];
        });

        return array_values(array_filter(
            $ranges,
            fn (mixed $range): bool => is_string($range) && trim($range) !== ''
        ));
    }
}
