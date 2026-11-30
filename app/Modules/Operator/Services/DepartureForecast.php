<?php

namespace App\Modules\Operator\Services;

use App\Modules\Shared\Models\OpsManifest;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class DepartureForecast
{
    public function forManifest(OpsManifest $manifest): ?array
    {
        if (! in_array($manifest->status, [...OpsManifest::LOADING_STATUSES, OpsManifest::STATUS_LOCKED_SEALED], true)) {
            return null;
        }

        $departure = $manifest->plannedDeparture();
        if (! $departure) {
            return $this->unavailable('no_schedule');
        }
        if ($departure->isPast() || $departure->gt(now()->addDays(5))) {
            return $this->unavailable('outside_window');
        }

        $hub = $manifest->originPort;
        if (! is_numeric($hub?->latitude) || ! is_numeric($hub?->longitude)
            || abs((float) $hub->latitude) > 90 || abs((float) $hub->longitude) > 180) {
            return $this->unavailable('no_coordinates');
        }
        $key = config('services.openweather.key');
        if (! $key) {
            return $this->unavailable('no_provider');
        }

        $cacheKey = "forecast:v2:{$hub->latitude}:{$hub->longitude}";
        $forecast = Cache::remember($cacheKey, now()->addMinutes(10), function () use ($hub, $key): array {
            try {
                $response = Http::timeout(3)->acceptJson()->get('https://api.openweathermap.org/data/2.5/forecast', [
                    'lat' => $hub->latitude, 'lon' => $hub->longitude, 'appid' => $key, 'units' => 'metric',
                ]);
                if (! $response->successful()) {
                    return ['slots' => [], 'reason' => 'provider_failed'];
                }
                $slots = $response->json('list');

                return [
                    'slots' => is_array($slots) ? $slots : [],
                    'fetched_at' => now()->toIso8601String(),
                    'reason' => 'no_slot',
                ];
            } catch (ConnectionException) {
                return ['slots' => [], 'reason' => 'provider_failed'];
            }
        });

        $slot = collect($forecast['slots'])->filter(fn ($row) => is_array($row) && is_numeric($row['dt'] ?? null)
            && is_string(data_get($row, 'weather.0.description')) && filled(data_get($row, 'weather.0.description'))
            && abs($row['dt'] - $departure->timestamp) <= 90 * 60)
            ->sortBy(fn ($row) => [abs($row['dt'] - $departure->timestamp), $row['dt']])->first();
        if (! $slot) {
            return $this->unavailable($forecast['reason']);
        }

        return [
            'available' => true,
            'source' => 'OpenWeather',
            'time' => Carbon::createFromTimestampUTC((int) $slot['dt']),
            'fetched_at' => $forecast['fetched_at'],
            'condition' => $slot['weather'][0]['description'],
            'category' => match (data_get($slot, 'weather.0.main')) {
                'Clear' => 'clear',
                'Clouds', 'Mist', 'Fog', 'Haze' => 'cloud',
                'Rain', 'Thunderstorm', 'Drizzle', 'Snow' => 'precipitation',
                default => 'other',
            },
            'wind' => data_get($slot, 'wind.speed'),
            'rain_probability' => is_numeric($slot['pop'] ?? null) ? round(100 * $slot['pop']) : null,
        ];
    }

    private function unavailable(string $reason): array
    {
        return ['available' => false, 'source' => 'OpenWeather', 'reason' => $reason];
    }
}
