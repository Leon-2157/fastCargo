<?php

namespace App\Modules\Admin\Services;

use App\Modules\Operator\Services\LegExecutionService;
use App\Modules\Shared\Models\AdmEscrowLedger;
use App\Modules\Shared\Models\AdmLegPayout;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsIncidentEscalation;
use App\Modules\Shared\Models\User;
use App\Modules\Shared\Services\AuditLogService;
use App\Modules\Shared\Services\ShipmentEta;
use App\Modules\Shared\Services\UserTimezoneService;
use App\Modules\Shared\WhatsApp\WaNotificationService;
use App\Notifications\ShipmentStatusNotification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class IncidentDecisionService
{
    public function applyDecision(Request $request, User $admin, string $id, string $status): OpsIncidentEscalation
    {
        $validated = $request->validate(['admin_notes' => ['nullable', 'string', 'max:1000']]);
        $bookingId = OpsIncidentEscalation::findOrFail($id)->cargo_booking_id;

        return DB::transaction(function () use ($request, $id, $bookingId, $status, $admin, $validated): OpsIncidentEscalation {
            $booking = OpsCargoBooking::lockForUpdate()->find($bookingId);
            $incident = OpsIncidentEscalation::lockForUpdate()->findOrFail($id);
            if (! $incident->isPending()) {
                throw ValidationException::withMessages(['incident' => __('This incident has already been decided.')]);
            }

            $payout = null;
            $approved = $status === OpsIncidentEscalation::STATUS_APPROVED_BY_ADMIN;
            if ($approved && $incident->incident_type === 'FIELD_COST' && $incident->requested_amount > 0) {
                if (! $booking || ! $incident->reporter_operator_id) {
                    throw ValidationException::withMessages(['incident' => __('A field cost payout requires a shipment and an operator.')]);
                }

                $payout = AdmLegPayout::create([
                    'cargo_booking_id' => $booking->id,
                    'incident_id' => $incident->id,
                    'operator_profile_id' => $incident->reporter_operator_id,
                    'payout_amount_idr' => $incident->requested_amount,
                    'settled_at' => now(),
                ]);
            }

            $before = $incident->only(['approval_status', 'admin_notes']);
            $noteValues = [
                'admin' => $admin->name,
                'timestamp' => app(UserTimezoneService::class)->format(now(), $admin, 'd M Y H:i T'),
            ];
            $noteHeader = $approved ? __('[Approved by :admin on :timestamp]', $noteValues) : __('[Rejected by :admin on :timestamp]', $noteValues);
            $customNote = trim((string) ($validated['admin_notes'] ?? ''));
            $incident->update([
                'approval_status' => $status,
                'admin_notes' => trim(implode("\n\n", array_filter([$incident->admin_notes, trim($noteHeader.' '.$customNote)]))),
            ]);

            if ($booking && in_array($booking->cargo_status, [OpsCargoBooking::STATUS_WEATHER_HOLD, OpsCargoBooking::STATUS_CLAIM_HOLD], true)) {
                $this->resolveShipmentHold($booking, $admin);
                if ($booking->current_eta_at === null && $booking->original_eta_at && ! $booking->isExecutionHalted() && $booking->cargo_status !== 'CUSTOMS_HOLD') {
                    app(ShipmentEta::class)->recalculate($booking->id, 'Shipment hold resolved', 'incident');
                }
            }

            $booking?->trackingEvents()->create([
                'event_type' => $approved ? 'incident_approved' : 'incident_rejected',
                'event_name' => $approved
                    ? __('tracking.incident_approved', ['ticket' => $incident->incident_ticket_no])
                    : __('tracking.incident_rejected', ['ticket' => $incident->incident_ticket_no]),
                'current_status' => $booking->cargo_status,
                'source' => 'administrative',
                'actor_role' => 'admin',
                'actor_user_id' => $admin->id,
                'event_timestamp' => now(),
            ]);

            AuditLogService::record($approved ? 'INCIDENT_APPROVED' : 'INCIDENT_REJECTED', 'ops_incident_escalations', $incident->id, $before,
                $incident->only(['incident_ticket_no', 'approval_status', 'admin_notes']) + ['payout_id' => $payout?->id], $request, $admin);

            DB::afterCommit(function () use ($incident, $status): void {
                WaNotificationService::notifyIncidentUpdate($incident, $status);
                if ($incident->reported_by_role === 'CUSTOMER' && $incident->cargoBooking?->shipper) {
                    $booking = $incident->cargoBooking;
                    $message = $status === OpsIncidentEscalation::STATUS_APPROVED_BY_ADMIN
                        ? __('Incident :ticket approved.', ['ticket' => $incident->incident_ticket_no])
                        : __('Incident :ticket rejected.', ['ticket' => $incident->incident_ticket_no]);
                    $booking->shipper->notify(new ShipmentStatusNotification($booking->tracking_number, $status,
                        __('Claim decision recorded'), $message, route('customer.bookings.show', $booking->id, false)));
                }
            });

            return $incident;
        }, 3);
    }

    private function resolveShipmentHold(OpsCargoBooking $booking, User $admin): void
    {
        if (OpsIncidentEscalation::where('cargo_booking_id', $booking->id)
            ->whereIn('approval_status', OpsIncidentEscalation::PENDING_STATUSES)
            ->whereIn('incident_type', ['WEATHER_HOLD', 'DAMAGE_CLAIM', 'CUSTOMER_CLAIM', 'SEAL_TAMPER_ALERT'])
            ->exists()) {
            return;
        }

        $escrow = $booking->escrowLedger()->lockForUpdate()->first();
        if ($escrow?->isRefunded() || ! $booking->invoices()->where('payment_status', 'PAID_SETTLED')->exists()) {
            return;
        }
        if ($escrow?->escrow_status === AdmEscrowLedger::STATUS_DISPUTE_FROZEN) {
            $escrow->update(['escrow_status' => match (true) {
                $escrow->milestone_3_released_at !== null => AdmEscrowLedger::STATUS_FULLY_SETTLED,
                $escrow->milestone_1_released_at !== null, $escrow->milestone_2_released_at !== null => AdmEscrowLedger::STATUS_PARTIALLY_RELEASED,
                default => AdmEscrowLedger::STATUS_HELD_IN_ESCROW,
            }]);
        }

        $now = now();
        $legs = $booking->shipmentLegs()->lockForUpdate()->get();
        $hasCustomsHold = $legs->contains('customs_status', 'CUSTOMS_HOLD');
        foreach ($legs->whereNotNull('sla_paused_at')->where('customs_status', '!=', 'CUSTOMS_HOLD') as $leg) {
            $leg->update([
                'sla_due_at' => $leg->sla_due_at?->addSeconds((int) max(0, $leg->sla_paused_at->diffInSeconds($now, false))),
                'sla_paused_at' => null,
            ]);
        }
        $previousStatus = $booking->trackingEvents()
            ->whereIn('current_status', ['BOOKED', 'PICKED_UP', 'GATE_IN', 'CUSTOMS_INSPECTION', 'IN_TRANSIT', 'SAILING', 'OUT_FOR_DELIVERY'])
            ->value('current_status');
        $booking->update(['cargo_status' => $hasCustomsHold ? 'CUSTOMS_HOLD' : ($previousStatus ?? OpsCargoBooking::STATUS_BOOKED)]);

        if (! $hasCustomsHold && app(LegExecutionService::class)->resumeHaltedBooking($booking, $admin)) {
            return;
        }

        $booking->trackingEvents()->create([
            'event_type' => 'incident_hold_resolved',
            'source' => 'administrative',
            'actor_role' => 'admin',
            'actor_user_id' => $admin->id,
            'event_name' => __('Incident hold resolved'),
            'current_status' => $booking->cargo_status,
            'event_timestamp' => $now,
        ]);
    }
}
