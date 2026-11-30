<?php

namespace App\Modules\Shared\Services\Maps;

use App\Modules\Shared\Models\OpsOperatorProfile;
use App\Modules\Shared\Models\Port;
use Illuminate\Support\Collection;

class MapMarkerFormatter
{
    /**
     * @return array{id: string, city: ?string, lat: float, lng: float}|null
     */
    public function formatPortPoint(?Port $port): ?array
    {
        if (! $port) {
            return null;
        }

        return [
            'id' => $port->id,
            'city' => $port->city,
            'lat' => (float) $port->latitude,
            'lng' => (float) $port->longitude,
        ];
    }

    /**
     * @param  Collection<int, OpsOperatorProfile>  $operators
     * @return array{0: list<array<string, mixed>>, 1: int}
     */
    public function formatOperatorMarkers(Collection $operators, bool $includeAdminUrl = true): array
    {
        $rawItems = [];
        $unmapped = 0;

        foreach ($operators as $operator) {
            if (! $operator->hub) {
                $unmapped++;

                continue;
            }

            $rawItems[] = [
                'id' => $operator->id,
                'kind' => 'ops',
                'marker_type' => $operator->is_on_duty ? 'ops_active' : 'ops_off',
                'title' => $operator->user?->name ?? $operator->employee_id,
                'subtitle' => $operator->employee_id.' · '.$operator->hub->name,
                'status' => $operator->is_on_duty ? 'ON_DUTY' : 'OFF_DUTY',
                'meta' => $operator->country_code.' · KPI '.number_format((float) $operator->kpi_rating, 2),
                'location_source' => __('Assigned Hub (:hub)', ['hub' => $operator->hub->id]),
                'country_code' => strtoupper((string) $operator->country_code),
                'lat' => (float) $operator->hub->latitude,
                'lng' => (float) $operator->hub->longitude,
                'origin' => null,
                'destination' => null,
                'detail_url' => $includeAdminUrl ? route('admin.users.show', ['user' => $operator->user_id], false) : null,
                'detail_label' => __('View Officer'),
            ];
        }

        return [$this->applyOverlapOffsets($rawItems), $unmapped];
    }

    /**
     * @param  Collection<int, Port>  $hubs
     * @return list<array<string, mixed>>
     */
    public function formatHubMarkers(Collection $hubs): array
    {
        $items = [];

        foreach ($hubs as $hub) {
            $markerType = match (true) {
                $hub->approval_status === Port::APPROVAL_PENDING => 'pending_hub',
                ! $hub->is_active => 'inactive_hub',
                $hub->hub_tier === Port::TIER_GATEWAY => 'gateway_hub',
                $hub->hub_tier === Port::TIER_PROVINCIAL_HUB => 'provincial_hub',
                default => 'local_hub',
            };

            $items[] = [
                'id' => 'hub_'.$hub->id,
                'hub_id' => $hub->id,
                'kind' => 'hub',
                'marker_type' => $markerType,
                'title' => '['.$hub->id.'] '.$hub->name,
                'subtitle' => $hub->city.', '.$hub->country_code.' · '.__(str_replace('_', ' ', (string) $hub->hub_tier)),
                'status' => $hub->approval_status === Port::APPROVAL_PENDING
                    ? 'PENDING_APPROVAL'
                    : ($hub->is_active ? 'ACTIVE' : 'INACTIVE'),
                'meta' => __('Radius :km km · :tier', [
                    'km' => number_format((float) $hub->service_radius_km, 0),
                    'tier' => __(str_replace('_', ' ', (string) $hub->hub_tier)),
                ]),
                'country_code' => strtoupper((string) $hub->country_code),
                'radius_km' => (float) $hub->service_radius_km,
                'lat' => (float) $hub->latitude,
                'lng' => (float) $hub->longitude,
                'origin' => null,
                'destination' => null,
                'detail_url' => null,
                'detail_label' => null,
            ];
        }

        return $items;
    }

    /**
     * Spread markers sharing exact coordinates cleanly around a small radius so each pin stays clickable.
     *
     * @param  list<array<string, mixed>>  $items
     * @return list<array<string, mixed>>
     */
    public function applyOverlapOffsets(array $items): array
    {
        $buckets = [];
        foreach ($items as $index => $item) {
            // Preserve true live GPS telemetry coordinates without overlap jitter.
            if (in_array($item['location_source'] ?? null, ['Live GPS Telemetry', __('Live GPS Telemetry')], true)) {
                continue;
            }
            $key = sprintf('%.4f,%.4f', $item['lat'], $item['lng']);
            $buckets[$key][] = $index;
        }

        foreach ($buckets as $indices) {
            $count = count($indices);
            if ($count <= 1) {
                continue;
            }

            $radius = 0.045;
            foreach ($indices as $position => $itemIndex) {
                $angle = (2 * M_PI * $position) / $count;
                $items[$itemIndex]['lat'] = round($items[$itemIndex]['lat'] + ($radius * sin($angle)), 6);
                $items[$itemIndex]['lng'] = round($items[$itemIndex]['lng'] + ($radius * cos($angle)), 6);
            }
        }

        return $items;
    }
}
