<?php

namespace App\Modules\Customer\Livewire\Concerns;

use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\Port;
use App\Modules\Shared\Services\Maps\RouteGeometryService;
use App\Modules\Shared\Services\RoutingEngineService;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

trait HandlesRouteGeocoding
{
    use BuildsWizardRoutePreview;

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
     * Enforce that both Origin and Destination hubs are approved, active, and covered by an on-duty Country Operator.
     */
    protected function validateActiveHubSelection(): void
    {
        $activePortIds = Port::serviceable()->pluck('id')->all();

        if ($activePortIds === []) {
            throw ValidationException::withMessages([
                'originPortId' => __('Both Origin and Destination hubs must have active operational coverage before a booking can be placed.'),
            ]);
        }

        $this->validate([
            'originPortId' => ['required', 'string', Rule::in($activePortIds)],
            'destinationPortId' => ['required', 'string', Rule::in($activePortIds)],
            'serviceTier' => ['required', 'in:EXPRESS,REGULAR'],
        ], [
            'originPortId.required' => __('Please select a pickup address first.'),
            'originPortId.in' => __('Origin hub must be active and covered by an on-duty Country Operator.'),
            'destinationPortId.required' => __('Please select a delivery address first.'),
            'destinationPortId.in' => __('Destination hub must be active and covered by an on-duty Country Operator.'),
            'serviceTier.required' => __('Please select a Service Priority Tier (REGULAR or EXPRESS).'),
        ]);

        // Allow Same-Hub door-to-door deliveries whenever distinct pickup and delivery pins are placed.
        $sameHubAllowed = $this->originLat !== null
            && $this->destinationLat !== null
            && (abs($this->originLat - $this->destinationLat) > 0.00001
                || abs($this->originLng - $this->destinationLng) > 0.00001);

        if ($this->originPortId === $this->destinationPortId && ! $sameHubAllowed) {
            throw ValidationException::withMessages([
                'destinationPortId' => __('Destination hub must differ from Origin hub unless distinct pickup and delivery pins are selected.'),
            ]);
        }

        if ($this->hasDangerousGoods() && $this->serviceTier === OpsCargoBooking::SERVICE_TIER_EXPRESS) {
            throw ValidationException::withMessages([
                'serviceTier' => __('EXPRESS air service is blocked for DANGEROUS_GOODS consignments. Switch to REGULAR freight.'),
            ]);
        }

        $originHub = Port::find($this->originPortId);
        $destHub = Port::find($this->destinationPortId);
        if ($originHub && $destHub) {
            app(RoutingEngineService::class)->planRoute(
                $originHub,
                $destHub,
                $this->serviceTier,
                $this->cargoType ?: 'GENERAL_CARGO',
                1.0,
                0.01,
                baseRouteOnly: true
            );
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

    public function clearRouteAddress(string $target): void
    {
        if ($target === 'origin') {
            $this->pickupInstructions = '';
        }
        match ($target) {
            'origin' => [$this->originPortId, $this->originLat, $this->originLng, $this->originCountry,
                $this->originAddress, $this->originHubDistanceKm, $this->originExceedsRadius] = [null, null, null, null, '', 0.0, false],
            'dest' => [$this->destinationPortId, $this->destinationLat, $this->destinationLng, $this->destinationCountry,
                $this->destinationAddress, $this->destinationHubDistanceKm, $this->destinationExceedsRadius] = [null, null, null, null, '', 0.0, false],
            default => throw ValidationException::withMessages(['serviceTier' => __('Invalid address target.')]),
        };

        $this->resetRouteSelection();
    }

    private function resetRouteSelection(bool $hubChanged = true): void
    {
        if ($hubChanged) {
            $this->prepareTierGeometry();
        }
        $this->serviceTier = '';
        $this->resetErrorBag(['serviceTier', 'originPortId', 'destinationPortId']);
        $this->recalculateSummary();
        $this->dispatchPreviewUpdate();
    }

    private function prepareTierGeometry(): void
    {
        if (! $this->originPortId || ! $this->destinationPortId || $this->originPortId === $this->destinationPortId) {
            return;
        }

        // Airport and seaport transfers may use different truck corridors for the same pair of pins.
        $ports = Port::whereKey([$this->originPortId, $this->destinationPortId])->get()->keyBy('id');
        if ($ports->count() !== 2) {
            return;
        }
        $routing = app(RoutingEngineService::class);
        $geometry = app(RouteGeometryService::class);
        $origPinKm = (float) ($this->originHubDistanceKm ?? 0.0);
        $destPinKm = (float) ($this->destinationHubDistanceKm ?? 0.0);

        foreach (['REGULAR', 'EXPRESS'] as $tier) {
            try {
                $plan = $routing->planRoute(
                    $ports[$this->originPortId],
                    $ports[$this->destinationPortId],
                    $tier,
                    $this->cargoType,
                    10,
                    0.1,
                    $origPinKm,
                    $destPinKm
                );

                $effOrigId = (string) ($plan['effective_origin_hub'] ?? '');
                if ($this->originLat !== null && $this->originLng !== null && $effOrigId !== '' && $effOrigId !== $this->originPortId) {
                    if ($effOrig = Port::find($effOrigId)) {
                        $geometry->resolveSegment('TRUCK', $this->originLat, $this->originLng, (float) $effOrig->latitude, (float) $effOrig->longitude);
                    }
                }

                $effDestId = (string) ($plan['effective_destination_hub'] ?? '');
                if ($this->destinationLat !== null && $this->destinationLng !== null && $effDestId !== '' && $effDestId !== $this->destinationPortId) {
                    if ($effDest = Port::find($effDestId)) {
                        $geometry->resolveSegment('TRUCK', (float) $effDest->latitude, (float) $effDest->longitude, $this->destinationLat, $this->destinationLng);
                    }
                }
            } catch (ValidationException) {
                // Tier availability is validated again against actual cargo when selected.
            }
        }
    }

    private function assignPinCoordinates(string $target, float $lat, float $lng, string $address, ?string $countryCode): void
    {
        $match = app(RoutingEngineService::class)->resolveNearestHub($lat, $lng, $countryCode, $target === 'destination');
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

        $hubChanged = $previousHub !== $match['hub']->id;
        if ($previousLat !== $lat || $previousLng !== $lng || $hubChanged) {
            $this->resetRouteSelection($hubChanged);
        }
    }
}
