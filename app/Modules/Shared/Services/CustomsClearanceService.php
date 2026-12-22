<?php

namespace App\Modules\Shared\Services;

use App\Jobs\SendWhatsAppNotification;
use App\Modules\Shared\Models\AdmInvoice;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsOperatorProfile;
use App\Modules\Shared\Models\OpsShipmentLeg;
use App\Modules\Shared\Models\OpsTrackingEvent;
use App\Modules\Shared\WhatsApp\WaGatewayClient;
use App\Modules\Shared\WhatsApp\WaNotificationService;
use App\Notifications\CustomsHoldNotification;
use App\Notifications\ShipmentStatusNotification;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class CustomsClearanceService
{
    public function update(OpsShipmentLeg $leg, array $data, ?OpsOperatorProfile $actor = null): void
    {
        DB::transaction(function () use ($leg, $data, $actor): void {
            $booking = $leg->cargo_booking_id
                ? OpsCargoBooking::with(['shipper', 'originHub', 'destinationHub', 'route.originPort', 'route.destinationPort'])
                    ->lockForUpdate()
                    ->find($leg->cargo_booking_id)
                : null;
            $leg = OpsShipmentLeg::with(['fromHub', 'toHub'])->lockForUpdate()->findOrFail($leg->id);
            if (in_array($leg->status, [OpsShipmentLeg::STATUS_COMPLETED, OpsShipmentLeg::STATUS_CANCELLED, OpsShipmentLeg::STATUS_FAILED], true)) {
                throw ValidationException::withMessages(['customs_status' => __('This leg cannot be updated.')]);
            }

            if ($actor && ! $booking?->invoices()->where('payment_status', AdmInvoice::STATUS_PAID_SETTLED)->exists()) {
                throw ValidationException::withMessages(['customs_status' => __('Customs clearance requires a paid shipment.')]);
            }

            if ($booking && in_array($booking->cargo_status, [OpsCargoBooking::STATUS_DELIVERED, OpsCargoBooking::STATUS_CANCELLED, OpsCargoBooking::STATUS_FAILED], true)) {
                throw ValidationException::withMessages(['customs_status' => __('Customs status cannot be updated for terminal shipments.')]);
            }

            $now = now();
            $holding = $data['customs_status'] === 'CUSTOMS_HOLD';
            if (! $holding) {
                app(CustomsDocumentPrerequisite::class)->assertReady($booking);
            }
            $wasHeld = $leg->customs_status === 'CUSTOMS_HOLD';
            $otherHold = in_array($booking?->cargo_status, [OpsCargoBooking::STATUS_WEATHER_HOLD, OpsCargoBooking::STATUS_CLAIM_HOLD], true);
            $newHold = $holding && ! $wasHeld;
            $nextCustomsStatus = $holding ? 'CUSTOMS_HOLD' : ($wasHeld || $leg->customs_status === 'RELEASED' ? 'RELEASED' : 'GREEN_CLEARED');

            $before = [
                'customs_status' => $leg->customs_status,
                'customs_reference' => $leg->customs_reference,
                'customs_notes' => $leg->customs_notes,
                'booking_cargo_status' => $booking?->cargo_status,
            ];

            $leg->fill([
                'customs_status' => $nextCustomsStatus,
                'customs_reference' => $data['customs_reference'] ?? $leg->customs_reference,
                'customs_notes' => $data['customs_notes'] ?? null,
                'customs_cleared_at' => $holding ? null : $now,
            ]);
            if ($holding) {
                $leg->sla_paused_at ??= $now;
            } elseif ($wasHeld && ! $otherHold && $leg->sla_paused_at) {
                $leg->sla_due_at = $leg->sla_due_at?->addSeconds((int) max(0, $leg->sla_paused_at->diffInSeconds($now, false)));
                $leg->sla_paused_at = null;
            }

            $leg->save();

            $actorUser = $actor?->user ?? Auth::guard('operator')->user() ?? Auth::user();
            $releasedFromHold = false;
            if ($booking) {
                if ($holding) {
                    if (! $otherHold) {
                        $booking->update(['cargo_status' => 'CUSTOMS_HOLD']);
                    }
                } elseif ($booking->cargo_status === 'CUSTOMS_HOLD') {
                    $otherHeld = $booking->shipmentLegs()
                        ->where('id', '!=', $leg->id)
                        ->where('customs_status', 'CUSTOMS_HOLD')
                        ->whereNotIn('status', [OpsShipmentLeg::STATUS_COMPLETED, OpsShipmentLeg::STATUS_CANCELLED, OpsShipmentLeg::STATUS_FAILED])
                        ->exists();

                    if (! $otherHeld) {
                        $booking->update(['cargo_status' => $this->resolveRestoredBookingStatus($booking, $leg)]);
                        $releasedFromHold = $wasHeld;
                    }
                }

                $refSuffix = filled($leg->customs_reference) ? " [Ref: {$leg->customs_reference}]" : '';
                $notesSuffix = filled($leg->customs_notes) ? ": {$leg->customs_notes}" : '';
                $eventName = match ($nextCustomsStatus) {
                    'CUSTOMS_HOLD' => "Customs Hold on Leg #{$leg->sequence_order} ({$leg->leg_type}){$refSuffix}{$notesSuffix}",
                    'RELEASED' => "Customs Hold Released on Leg #{$leg->sequence_order} ({$leg->leg_type}){$refSuffix}",
                    default => "Customs Cleared on Leg #{$leg->sequence_order} ({$leg->leg_type}){$refSuffix}",
                };

                OpsTrackingEvent::create([
                    'cargo_booking_id' => $booking->id,
                    'event_type' => 'customs_clearance',
                    'source' => 'administrative',
                    'actor_role' => $actorUser ? ($actorUser->isAdmin() ? 'admin' : 'operator') : 'system',
                    'actor_user_id' => $actorUser?->id,
                    'event_name' => $eventName,
                    'current_status' => (string) $booking->cargo_status,
                    'operator_id' => $actor?->id ?? Auth::guard('operator')->user()?->operatorProfile?->id,
                    'event_timestamp' => $now,
                ]);
            }

            AuditLogService::record(
                'CUSTOMS_CLEARANCE_UPDATED',
                'OpsShipmentLeg',
                $leg->id,
                $before,
                [
                    'customs_status' => $leg->customs_status,
                    'customs_reference' => $leg->customs_reference,
                    'customs_notes' => $leg->customs_notes,
                    'booking_cargo_status' => $booking?->cargo_status,
                    'tracking_number' => $booking?->tracking_number,
                ],
                null,
                $actorUser,
                'OPERATOR'
            );

            if ($newHold) {
                DB::afterCommit(fn () => $this->notifyCustomer($leg));
            } elseif ($releasedFromHold && $booking) {
                DB::afterCommit(fn () => $this->notifyCustomerReleased($booking, $leg));
            }
        });
    }

    private function resolveRestoredBookingStatus(OpsCargoBooking $booking, OpsShipmentLeg $leg): string
    {
        $inTransitLeg = $booking->shipmentLegs()
            ->where('status', OpsShipmentLeg::STATUS_IN_TRANSIT)
            ->orderByDesc('sequence_order')
            ->first();

        if ($inTransitLeg) {
            return match ($inTransitLeg->leg_type) {
                OpsShipmentLeg::TYPE_FIRST_MILE => $booking->actual_pickup_at
                    ? OpsCargoBooking::STATUS_PICKED_UP : OpsCargoBooking::STATUS_BOOKED,
                OpsShipmentLeg::TYPE_INTERNATIONAL_LINEHAUL => OpsCargoBooking::STATUS_SAILING,
                OpsShipmentLeg::TYPE_LAST_MILE => 'OUT_FOR_DELIVERY',
                default => OpsCargoBooking::STATUS_IN_TRANSIT,
            };
        }

        if ($leg->leg_type === OpsShipmentLeg::TYPE_INTERNATIONAL_LINEHAUL
            && in_array($leg->status, [OpsShipmentLeg::STATUS_ARRIVED_HUB, OpsShipmentLeg::STATUS_COMPLETED], true)) {
            return 'CUSTOMS_CLEARED';
        }

        if ($booking->shipmentLegs()->where('status', OpsShipmentLeg::STATUS_COMPLETED)->exists()) {
            $hasBeyondFirstMile = $booking->shipmentLegs()
                ->where('leg_type', '!=', OpsShipmentLeg::TYPE_FIRST_MILE)
                ->whereIn('status', [OpsShipmentLeg::STATUS_COMPLETED, OpsShipmentLeg::STATUS_ARRIVED_HUB])
                ->exists();

            return $hasBeyondFirstMile
                ? OpsCargoBooking::STATUS_IN_TRANSIT
                : OpsCargoBooking::STATUS_GATE_IN;
        }

        return $booking->actual_pickup_at ? OpsCargoBooking::STATUS_PICKED_UP : OpsCargoBooking::STATUS_BOOKED;
    }

    private function notifyCustomer(OpsShipmentLeg $leg): void
    {
        $booking = $leg->cargoBooking;
        $user = $booking?->shipper;
        if (! $user) {
            return;
        }

        try {
            $url = route('customer.bookings.show', $booking->id).'#customs';
            $message = __('Customs placed shipment :tracking on hold.', ['tracking' => $booking->tracking_number], $user->locale);
            $user->notify(new CustomsHoldNotification($booking->tracking_number, $message, $url, $user->locale));

            $phone = WaGatewayClient::normalizePhone((string) $user->phone);
            if (strlen($phone) >= 8 && $user->notificationChannelEnabled('whatsapp')) {
                SendWhatsAppNotification::dispatch($phone, $message."\n".$url, 'customs_hold');
            }
        } catch (\Throwable $e) {
            Log::warning('Customer customs hold notification failed', ['error' => $e->getMessage()]);
        }
    }

    private function notifyCustomerReleased(OpsCargoBooking $booking, OpsShipmentLeg $leg): void
    {
        $user = $booking->shipper;
        if (! $user) {
            return;
        }

        try {
            $url = route('customer.bookings.show', $booking->id).'#customs';
            $title = __('Customs Hold Released', [], $user->locale);
            $message = __('Customs released the hold on shipment :tracking (leg #:sequence).', [
                'tracking' => $booking->tracking_number,
                'sequence' => $leg->sequence_order,
            ], $user->locale);
            $user->notify((new ShipmentStatusNotification(
                $booking->tracking_number,
                'CUSTOMS_RELEASED',
                $title,
                $message,
                $url
            ))->locale($user->locale));

            WaNotificationService::notifyBookingStatusUpdated($booking, $title);
        } catch (\Throwable $e) {
            Log::warning('Customer customs release notification failed', ['error' => $e->getMessage()]);
        }
    }
}
