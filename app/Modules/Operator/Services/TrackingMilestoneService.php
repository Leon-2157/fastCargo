<?php

namespace App\Modules\Operator\Services;

use App\Modules\Shared\Models\AdmInvoice;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsShipmentLeg;
use App\Modules\Shared\Models\OpsTrackingEvent;
use App\Modules\Shared\Models\User;
use App\Modules\Shared\Services\AuditLogService;
use App\Modules\Shared\Services\CustomsDocumentPrerequisite;
use App\Modules\Shared\WhatsApp\WaNotificationService;
use App\Notifications\ShipmentStatusNotification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

class TrackingMilestoneService
{
    public const UNAVAILABLE_STATUSES = ['DRAFT', 'DELIVERED', 'CANCELLED', 'FAILED', 'CLAIM_HOLD', 'WEATHER_HOLD', 'CUSTOMS_HOLD'];

    public function record(Request $request, User $operator, string $id): ?OpsTrackingEvent
    {
        $validated = $request->validate([
            'event_name' => 'required|string|max:255',
            'event_type' => 'prohibited',
            'pickup_cycle' => 'prohibited',
            'outcome' => 'prohibited',
            'ready_for_pickup_at' => 'prohibited',
            'actual_pickup_at' => 'prohibited',
            'current_status' => 'nullable|string|max:50',
            'latitude' => 'nullable|required_with:longitude|numeric|between:-90,90',
            'longitude' => 'nullable|required_with:latitude|numeric|between:-180,180',
            'event_timestamp' => ['nullable', 'date', 'regex:/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d{1,6})?(?:Z|[+-]\d{2}:\d{2})$/D'],
            'location_name' => ['nullable', 'string', 'max:255'],
        ]);

        $milestone = DB::transaction(function () use ($request, $validated, $operator, $id): ?array {
            $booking = OpsCargoBooking::forOperatorCountry($operator->operatorProfile)
                ->with(['shipper', 'escrowLedger', 'invoices', 'shipmentLegs'])
                ->lockForUpdate()->findOrFail($id);
            if (in_array($booking->cargo_status, self::UNAVAILABLE_STATUSES, true)
                || $booking->escrowLedger?->isFrozenOrRefunded()
                || ! $booking->invoices->contains('payment_status', AdmInvoice::STATUS_PAID_SETTLED)
                || $booking->invoices->contains(fn ($invoice) => $invoice->isRefundedOrPartial())
                || $booking->shipmentLegs->contains(fn ($leg) => $leg->status === OpsShipmentLeg::STATUS_FAILED || $leg->customs_status === 'CUSTOMS_HOLD')) {
                return null;
            }
            app(CustomsDocumentPrerequisite::class)->assertReady($booking);

            if (($validated['current_status'] ?? $booking->cargo_status) !== $booking->cargo_status) {
                throw ValidationException::withMessages([
                    'current_status' => __('Use leg execution to change the shipment status.'),
                ]);
            }

            $event = OpsTrackingEvent::create([
                'cargo_booking_id' => $booking->id,
                'event_type' => 'manual_milestone',
                'event_name' => $validated['event_name'],
                'source' => 'operator',
                'actor_role' => 'operator',
                'actor_user_id' => $operator->id,
                'location_source' => isset($validated['latitude']) || isset($validated['location_name']) ? 'operator_report' : null,
                'location_name' => $validated['location_name'] ?? null,
                'current_status' => $booking->cargo_status,
                'latitude' => $validated['latitude'] ?? null,
                'longitude' => $validated['longitude'] ?? null,
                'operator_id' => $operator->operatorProfile?->id,
                'event_timestamp' => isset($validated['event_timestamp']) ? Date::parse($validated['event_timestamp'])->utc() : now(),
            ]);
            AuditLogService::record('TRACKING_MILESTONE_LOGGED', 'OpsCargoBooking', $booking->id, null, [
                'event_id' => $event->id,
                'cargo_status' => $booking->cargo_status,
            ], $request, $operator, 'OPERATOR');

            return [$booking, $event];
        }, 3);
        if ($milestone === null) {
            return null;
        }
        [$booking, $event] = $milestone;

        try {
            $booking->shipper?->notify(new ShipmentStatusNotification(
                $booking->tracking_number, $booking->cargo_status, __('Shipment milestone recorded'),
                $event->description(), route('customer.bookings.show', $booking->id, false)
            ));
            WaNotificationService::notifyBookingStatusUpdated($booking, $event->description());
        } catch (Throwable $error) {
            Log::warning('Tracking milestone notification failed', ['booking_id' => $booking->id, 'error' => $error->getMessage()]);
        }

        return $event;
    }
}
