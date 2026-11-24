<?php

namespace App\Modules\Customer\Livewire\Concerns;

use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\Port;
use App\Modules\Shared\Services\Maps\RouteGeometryService;
use App\Modules\Shared\Services\RoutingEngineService;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

trait HandlesRouteGeocoding
{
    public function setOriginCoordinates(float $lat, float $lng, string $address = '', ?string $countryCode = null): bool
    {
        $this->assignPinCoordinates('origin', $lat, $lng, $address, $countryCode);

        return true;
    }

    public function setDestinationCoordinates(float $lat, float $lng, string $address = '', ?string $countryCode = null): bool
    {
        $this->assignPinCoordinates('destination', $lat, $lng, $address, $countryCode);

        return true;
    }

    public function updatedOriginPortId(): void
    {
        $this->syncPortCoordinates('origin');
        $this->resetRouteSelection();
    }

    public function updatedDestinationPortId(): void
    {
        $this->syncPortCoordinates('destination');
        $this->resetRouteSelection();
    }

    public function updatedServiceTier(): void
    {
        $this->resetErrorBag('serviceTier');
        $this->recalculateSummary();
        $this->dispatchPreviewUpdate();
    }

    public function switchToRegularTier(): void
    {
        $this->serviceTier = OpsCargoBooking::SERVICE_TIER_REGULAR;
        $this->recalculateSummary();
        $this->dispatchPreviewUpdate();
        $this->resetErrorBag(['serviceTier', 'totalWeightKg']);
    }

    /**
     * Enforce that both Origin and Destination hubs are approved, active, and serviceable (PJH or ON fallback).
     */
    protected function validateActiveHubSelection(): void
    {
        $activePortIds = Port::serviceable()->pluck('id')->all();

        if ($activePortIds === []) {
            throw ValidationException::withMessages([
                'originPortId' => 'Both Origin and Destination hubs must have active operational coverage before a booking can be placed.',
            ]);
        }

        $this->validate([
            'originPortId' => ['required', 'string', Rule::in($activePortIds)],
            'destinationPortId' => ['required', 'string', Rule::in($activePortIds)],
            'serviceTier' => ['required', 'in:EXPRESS,REGULAR'],
        ], [
            'originPortId.required' => 'Please select a pickup address first.',
            'originPortId.in' => 'Origin hub must be active and covered by an on-duty Hub Officer or Country Operator.',
            'destinationPortId.required' => 'Please select a delivery address first.',
            'destinationPortId.in' => 'Destination hub must be active and covered by an on-duty Hub Officer or Country Operator.',
            'serviceTier.required' => 'Please select a Service Priority Tier (REGULAR or EXPRESS).',
        ]);

        // Allow Same-Hub door-to-door deliveries whenever distinct pickup and delivery pins are placed.
        $sameHubAllowed = $this->originLat !== null
            && $this->destinationLat !== null
            && (abs($this->originLat - $this->destinationLat) > 0.00001
                || abs($this->originLng - $this->destinationLng) > 0.00001);

        if ($this->originPortId === $this->destinationPortId && ! $sameHubAllowed) {
            throw ValidationException::withMessages([
                'destinationPortId' => 'Destination hub must differ from Origin hub unless distinct pickup and delivery pins are selected.',
            ]);
        }

        if ($this->hasDangerousGoods() && $this->serviceTier === OpsCargoBooking::SERVICE_TIER_EXPRESS) {
            throw ValidationException::withMessages([
                'serviceTier' => 'EXPRESS air service is blocked for DANGEROUS_GOODS consignments. Switch to REGULAR freight.',
            ]);
        }
    }

    protected function syncPortCoordinates(string $target): void
    {
        $portId = $target === 'origin' ? $this->originPortId : $this->destinationPortId;
        $port = $portId ? Port::find($portId) : null;
        if (! $port) {
            return;
        }

        if ($target === 'origin') {
            $this->originLat = (float) $port->latitude;
            $this->originLng = (float) $port->longitude;
            $this->originCountry = $port->country_code;
            $this->originHubDistanceKm = 0.0;
            $this->originExceedsRadius = false;

            return;
        }

        $this->destinationLat = (float) $port->latitude;
        $this->destinationLng = (float) $port->longitude;
        $this->destinationCountry = $port->country_code;
        $this->destinationHubDistanceKm = 0.0;
        $this->destinationExceedsRadius = false;
    }

    /**
     * Build coordinates and multi-leg segments for map route preview.
     *
     * @return array<string, mixed>
     */
    public function buildPreviewPayload(): array
    {
        $points = [];
        if ($this->originLat !== null && $this->originLng !== null) {
            $points[] = ['lat' => $this->originLat, 'lng' => $this->originLng, 'label' => 'Pickup Pin', 'color' => '#15803d', 'kind' => 'origin'];
        }
        if ($this->destinationLat !== null && $this->destinationLng !== null) {
            $points[] = ['lat' => $this->destinationLat, 'lng' => $this->destinationLng, 'label' => 'Delivery Pin', 'color' => '#b91c1c', 'kind' => 'dest'];
        }

        $segments = [];
        $hubCache = [];

        $geomService = app(RouteGeometryService::class);
        foreach ($this->plannedLegs as $leg) {
            $fromId = $leg['from_hub_id'] ?? null;
            $toId = $leg['to_hub_id'] ?? null;
            if (! $fromId || ! $toId) {
                continue;
            }
            $hubCache[$fromId] ??= Port::find($fromId);
            $hubCache[$toId] ??= Port::find($toId);
            $fromHub = $hubCache[$fromId];
            $toHub = $hubCache[$toId];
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

            $points[] = ['lat' => (float) $fromHub->latitude, 'lng' => (float) $fromHub->longitude, 'label' => $fromHub->id, 'color' => '#1d4ed8', 'kind' => 'hub'];
            $points[] = ['lat' => (float) $toHub->latitude, 'lng' => (float) $toHub->longitude, 'label' => $toHub->id, 'color' => '#1d4ed8', 'kind' => 'hub'];
        }

        return [
            'originLat' => $this->originLat,
            'originLng' => $this->originLng,
            'destLat' => $this->destinationLat,
            'destLng' => $this->destinationLng,
            'points' => $points,
            'segments' => $segments,
        ];
    }

    protected function dispatchPreviewUpdate(): void
    {
        $this->dispatch('wizard-route-preview-updated', $this->buildPreviewPayload());
    }

    public function clearRouteAddress(string $target): void
    {
        match ($target) {
            'origin' => [$this->originPortId, $this->originLat, $this->originLng, $this->originCountry,
                $this->originAddress, $this->originHubDistanceKm, $this->originExceedsRadius] = [null, null, null, null, '', 0.0, false],
            'dest' => [$this->destinationPortId, $this->destinationLat, $this->destinationLng, $this->destinationCountry,
                $this->destinationAddress, $this->destinationHubDistanceKm, $this->destinationExceedsRadius] = [null, null, null, null, '', 0.0, false],
            default => throw ValidationException::withMessages(['serviceTier' => 'Invalid address target.']),
        };

        $this->resetRouteSelection();
    }

    private function resetRouteSelection(): void
    {
        $this->serviceTier = '';
        $this->resetErrorBag(['serviceTier', 'originPortId', 'destinationPortId']);
        $this->recalculateSummary();
        $this->dispatchPreviewUpdate();
    }

    private function assignPinCoordinates(string $target, float $lat, float $lng, string $address, ?string $countryCode): void
    {
        $match = app(RoutingEngineService::class)->resolveNearestHub($lat, $lng, $countryCode, $target === 'dest');
        $trimmedAddress = trim($address);
        $lat = round($lat, 6);
        $lng = round($lng, 6);
        [$previousLat, $previousLng, $previousHub] = $target === 'origin'
            ? [$this->originLat, $this->originLng, $this->originPortId]
            : [$this->destinationLat, $this->destinationLng, $this->destinationPortId];

        if ($target === 'origin') {
            $this->originLat = $lat;
            $this->originLng = $lng;
            if ($trimmedAddress !== '') {
                $this->originAddress = $trimmedAddress;
            }
            $this->originPortId = $match['hub']->id;
            $this->originCountry = $match['hub']->country_code;
            $this->originHubDistanceKm = $match['distance_km'];
            $this->originExceedsRadius = $match['exceeds_radius'];
        } else {
            $this->destinationLat = $lat;
            $this->destinationLng = $lng;
            if ($trimmedAddress !== '') {
                $this->destinationAddress = $trimmedAddress;
            }
            $this->destinationPortId = $match['hub']->id;
            $this->destinationCountry = $match['hub']->country_code;
            $this->destinationHubDistanceKm = $match['distance_km'];
            $this->destinationExceedsRadius = $match['exceeds_radius'];
        }

        if ($previousLat !== $lat || $previousLng !== $lng || $previousHub !== $match['hub']->id) {
            $this->resetRouteSelection();
        }
    }
}
