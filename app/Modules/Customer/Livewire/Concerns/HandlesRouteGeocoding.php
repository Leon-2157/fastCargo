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
    public function setOriginCoordinates(float $lat, float $lng, string $address = '', ?string $countryCode = null): void
    {
        $this->assignPinCoordinates('origin', $lat, $lng, $address, $countryCode);
    }

    public function setDestinationCoordinates(float $lat, float $lng, string $address = '', ?string $countryCode = null): void
    {
        $this->assignPinCoordinates('destination', $lat, $lng, $address, $countryCode);
    }

    public function updatedOriginPortId(): void
    {
        $this->syncPortCoordinates('origin');
        $this->recalculateSummary();
        $this->dispatchPreviewUpdate();
    }

    public function updatedDestinationPortId(): void
    {
        $this->syncPortCoordinates('destination');
        $this->recalculateSummary();
        $this->dispatchPreviewUpdate();
    }

    public function updatedServiceTier(): void
    {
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

        if (count($activePortIds) < 2) {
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

    public static function estimateTransitDays(string $scope, string $tier): int
    {
        return match ($scope) {
            'SAME_HUB' => 1,
            'SAME_PROVINCE' => $tier === OpsCargoBooking::SERVICE_TIER_EXPRESS ? 1 : 2,
            'INTER_PROVINCE_DOMESTIC' => $tier === OpsCargoBooking::SERVICE_TIER_EXPRESS ? 1 : 3,
            default => $tier === OpsCargoBooking::SERVICE_TIER_EXPRESS ? 2 : 5,
        };
    }

    protected function resolveCurrentScope(): string
    {
        $originHub = $this->originPortId ? Port::find($this->originPortId) : null;
        $destHub = $this->destinationPortId ? Port::find($this->destinationPortId) : null;
        if (! $originHub || ! $destHub) {
            return 'CROSS_BORDER';
        }
        if ($originHub->id === $destHub->id) {
            return 'SAME_HUB';
        }
        if ($originHub->country_code !== $destHub->country_code) {
            return 'CROSS_BORDER';
        }

        return strcasecmp((string) $originHub->city, (string) $destHub->city) === 0
            ? 'SAME_PROVINCE'
            : 'INTER_PROVINCE_DOMESTIC';
    }

    private function assignPinCoordinates(string $target, float $lat, float $lng, string $address, ?string $countryCode): void
    {
        $match = app(RoutingEngineService::class)->resolveNearestHub($lat, $lng, $countryCode);
        $trimmedAddress = trim($address);

        if ($target === 'origin') {
            $this->originLat = round($lat, 6);
            $this->originLng = round($lng, 6);
            if ($trimmedAddress !== '') {
                $this->originAddress = $trimmedAddress;
            }
            $this->originPortId = $match['hub']->id;
            $this->originCountry = $match['hub']->country_code;
            $this->originHubDistanceKm = $match['distance_km'];
            $this->originExceedsRadius = $match['exceeds_radius'];
        } else {
            $this->destinationLat = round($lat, 6);
            $this->destinationLng = round($lng, 6);
            if ($trimmedAddress !== '') {
                $this->destinationAddress = $trimmedAddress;
            }
            $this->destinationPortId = $match['hub']->id;
            $this->destinationCountry = $match['hub']->country_code;
            $this->destinationHubDistanceKm = $match['distance_km'];
            $this->destinationExceedsRadius = $match['exceeds_radius'];
        }

        $this->recalculateSummary();
        $this->dispatchPreviewUpdate();
    }
}
