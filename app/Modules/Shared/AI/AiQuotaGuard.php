<?php

namespace App\Modules\Shared\AI;

use App\Modules\Shared\Models\AdmSystemSetting;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;

class AiQuotaGuard
{
    public const SETTINGS = [
        'ai_rate_limit_per_min' => 15,
        'ai_quota_customer_daily' => 60,
        'ai_quota_operator_daily' => 120,
    ];

    public function allow(string $scope, string $identity): bool
    {
        if ($scope === 'admin') {
            return true;
        }
        if (! in_array($scope, ['customer', 'operator', 'whatsapp'], true)) {
            return false;
        }

        $limits = $this->limits();
        $dayLimit = $limits[$scope === 'operator' ? 'ai_quota_operator_daily' : 'ai_quota_customer_daily'];
        $now = now();
        $key = 'ai_quota:'.$scope.':'.hash_hmac('sha256', $identity, (string) config('app.key'));
        $minute = $key.':minute:'.intdiv($now->timestamp, 60);
        $day = $key.':day:'.$now->toDateString();

        try {
            return Cache::lock($key, 5)->block(2, function () use ($limits, $dayLimit, $minute, $day, $now): bool {
                $perMinute = (int) Cache::get($minute, 0);
                $perDay = (int) Cache::get($day, 0);
                if ($perMinute >= $limits['ai_rate_limit_per_min'] || $perDay >= $dayLimit) {
                    return false;
                }

                Cache::put($minute, $perMinute + 1, 120);
                Cache::put($day, $perDay + 1, $now->copy()->addDay()->startOfDay()->addMinute());

                return true;
            });
        } catch (LockTimeoutException) {
            return false;
        }
    }

    public function record(int $latencyMs, bool $success): void
    {
        try {
            Cache::lock('ai_metrics:lock', 5)->block(2, function () use ($latencyMs, $success): void {
                $metrics = $this->metrics();
                $metrics['calls'] = ($metrics['calls'] ?? 0) + 1;
                $metrics['failures'] = ($metrics['failures'] ?? 0) + (int) ! $success;
                $metrics['total_latency_ms'] = ($metrics['total_latency_ms'] ?? 0) + $latencyMs;
                $metrics['average_latency_ms'] = (int) round($metrics['total_latency_ms'] / $metrics['calls']);
                $metrics['last_latency_ms'] = $latencyMs;
                $metrics['last_success'] = $success;
                $metrics['observed_at'] = now()->toIso8601String();
                Cache::put('ai_metrics:today', $metrics, now()->addDay()->startOfDay());
            });
        } catch (\Throwable $error) {
            report($error);
        }
    }

    public function metrics(): array
    {
        return Cache::get('ai_metrics:today', []);
    }

    public function limits(): array
    {
        return Cache::remember('ai_quota:settings', 60, function (): array {
            $stored = AdmSystemSetting::whereIn('key', array_keys(self::SETTINGS))->pluck('value', 'key');

            return collect(self::SETTINGS)->map(fn (int $fallback, string $key): int => max(1, (int) ($stored[$key] ?? $fallback)))->all();
        });
    }
}
