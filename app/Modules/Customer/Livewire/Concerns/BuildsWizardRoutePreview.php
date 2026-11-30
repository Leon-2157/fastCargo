<?php

namespace App\Modules\Customer\Livewire\Concerns;

use App\Modules\Shared\Models\Port;
use App\Modules\Shared\Services\CountryDirectoryService;
use App\Modules\Shared\Services\Maps\RouteGeometryService;
use Throwable;

trait BuildsWizardRoutePreview
{
    protected ?array $memoizedPreviewPayload = null;

    /**
     * Build coordinates and multi-leg segments for map route preview.
     *
     * @return array<string, mixed>
     */
    public function buildPreviewPayload(): array
    {
        if ($this->memoizedPreviewPayload !== null) {
            return $this->memoizedPreviewPayload;
        }

        $points = [];
        if ($this->originLat !== null && $this->originLng !== null) {
            $points[] = ['lat' => $this->originLat, 'lng' => $this->originLng, 'label' => __('Pickup Pin'), 'color' => '#15803d', 'kind' => 'origin'];
        }
        if ($this->destinationLat !== null && $this->destinationLng !== null) {
            $points[] = ['lat' => $this->destinationLat, 'lng' => $this->destinationLng, 'label' => __('Delivery Pin'), 'color' => '#b91c1c', 'kind' => 'dest'];
        }

        $segments = [];
        $ids = collect($this->plannedLegs)->pluck('from_hub_id')->merge(array_column($this->plannedLegs, 'to_hub_id'))
            ->push($this->originPortId, $this->destinationPortId)->filter()->unique();
        $hubCache = $ids->isEmpty() ? collect() : Port::whereKey($ids->values()->all())->get()->keyBy('id');
        $labels = $hubCache->map(fn (Port $hub) => app(CountryDirectoryService::class)->formatHubLabel($hub));

        $geomService = app(RouteGeometryService::class);
        foreach ($this->plannedLegs as $leg) {
            $fromId = $leg['from_hub_id'] ?? null;
            $toId = $leg['to_hub_id'] ?? null;
            if (! $fromId || ! $toId) {
                continue;
            }
            $fromHub = $hubCache->get($fromId);
            $toHub = $hubCache->get($toId);
            if (! $fromHub || ! $toHub) {
                continue;
            }

            if ($leg['leg_type'] === 'FIRST_MILE') {
                [$fLat, $fLng, $tLat, $tLng, $mode] = [(float) $this->originLat, (float) $this->originLng, (float) $fromHub->latitude, (float) $fromHub->longitude, 'TRUCK'];
            } elseif ($leg['leg_type'] === 'LAST_MILE') {
                [$fLat, $fLng, $tLat, $tLng, $mode] = [(float) $toHub->latitude, (float) $toHub->longitude, (float) $this->destinationLat, (float) $this->destinationLng, 'TRUCK'];
            } else {
                [$fLat, $fLng, $tLat, $tLng, $mode] = [(float) $fromHub->latitude, (float) $fromHub->longitude, (float) $toHub->latitude, (float) $toHub->longitude, (string) $leg['transport_mode']];
            }
            $coords = [[$fLng, $fLat], [$tLng, $tLat]];
            try {
                $coords = $geomService->resolveSegment($mode, $fLat, $fLng, $tLat, $tLng)['coordinates'];
            } catch (Throwable) {
            }
            $segments[] = ['from' => [$fLat, $fLng], 'to' => [$tLat, $tLng], 'mode' => $mode, 'coordinates' => $coords];

            $points[] = ['lat' => (float) $fromHub->latitude, 'lng' => (float) $fromHub->longitude, 'label' => $labels[$fromId], 'color' => '#1d4ed8', 'kind' => 'hub'];
            $points[] = ['lat' => (float) $toHub->latitude, 'lng' => (float) $toHub->longitude, 'label' => $labels[$toId], 'color' => '#1d4ed8', 'kind' => 'hub'];
        }

        return $this->memoizedPreviewPayload = [
            'originLat' => $this->originLat,
            'originLng' => $this->originLng,
            'destLat' => $this->destinationLat,
            'destLng' => $this->destinationLng,
            'hubLabels' => $labels->all(),
            'points' => $points,
            'segments' => $segments,
        ];
    }

    protected function dispatchPreviewUpdate(): void
    {
        $this->dispatch('wizard-route-preview-updated', $this->buildPreviewPayload());
    }
}
