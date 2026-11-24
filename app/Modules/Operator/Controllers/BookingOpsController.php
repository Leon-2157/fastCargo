<?php

namespace App\Modules\Operator\Controllers;

use App\Modules\Shared\Models\AdmInvoice;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsManifest;
use App\Modules\Shared\Models\OpsManifestItem;
use App\Modules\Shared\Models\OpsShipmentLeg;
use App\Modules\Shared\Models\OpsTrackingEvent;
use App\Modules\Shared\Services\Documents\ShipmentDocumentGenerator;
use App\Modules\Shared\Services\LiveTelemetryCacheService;
use App\Modules\Shared\Services\ManifestCapacityService;
use App\Modules\Shared\Services\Maps\RouteGeometryService;
use App\Modules\Shared\WhatsApp\WaNotificationService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class BookingOpsController extends Controller
{
    // Scope bookings to the operator's assigned hub corridor or direct assignment.
    private function scopedBookingsQuery(): Builder
    {
        return OpsCargoBooking::query()
            ->forOperatorHub(Auth::guard('operator')->user()?->operatorProfile)
            ->whereHas('invoices', fn (Builder $iq): Builder => $iq->whereIn('payment_status', [
                AdmInvoice::STATUS_PAID_SETTLED,
                AdmInvoice::STATUS_REFUNDED,
                AdmInvoice::STATUS_PARTIALLY_REFUNDED,
            ]));
    }

    private function isBookingHaltedOrRefunded(OpsCargoBooking $booking): bool
    {
        $booking->loadMissing(['escrowLedger', 'invoices', 'shipmentLegs']);

        return $booking->isExecutionHalted()
            || ($booking->escrowLedger?->isFrozenOrRefunded() ?? false)
            || $booking->invoices->contains(fn (AdmInvoice $inv): bool => $inv->isRefundedOrPartial() || $inv->payment_status === AdmInvoice::STATUS_CANCELLED)
            || $booking->shipmentLegs->contains('status', OpsShipmentLeg::STATUS_FAILED);
    }

    public function index(Request $request)
    {
        $query = $this->scopedBookingsQuery()
            ->with(['originHub', 'destinationHub', 'route.originPort', 'route.destinationPort', 'shipper', 'items'])
            ->latest();

        if ($request->filled('status') && $request->status !== 'ALL') {
            $query->where('cargo_status', $request->status);
        }

        if ($request->filled('search')) {
            $term = trim($request->search);
            $query->where('tracking_number', 'LIKE', "%{$term}%");
        }

        $bookings = $query->paginate(12)->withQueryString();

        $stats = [
            'draft' => $this->scopedBookingsQuery()->where('cargo_status', 'DRAFT')->count(),
            'booked' => $this->scopedBookingsQuery()->where('cargo_status', 'BOOKED')->count(),
            'gate_in' => $this->scopedBookingsQuery()->where('cargo_status', 'GATE_IN')->count(),
            'sailing' => $this->scopedBookingsQuery()->where('cargo_status', 'SAILING')->count(),
            'delivered' => $this->scopedBookingsQuery()->where('cargo_status', 'DELIVERED')->count(),
        ];

        return view('operator.cargo_bookings.index', [
            'role' => 'operator',
            'bookings' => $bookings,
            'stats' => $stats,
        ]);
    }

    public function show(string $id)
    {
        $profile = Auth::guard('operator')->user()?->operatorProfile;
        $booking = $this->scopedBookingsQuery()->with([
            'originHub',
            'destinationHub',
            'shipmentLegs.fromHub',
            'shipmentLegs.toHub',
            'invoices' => fn ($q) => $q->latest(),
            'escrowLedger',
            'route.originPort',
            'route.destinationPort',
            'shipper',
            'items',
            'trackingEvents' => fn ($q) => $q->orderBy('event_timestamp', 'desc'),
            'manifests',
            'inspectionPhotos',
            'customsDocuments',
        ])->findOrFail($id);

        $origPortId = $booking->origin_hub_id ?? $booking->route?->origin_port_id;
        $destPortId = $booking->destination_hub_id ?? $booking->route?->destination_port_id;

        $openManifests = ($origPortId && $destPortId && $origPortId !== $destPortId)
            ? OpsManifest::forOperatorHub($profile)
                ->where('origin_port_id', $origPortId)
                ->where('destination_port_id', $destPortId)
                ->whereIn('status', OpsManifest::LOADING_STATUSES)
                ->get()
            : collect();

        return view('operator.cargo_bookings.show', [
            'role' => 'operator',
            'profile' => $profile,
            'booking' => $booking,
            'openManifests' => $openManifests,
            'routeGeometry' => app(RouteGeometryService::class)->buildBookingGeometryPayload($booking),
            'liveSnapshot' => app(LiveTelemetryCacheService::class)->buildBookingSnapshot($booking),
        ]);
    }

    public function live(string $booking, LiveTelemetryCacheService $telemetry): JsonResponse
    {
        $shipment = $this->scopedBookingsQuery()
            ->with(['shipmentLegs', 'originHub', 'destinationHub', 'route.originPort', 'route.destinationPort'])
            ->findOrFail($booking);

        return response()->json($telemetry->buildBookingSnapshot($shipment));
    }

    public function approve(Request $request, string $id)
    {
        $booking = $this->scopedBookingsQuery()->with(['originHub', 'route.originPort', 'escrowLedger', 'invoices', 'shipmentLegs'])->findOrFail($id);

        if ($this->isBookingHaltedOrRefunded($booking)) {
            return back()->with('warning', "Approval blocked: consignment {$booking->tracking_number} is halted, failed, or refunded.");
        }

        $customsChannel = $request->input('customs_channel', 'GREEN_CHANNEL');

        $booking->update([
            'cargo_status' => 'BOOKED',
            'customs_channel' => $customsChannel,
            'assigned_operator_id' => $booking->assigned_operator_id ?: Auth::guard('operator')->user()->operatorProfile?->id,
        ]);

        $originPort = $booking->originHub ?? $booking->route?->originPort;
        OpsTrackingEvent::create([
            'cargo_booking_id' => $booking->id,
            'event_name' => "Booking Approved by Terminal Officer (Customs Channel: {$customsChannel})",
            'current_status' => 'BOOKED',
            'latitude' => $originPort?->latitude ?? -6.1050,
            'longitude' => $originPort?->longitude ?? 106.8847,
            'operator_id' => Auth::guard('operator')->user()->operatorProfile?->id,
            'event_timestamp' => now(),
        ]);

        WaNotificationService::notifyBookingStatusUpdated(
            $booking,
            "Booking Approved (Customs Channel: {$customsChannel})"
        );

        return back()->with('success', "Booking {$booking->tracking_number} approved successfully.");
    }

    public function reject(Request $request, string $id)
    {
        $request->validate(['reason' => 'required|string|max:500']);

        $booking = $this->scopedBookingsQuery()->with(['originHub', 'route.originPort', 'escrowLedger', 'invoices', 'shipmentLegs'])->findOrFail($id);

        if ($this->isBookingHaltedOrRefunded($booking)) {
            return back()->with('warning', "Rejection blocked: consignment {$booking->tracking_number} is already halted, failed, or refunded.");
        }

        $booking->update([
            'cargo_status' => 'CANCELLED',
        ]);

        $originPort = $booking->originHub ?? $booking->route?->originPort;
        OpsTrackingEvent::create([
            'cargo_booking_id' => $booking->id,
            'event_name' => 'Consignment Rejected by Hub Compliance: '.$request->reason,
            'current_status' => 'CANCELLED',
            'latitude' => $originPort?->latitude ?? -6.1050,
            'longitude' => $originPort?->longitude ?? 106.8847,
            'operator_id' => Auth::guard('operator')->user()->operatorProfile?->id,
            'event_timestamp' => now(),
        ]);

        WaNotificationService::notifyBookingStatusUpdated(
            $booking,
            'Consignment Cancelled by Hub Compliance',
            $request->reason
        );

        return back()->with('warning', "Booking {$booking->tracking_number} has been rejected.");
    }

    public function assignToManifest(Request $request, string $id, ManifestCapacityService $capacity)
    {
        $validated = $request->validate([
            'manifest_id' => 'required|uuid|exists:ops_manifests,id',
            'container_serial_number' => 'required|string|max:20',
            'container_type' => 'required|in:DRY_20FT,DRY_40FT,REEFER_40HC',
        ]);

        $booking = $this->scopedBookingsQuery()->with(['escrowLedger', 'invoices', 'shipmentLegs'])->findOrFail($id);
        if ($this->isBookingHaltedOrRefunded($booking)) {
            return back()->with('warning', "Manifest allocation blocked: consignment {$booking->tracking_number} is halted, failed, or refunded.");
        }
        $manifest = DB::transaction(function () use ($booking, $validated, $capacity): OpsManifest {
            $manifest = OpsManifest::forOperatorHub(Auth::guard('operator')->user()?->operatorProfile)
                ->where('origin_port_id', $booking->origin_hub_id ?? $booking->route?->origin_port_id)
                ->where('destination_port_id', $booking->destination_hub_id ?? $booking->route?->destination_port_id)
                ->lockForUpdate()->findOrFail($validated['manifest_id']);
            $capacity->assertLoadable($manifest, $booking);
            OpsManifestItem::firstOrCreate(
                ['manifest_id' => $manifest->id, 'cargo_booking_id' => $booking->id, 'shipment_leg_id' => null],
                ['container_serial_number' => $validated['container_serial_number'], 'container_type' => $validated['container_type'], 'seal_number' => 'PENDING_SEAL'],
            );

            return $manifest;
        }, 3);

        return back()->with('success', "Consignment allocated to container {$validated['container_serial_number']} on manifest {$manifest->manifest_number}.");
    }

    public function downloadLabel(string $id, ShipmentDocumentGenerator $generator): Response
    {
        $booking = $this->scopedBookingsQuery()->findOrFail($id);
        $binary = $generator->renderShippingLabelPdf($booking);

        return response($binary, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$generator->shippingLabelFilename($booking).'"',
        ]);
    }
}
