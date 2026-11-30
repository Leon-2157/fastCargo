<?php

namespace App\Modules\Shared\Services;

use App\Modules\Shared\AI\AiManager;
use App\Modules\Shared\AI\AiQuotaGuard;
use App\Modules\Shared\WhatsApp\WaGatewayClient;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Redis;
use Throwable;

class SystemHealthService
{
    public const SCHEDULER_KEY = 'system_health:scheduler';

    public const WORKER_KEY = 'system_health:worker';

    public function __construct(private readonly AiQuotaGuard $quota) {}

    public function status(): array
    {
        $checks = [
            'mysql' => $this->measure(fn () => DB::selectOne('SELECT 1') ? 'UP' : 'DOWN'),
            'redis' => $this->measure(fn () => Redis::connection()->ping() === false ? 'DOWN' : 'UP'),
            'queue_worker' => $this->measure(function (): array {
                $depth = Queue::size();
                $failed = DB::table(config('queue.failed.table', 'failed_jobs'))->count();
                $status = $this->heartbeat(self::WORKER_KEY);
                if ($status === 'UP' && ($depth > 100 || $failed > 0)) {
                    $status = 'DEGRADED';
                }

                return ['status' => $status, 'depth' => $depth, 'failed' => $failed];
            }),
            'scheduler' => $this->measure(fn () => $this->heartbeat(self::SCHEDULER_KEY)),
            'soketi' => $this->measure(fn () => $this->probe(
                config('broadcasting.connections.pusher.options.scheme', 'http').'://'
                .config('broadcasting.connections.pusher.options.host', 'soketi').':'
                .config('broadcasting.connections.pusher.options.port', 6001).'/ready'
            )),
            'payg' => $this->measure(fn () => $this->probe(rtrim(config('payg.service_url'), '/').'/health')),
            'wag' => $this->measure(function (): array {
                $gateway = app(WaGatewayClient::class)->status();

                return ['status' => $gateway['connected'] ? 'UP' : ($gateway['reachable'] ? 'DEGRADED' : 'DOWN'),
                    'reachable' => $gateway['reachable'], 'connected' => $gateway['connected']];
            }),
            'ai' => $this->measure(function (): array {
                $metrics = $this->quota->metrics();
                $status = isset($metrics['last_success']) && $metrics['last_success'] ? 'UP' : 'DEGRADED';

                return [
                    'status' => $status,
                    'latency_ms' => $metrics['last_latency_ms'] ?? null,
                    'metrics' => $metrics,
                    'configured' => AiManager::providerIsConfigured(AiManager::activeProviderKey()),
                ];
            }),
        ];

        return ['checked_at' => now()->toIso8601String(), 'checks' => $checks];
    }

    private function measure(callable $check): array
    {
        $start = hrtime(true);
        try {
            $result = $check();
            $detail = is_array($result) ? $result : ['status' => $result];
        } catch (Throwable) {
            $detail = ['status' => 'DOWN'];
        }

        return $detail + ['latency_ms' => (int) round((hrtime(true) - $start) / 1e6)];
    }

    private function heartbeat(string $key): string
    {
        $last = (int) Cache::get($key, 0);
        $age = now()->timestamp - $last;

        return $age <= 120 ? 'UP' : ($age <= 300 ? 'DEGRADED' : 'DOWN');
    }

    private function probe(string $url): string
    {
        $response = Http::connectTimeout(1)->timeout(2)->get($url);

        return $response->successful() ? 'UP' : 'DOWN';
    }
}
