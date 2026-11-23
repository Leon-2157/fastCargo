<?php

namespace App\Modules\Operator\Controllers;

use App\Modules\Shared\Models\CargoInspectionPhoto;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsIncidentEscalation;
use App\Modules\Shared\Models\OpsTrackingEvent;
use App\Modules\Shared\Services\CargoPhotoService;
use App\Modules\Shared\WhatsApp\WaNotificationService;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class IncidentController extends Controller
{
    /**
     * Display a listing of field incident escalations.
     */
    public function index(Request $request)
    {
        $profile = Auth::guard('operator')->user()?->operatorProfile;

        $incidents = OpsIncidentEscalation::with(['cargoBooking.route', 'reporter.user'])
            ->where(function ($query) use ($profile): void {
                if ($profile?->id) {
                    $query->orWhere('reporter_operator_id', $profile->id);
                }
                $query->orWhereHas('cargoBooking', fn ($bookingQuery) => $bookingQuery->forOperatorHub($profile));
            })
            ->latest()
            ->paginate(15);

        return view('operator.incident_escalations.index', [
            'role' => 'operator',
            'incidents' => $incidents,
        ]);
    }

    /**
     * Show form to file an operational incident for a specific booking.
     */
    public function create(string $bookingId)
    {
        $profile = Auth::guard('operator')->user()?->operatorProfile;

        $booking = OpsCargoBooking::forOperatorHub($profile)
            ->with(['originHub', 'destinationHub', 'route.originPort', 'route.destinationPort', 'escrowLedger', 'invoices'])
            ->findOrFail($bookingId);

        $terminalStatuses = [OpsCargoBooking::STATUS_DELIVERED, OpsCargoBooking::STATUS_CANCELLED, OpsCargoBooking::STATUS_FAILED];
        $isRefunded = $booking->escrowLedger?->isFrozenOrRefunded()
            || $booking->invoices->contains(fn ($inv) => in_array($inv->payment_status, ['REFUNDED', 'PARTIALLY_REFUNDED'], true));

        if (in_array($booking->cargo_status, $terminalStatuses, true) || $isRefunded) {
            return redirect()->route('operator.incidents.index')
                ->with('error', "Cannot file operational incident for booking {$booking->tracking_number} in terminal ({$booking->cargo_status}) or refunded status.");
        }

        return view('operator.incident_escalations.create', [
            'role' => 'operator',
            'booking' => $booking,
        ]);
    }

    /**
     * Store a newly created incident escalation.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'cargo_booking_id' => 'required|uuid|exists:ops_cargo_bookings,id',
            'incident_type' => 'required|in:FIELD_COST,DAMAGE_CLAIM,SLA_BREACH,WEATHER_HOLD',
            'requested_amount' => 'nullable|numeric|min:0',
            'description' => 'required|string',
            'photo' => 'nullable|file|mimes:jpg,jpeg,png,webp|max:2048',
        ]);

        $operatorProfile = Auth::guard('operator')->user()->operatorProfile;
        $booking = OpsCargoBooking::forOperatorHub($operatorProfile)
            ->with(['escrowLedger', 'invoices'])
            ->findOrFail($validated['cargo_booking_id']);

        $terminalStatuses = [OpsCargoBooking::STATUS_DELIVERED, OpsCargoBooking::STATUS_CANCELLED, OpsCargoBooking::STATUS_FAILED];
        $isRefunded = $booking->escrowLedger?->isFrozenOrRefunded()
            || $booking->invoices->contains(fn ($inv) => in_array($inv->payment_status, ['REFUNDED', 'PARTIALLY_REFUNDED'], true));

        if (in_array($booking->cargo_status, $terminalStatuses, true) || $isRefunded) {
            return back()->withInput()->withErrors([
                'cargo_booking_id' => "Cannot file operational incident for booking {$booking->tracking_number} in terminal ({$booking->cargo_status}) or refunded status.",
            ]);
        }
        $ticketNo = 'ESC-'.date('Ymd').'-'.strtoupper(Str::random(4));

        $incident = OpsIncidentEscalation::create([
            'id' => Str::uuid()->toString(),
            'incident_ticket_no' => $ticketNo,
            'cargo_booking_id' => $booking->id,
            'reporter_operator_id' => $operatorProfile->id,
            'incident_type' => $validated['incident_type'],
            'requested_amount' => $validated['requested_amount'] ?? 0,
            'approval_status' => 'PENDING_REVIEW',
            'admin_notes' => $validated['description'],
        ]);

        if ($request->hasFile('photo')) {
            $user = Auth::guard('operator')->user();
            if ($user) {
                app(CargoPhotoService::class)->storeCompressedPhoto(
                    $request->file('photo'),
                    $booking,
                    $user,
                    CargoInspectionPhoto::STAGE_INCIDENT,
                    null,
                    "Incident {$ticketNo}: {$validated['incident_type']}"
                );
            }
        }

        // Update booking status when incident triggers a cargo hold.
        if (in_array($validated['incident_type'], ['WEATHER_HOLD', 'DAMAGE_CLAIM'])) {
            $status = ($validated['incident_type'] === 'WEATHER_HOLD') ? 'WEATHER_HOLD' : 'CLAIM_HOLD';
            $booking->update(['cargo_status' => $status]);

            $originPort = $booking->originHub ?? $booking->route?->originPort;
            OpsTrackingEvent::create([
                'cargo_booking_id' => $booking->id,
                'event_name' => "Field Incident Escalated [Ticket: {$ticketNo}]: {$validated['incident_type']}",
                'current_status' => $status,
                'latitude' => $originPort?->latitude ?? -6.1050,
                'longitude' => $originPort?->longitude ?? 106.8847,
                'operator_id' => $operatorProfile->id,
                'event_timestamp' => now(),
            ]);

            WaNotificationService::notifyBookingStatusUpdated(
                $booking,
                "Field Hold Notice ({$validated['incident_type']})",
                "Ticket: {$ticketNo}"
            );
        }

        return redirect()->route('operator.incidents.index')
            ->with('success', "Incident ticket {$ticketNo} filed and escalated to Admin Governance.");
    }

    /**
     * Display a specific incident ticket.
     */
    public function show(string $id)
    {
        $profile = Auth::guard('operator')->user()?->operatorProfile;

        $incident = OpsIncidentEscalation::with(['cargoBooking.route', 'reporter.user'])
            ->where(function ($query) use ($profile): void {
                if ($profile?->id) {
                    $query->orWhere('reporter_operator_id', $profile->id);
                }
                $query->orWhereHas('cargoBooking', fn ($bookingQuery) => $bookingQuery->forOperatorHub($profile));
            })
            ->findOrFail($id);

        return view('operator.incident_escalations.show', [
            'role' => 'operator',
            'incident' => $incident,
        ]);
    }
}
