<?php

namespace App\Modules\Operator\Controllers;

use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsOperatorProfile;
use App\Modules\Shared\Models\OpsShipmentLeg;
use App\Modules\Shared\Models\OpsTrackingEvent;
use App\Modules\Shared\Models\Port;
use App\Modules\Shared\Services\EscrowSettlementService;
use App\Modules\Shared\Services\Maps\BaseMapBuilder;
use App\Modules\Shared\Services\Routing\SmartRerouteService;
use App\Modules\Shared\WhatsApp\WaNotificationService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;

class CountryFallbackController extends Controller
{
    public function __construct(private readonly EscrowSettlementService $escrowService) {}

    public function index(Request $request, SmartRerouteService $reroute): View
    {
        $user = Auth::guard('operator')->user();
        $profile = $user->operatorProfile;
        $countryCode = strtoupper((string) ($profile?->country_code ?? 'ID'));

        $fallbackBookings = OpsCargoBooking::with([
            'shipper:id,name,phone',
            'originHub',
            'destinationHub',
            'route.originPort',
            'route.destinationPort',
            'invoices',
            'trackingEvents' => fn ($q) => $q->latest('event_timestamp')->limit(1),
        ])
            ->where('assigned_operator_id', $profile->id)
            ->paidSettled()
            ->orderByRaw("CASE WHEN cargo_status IN ('DRAFT', 'BOOKED', 'GATE_IN', 'CUSTOMS_INSPECTION', 'CUSTOMS_CLEARED', 'SAILING', 'ARRIVED', 'OUT_FOR_DELIVERY') THEN 0 ELSE 1 END")
            ->latest()
            ->paginate(15);

        $uncoveredHubs = Port::with([
            'operatorProfiles' => fn ($q) => $q
                ->where('scope_level', OpsOperatorProfile::SCOPE_HUB_OPERATOR)
                ->where('is_on_duty', true)
                ->whereHas('user', fn ($uq) => $uq->where('status', 'ACTIVE')),
        ])
            ->where('country_code', $countryCode)
            ->activeApproved()
            ->get()
            ->filter(fn (Port $p): bool => $p->operatorProfiles->isEmpty())
            ->values();

        $fallbackLegs = OpsShipmentLeg::with(['cargoBooking.invoices', 'fromHub', 'toHub'])
            ->where('assigned_operator_id', $profile->id)
            ->whereHas('cargoBooking', fn ($bq) => $bq->paidSettled())
            ->where('status', '!=', OpsShipmentLeg::STATUS_COMPLETED)
            ->orderBy('sequence_order')
            ->get();

        $filters = $request->validate(['reroute_booking' => 'nullable|uuid', 'excluded_hub' => 'nullable|string|exists:ports,id', 'excluded_route' => 'nullable|uuid|exists:routes,id']);
        $rerouteBooking = isset($filters['reroute_booking']) ? OpsCargoBooking::paidSettled()
            ->where('assigned_operator_id', $profile->id)->findOrFail($filters['reroute_booking']) : null;
        $recommendations = $rerouteBooking && $request->boolean('reroute')
            ? $reroute->recommend($rerouteBooking, $filters['excluded_hub'] ?? null, $filters['excluded_route'] ?? null, 'operator', $user->id)
            : null;

        return view('operator.country.shipment_legs.fallback', [
            'role' => 'operator',
            'profile' => $profile,
            'countryCode' => $countryCode,
            'fallbackBookings' => $fallbackBookings,
            'fallbackLegs' => $fallbackLegs,
            'rerouteBooking' => $rerouteBooking,
            'recommendations' => $recommendations,
            'uncoveredHubs' => $uncoveredHubs,
        ]);
    }

    public function approveBooking(Request $request, string $bookingId): RedirectResponse
    {
        $profile = Auth::guard('operator')->user()->operatorProfile;
        $countryCode = strtoupper((string) $profile->country_code);

        $booking = OpsCargoBooking::with(['originHub', 'route.originPort', 'escrowLedger', 'invoices', 'shipmentLegs'])
            ->where('assigned_operator_id', $profile->id)
            ->findOrFail($bookingId);

        if (
            in_array($booking->cargo_status, [OpsCargoBooking::STATUS_FAILED, OpsCargoBooking::STATUS_CANCELLED, OpsCargoBooking::STATUS_DELIVERED, OpsCargoBooking::STATUS_CLAIM_HOLD], true)
            || $booking->escrowLedger?->isFrozenOrRefunded()
            || $booking->invoices->contains(fn ($inv) => $inv->isRefundedOrPartial() || $inv->payment_status === 'CANCELLED')
            || $booking->shipmentLegs->contains('status', OpsShipmentLeg::STATUS_FAILED)
        ) {
            return back()->with('error', "Cannot approve fallback booking: consignment {$booking->tracking_number} is halted, failed, delivered, or refunded.");
        }

        $originPort = $booking->originHub ?? $booking->route?->originPort;
        $originCountry = strtoupper((string) ($originPort?->country_code ?? $countryCode));
        if ($originCountry !== $countryCode) {
            abort(403, 'Fallback shipment is outside your country authority.');
        }

        $customsChannel = $request->input('customs_channel', 'GREEN_CHANNEL');

        $booking->update([
            'cargo_status' => OpsCargoBooking::STATUS_BOOKED,
            'customs_channel' => $customsChannel,
        ]);

        OpsTrackingEvent::create([
            'cargo_booking_id' => $booking->id,
            'event_name' => "Fallback Approved by {$countryCode} National Desk ({$customsChannel})",
            'current_status' => OpsCargoBooking::STATUS_BOOKED,
            'latitude' => $originPort?->latitude ?? BaseMapBuilder::COUNTRY_CENTERS[$countryCode]['lat'] ?? -6.1050,
            'longitude' => $originPort?->longitude ?? BaseMapBuilder::COUNTRY_CENTERS[$countryCode]['lng'] ?? 106.8847,
            'operator_id' => $profile->id,
            'event_timestamp' => now(),
        ]);

        WaNotificationService::notifyBookingStatusUpdated($booking, 'Fallback Approved by National Operator');

        return back()->with('success', "Fallback booking {$booking->tracking_number} approved.");
    }

    public function addTrackingEvent(Request $request, string $bookingId): RedirectResponse
    {
        $profile = Auth::guard('operator')->user()->operatorProfile;
        $countryCode = strtoupper((string) $profile->country_code);

        $validated = $request->validate([
            'event_name' => ['required', 'string', 'max:255'],
            'current_status' => ['required', 'in:GATE_IN,CUSTOMS_INSPECTION,CUSTOMS_CLEARED,SAILING,ARRIVED,WEATHER_HOLD,OUT_FOR_DELIVERY'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
        ]);

        $booking = OpsCargoBooking::with(['originHub', 'route.originPort', 'escrowLedger', 'invoices', 'shipmentLegs'])
            ->where('assigned_operator_id', $profile->id)
            ->findOrFail($bookingId);

        if (
            in_array($booking->cargo_status, [OpsCargoBooking::STATUS_FAILED, OpsCargoBooking::STATUS_CANCELLED, OpsCargoBooking::STATUS_DELIVERED, OpsCargoBooking::STATUS_CLAIM_HOLD], true)
            || $booking->escrowLedger?->isFrozenOrRefunded()
            || $booking->invoices->contains(fn ($inv) => $inv->isRefundedOrPartial() || $inv->payment_status === 'CANCELLED')
            || $booking->shipmentLegs->contains('status', OpsShipmentLeg::STATUS_FAILED)
        ) {
            return back()->with('error', "Cannot log fallback milestone: consignment {$booking->tracking_number} is halted, failed, delivered, or refunded.");
        }

        $originPort = $booking->originHub ?? $booking->route?->originPort;
        $lat = $validated['latitude'] ?? $originPort?->latitude ?? (BaseMapBuilder::COUNTRY_CENTERS[$countryCode]['lat'] ?? -6.1050);
        $lng = $validated['longitude'] ?? $originPort?->longitude ?? (BaseMapBuilder::COUNTRY_CENTERS[$countryCode]['lng'] ?? 106.8847);

        OpsTrackingEvent::create([
            'cargo_booking_id' => $booking->id,
            'event_name' => $validated['event_name'],
            'current_status' => $validated['current_status'],
            'latitude' => (float) $lat,
            'longitude' => (float) $lng,
            'operator_id' => $profile->id,
            'event_timestamp' => now(),
        ]);

        $booking->update([
            'cargo_status' => $validated['current_status'],
        ]);

        $this->escrowService->checkAndReleaseMilestone($booking, $validated['current_status']);
        WaNotificationService::notifyBookingStatusUpdated($booking, $validated['event_name']);

        return back()->with('success', "Fallback milestone logged for {$booking->tracking_number}.");
    }
}
