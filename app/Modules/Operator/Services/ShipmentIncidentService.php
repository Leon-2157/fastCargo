<?php

namespace App\Modules\Operator\Services;

use App\Modules\Shared\Models\AdmEscrowLedger;
use App\Modules\Shared\Models\CargoInspectionPhoto;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsIncidentEscalation;
use App\Modules\Shared\Models\OpsShipmentLeg;
use App\Modules\Shared\Models\OpsTrackingEvent;
use App\Modules\Shared\Models\User;
use App\Modules\Shared\Services\AuditLogService;
use App\Modules\Shared\Services\CargoPhotoService;
use App\Modules\Shared\Services\ShipmentEta;
use App\Modules\Shared\WhatsApp\WaNotificationService;
use App\Notifications\ShipmentStatusNotification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ShipmentIncidentService
{
    public const TERMINAL_STATUSES = ['DRAFT', 'DELIVERED', 'CANCELLED', 'FAILED'];

    public function file(Request $request, User $operator): OpsIncidentEscalation
    {
        $validated = $request->validate([
            'cargo_booking_id' => 'required|uuid',
            'incident_type' => ['required', Rule::in(OpsIncidentEscalation::OPERATOR_TYPES)],
            'severity' => 'nullable|in:LOW,MEDIUM,HIGH',
            'requested_amount' => 'nullable|numeric|min:0|max:999999999999',
            'description' => 'required|string|max:5000',
            'photo' => 'nullable|file|mimes:jpg,jpeg,png,webp|max:2048',
        ]);

        $ticketNo = 'ESC-'.now()->format('Ymd').'-'.Str::upper(Str::random(8));
        $photoPath = null;
        try {
            [$incident, $booking, $event] = DB::transaction(function () use ($request, $validated, $ticketNo, $operator, &$photoPath): array {
                $profile = $operator->operatorProfile;
                $booking = OpsCargoBooking::forOperatorCountry($profile)->paidSettled()
                    ->with(['shipper', 'invoices', 'originHub', 'route.originPort', 'shipmentLegs.fromHub', 'shipmentLegs.toHub'])
                    ->lockForUpdate()->findOrFail($validated['cargo_booking_id']);
                if (! $this->canReport($booking)) {
                    throw ValidationException::withMessages([
                        'cargo_booking_id' => __('This shipment is unavailable for incident reporting.'),
                    ]);
                }

                $type = $validated['incident_type'];
                $incident = OpsIncidentEscalation::create([
                    'incident_ticket_no' => $ticketNo,
                    'cargo_booking_id' => $booking->id,
                    'reporter_operator_id' => $profile->id,
                    'reported_by_role' => 'OPERATOR',
                    'incident_type' => $type,
                    'severity' => $validated['severity'] ?? 'MEDIUM',
                    'detected_at' => now(),
                    'requested_amount' => $validated['requested_amount'] ?? 0,
                    'sla_response_minutes' => match ($type) {
                        'SLA_BREACH' => 30,
                        'WEATHER_HOLD', 'WEATHER_DELAY' => 60,
                        'FIELD_COST' => 120,
                        default => 240,
                    },
                    'approval_status' => OpsIncidentEscalation::STATUS_PENDING_REVIEW,
                    'claim_description' => $validated['description'],
                ]);
                $activeLeg = $booking->shipmentLegs->first(fn (OpsShipmentLeg $leg): bool => in_array($leg->status, [
                    OpsShipmentLeg::STATUS_IN_TRANSIT, OpsShipmentLeg::STATUS_ARRIVED_HUB, OpsShipmentLeg::STATUS_ASSIGNED,
                ], true));
                if ($request->hasFile('photo')) {
                    $photoPath = app(CargoPhotoService::class)->storeCompressedPhoto(
                        $request->file('photo'), $booking, $operator, CargoInspectionPhoto::STAGE_INCIDENT,
                        $activeLeg?->id, $ticketNo
                    )->storage_path;
                }
                $before = $booking->cargo_status;
                $event = in_array($type, ['DAMAGE_CLAIM', 'WEATHER_HOLD'], true)
                    ? $this->holdShipment($booking, $incident, $operator)
                    : null;
                if ($event === null) {
                    $this->recordIncident($booking, $incident, $operator);
                }
                if ($event && $booking->current_eta_at) {
                    app(ShipmentEta::class)->record($booking, null, 'Shipment held pending incident review', 'incident', $operator);
                }
                if ($type === 'SCHEDULE_CHANGE') {
                    app(ShipmentEta::class)->recalculate($booking->id, 'Schedule change reported', 'incident');
                }
                AuditLogService::record('INCIDENT_FILED', 'OpsIncidentEscalation', $incident->id, ['cargo_status' => $before], [
                    'booking_id' => $booking->id,
                    'cargo_status' => $booking->cargo_status,
                    'incident_type' => $type,
                ], $request, $operator, 'OPERATOR');

                return [$incident, $booking, $event];
            });
        } catch (Throwable $error) {
            if ($photoPath) {
                Storage::disk('local')->delete($photoPath);
            }

            throw $error;
        }

        $this->notifyIncident($incident, $booking, $event);

        return $incident;
    }

    public function canReport(OpsCargoBooking $booking): bool
    {
        return ! in_array($booking->cargo_status, self::TERMINAL_STATUSES, true)
            && ! $booking->invoices->contains(fn ($invoice): bool => $invoice->isRefundedOrPartial());
    }

    private function holdShipment(OpsCargoBooking $booking, OpsIncidentEscalation $incident, User $operator): OpsTrackingEvent
    {
        $status = $incident->incident_type === 'DAMAGE_CLAIM' || $booking->cargo_status === OpsCargoBooking::STATUS_CLAIM_HOLD
            ? OpsCargoBooking::STATUS_CLAIM_HOLD
            : OpsCargoBooking::STATUS_WEATHER_HOLD;
        $booking->update(['cargo_status' => $status]);
        $booking->shipmentLegs()->whereNull('sla_paused_at')
            ->whereNotIn('status', [OpsShipmentLeg::STATUS_COMPLETED, OpsShipmentLeg::STATUS_HANDED_OVER, OpsShipmentLeg::STATUS_CANCELLED, OpsShipmentLeg::STATUS_FAILED])
            ->update(['sla_paused_at' => now()]);
        $booking->escrowLedger()
            ->whereIn('escrow_status', [AdmEscrowLedger::STATUS_HELD_IN_ESCROW, AdmEscrowLedger::STATUS_PARTIALLY_RELEASED])
            ->update(['escrow_status' => AdmEscrowLedger::STATUS_DISPUTE_FROZEN]);

        return $this->recordIncident($booking, $incident, $operator);
    }

    private function recordIncident(OpsCargoBooking $booking, OpsIncidentEscalation $incident, User $operator): OpsTrackingEvent
    {
        return OpsTrackingEvent::create([
            'cargo_booking_id' => $booking->id,
            'event_type' => 'incident_reported',
            'source' => 'operator',
            'actor_role' => 'operator',
            'actor_user_id' => $operator->id,
            'event_name' => __('Field incident reported for shipment :tracking (ticket :ticket).', [
                'tracking' => $booking->tracking_number, 'ticket' => $incident->incident_ticket_no,
            ]),
            'current_status' => $booking->cargo_status,
            'operator_id' => $incident->reporter_operator_id,
            'event_timestamp' => now(),
        ]);
    }

    private function notifyIncident(OpsIncidentEscalation $incident, OpsCargoBooking $booking, ?OpsTrackingEvent $event): void
    {
        User::where('user_type', 'ADMIN_USER')->where('status', 'ACTIVE')->each(function (User $admin) use ($incident, $booking): void {
            try {
                $admin->notify(new ShipmentStatusNotification(
                    $booking->tracking_number, $incident->incident_type, __('New field incident', [], $admin->locale),
                    __('Review incident :ticket.', ['ticket' => $incident->incident_ticket_no], $admin->locale),
                    route('admin.incidents.show', $incident->id, false)
                ));
            } catch (Throwable $error) {
                Log::warning('Admin incident notification failed', ['incident_id' => $incident->id, 'error' => $error->getMessage()]);
            }
        });

        if ($event) {
            try {
                $booking->shipper?->notify(new ShipmentStatusNotification(
                    $booking->tracking_number, $booking->cargo_status, __('Shipment placed on hold'),
                    $event->event_name, route('customer.bookings.show', $booking->id, false)
                ));
                WaNotificationService::notifyBookingStatusUpdated($booking, $event->event_name);
            } catch (Throwable $error) {
                Log::warning('Shipment hold notification failed', ['incident_id' => $incident->id, 'error' => $error->getMessage()]);
            }
        }
    }
}
