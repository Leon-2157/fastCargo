<?php

namespace App\Modules\Shared\Services;

use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsManifest;
use App\Modules\Shared\Models\OpsShipmentLeg;
use App\Modules\Shared\Models\User;
use App\Notifications\ShipmentEtaNotification;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ShipmentEta
{
    public const REASON = ['required', 'string', 'max:500'];

    public static function summary(OpsCargoBooking $booking): array
    {
        $original = $booking->original_eta_at;
        $current = $booking->current_eta_at;
        $seconds = $original && $current ? max(0, $current->timestamp - $original->timestamp) : null;
        $severity = match (true) {
            $seconds === null, $seconds === 0 => null,
            $seconds <= config('shipment.delay_low_hours') * 3600 => 'LOW',
            $seconds <= config('shipment.delay_medium_hours') * 3600 => 'MEDIUM',
            default => 'HIGH',
        };

        return ['original_eta_at' => $original, 'current_eta_at' => $current,
            'eta_status' => $current ? 'ESTIMATED' : 'AWAITING_CONFIRMATION',
            'delay_seconds' => $seconds, 'delayed' => $seconds === null ? null : $seconds > 0,
            'delay_severity' => $severity, 'eta_reason' => $booking->eta_reason,
            'eta_source' => $booking->eta_source, 'eta_revised_at' => $booking->eta_revised_at];
    }

    public function correct(User $operator, string $id, ?CarbonImmutable $eta, string $reason): OpsCargoBooking
    {
        $reason = trim($reason);
        if ($reason === '' || mb_strlen($reason) > 500) {
            throw ValidationException::withMessages(['reason' => __('eta_check.reason_required')]);
        }

        return DB::transaction(function () use ($operator, $id, $eta, $reason): OpsCargoBooking {
            $booking = $this->bookingForCorrection($operator, $id, lock: true);
            if ($eta && $eta->utc()->startOfSecond()->lte(now()->startOfSecond())) {
                throw ValidationException::withMessages(['eta' => __('eta_check.future_required')]);
            }
            $this->record($booking, $eta, $reason, 'operator', $operator);

            return $booking;
        }, 3);
    }

    public function bookingForCorrection(User $operator, string $id, bool $lock = false): OpsCargoBooking
    {
        abort_unless($operator->isOperator() && $operator->operatorProfile?->country_code, 403);

        $query = OpsCargoBooking::forOperatorCountry($operator->operatorProfile);
        $booking = ($lock ? $query->lockForUpdate() : $query)->findOrFail($id);
        abort_if(in_array($booking->cargo_status, OpsCargoBooking::INACTIVE, true), 422);

        return $booking;
    }

    public function manifestChanged(OpsManifest $manifest): void
    {
        $ids = $manifest->shipmentLegs()->pluck('cargo_booking_id')
            ->merge($manifest->manifestItems()->pluck('cargo_booking_id'))->unique()->sort();
        foreach ($ids as $id) {
            $this->recalculate($id, 'Manifest schedule updated', 'manifest', $manifest);
        }
    }

    public function recalculate(string $id, string $reason, string $source, ?OpsManifest $changedManifest = null): void
    {
        DB::transaction(function () use ($id, $reason, $source, $changedManifest): void {
            $booking = OpsCargoBooking::with(['shipmentLegs.manifest'])->lockForUpdate()->findOrFail($id);
            if (in_array($booking->cargo_status, OpsCargoBooking::INACTIVE, true)) {
                return;
            }
            $eta = $this->estimate($booking, $changedManifest);
            $this->record($booking, $eta, $reason, $source);
        }, 3);
    }

    private function estimate(OpsCargoBooking $booking, ?OpsManifest $changedManifest): ?CarbonImmutable
    {
        if ($booking->shipmentLegs->isEmpty() || $booking->isExecutionHalted() || $booking->cargo_status === 'CUSTOMS_HOLD') {
            return null;
        }
        $time = CarbonImmutable::now();
        $matchedManifest = $changedManifest === null;
        foreach ($booking->shipmentLegs as $leg) {
            $manifest = $leg->manifest;
            if ($changedManifest && ($manifest?->id === $changedManifest->id
                || (! $manifest && $leg->from_hub_id === $changedManifest->origin_port_id
                    && $leg->to_hub_id === $changedManifest->destination_port_id
                    && $leg->transport_mode === $changedManifest->transport_mode))) {
                $matchedManifest = true;
                $manifest = $changedManifest;
            }
            if (in_array($leg->status, [OpsShipmentLeg::STATUS_COMPLETED, OpsShipmentLeg::STATUS_HANDED_OVER, OpsShipmentLeg::STATUS_ARRIVED_HUB], true)) {
                continue;
            }
            if (in_array($leg->status, [OpsShipmentLeg::STATUS_FAILED, OpsShipmentLeg::STATUS_CANCELLED], true)) {
                return null;
            }
            if ($manifest) {
                $departure = $manifest->plannedDeparture();
                $arrival = $manifest->plannedArrival();
                $underway = $leg->status === OpsShipmentLeg::STATUS_IN_TRANSIT;
                if (! $arrival || ! $departure || $arrival->lte($departure) || $arrival->lt($time)
                    || (! $underway && $departure->lt($time))) {
                    return null;
                }
                $time = $arrival->toImmutable();

                continue;
            }
            if (! $leg->estimated_duration_seconds) {
                return null;
            }
            if ($leg->departed_at) {
                $arrival = $leg->departed_at->toImmutable()->addSeconds($leg->estimated_duration_seconds);
                if ($arrival->lt($time)) {
                    return null;
                }
                $time = $arrival;
            } else {
                $time = $time->addSeconds($leg->estimated_duration_seconds);
            }
        }

        return $matchedManifest ? $time : null;
    }

    public function record(OpsCargoBooking $booking, ?CarbonImmutable $eta, string $reason, string $source, ?User $operator = null): void
    {
        $old = $booking->current_eta_at;
        $eta = $eta?->utc()->startOfSecond();
        if ($old?->timestamp === $eta?->timestamp && $booking->eta_reason === $reason && $booking->eta_source === $source) {
            return;
        }
        $previousKnown = $booking->last_known_eta_at ?? $old;
        $revisionTime = now();
        $before = [
            'current_eta_at' => $old?->toIso8601String(),
            'reason' => $booking->eta_reason,
            'source' => $booking->eta_source,
            'revised_at' => $booking->eta_revised_at?->toIso8601String(),
        ];
        $booking->update([
            'current_eta_at' => $eta,
            'eta_reason' => $reason,
            'eta_source' => $source,
            'eta_revised_at' => $revisionTime,
            'last_known_eta_at' => $eta ?? $previousKnown,
        ]);
        AuditLogService::record('SHIPMENT_ETA_CHANGED', 'OpsCargoBooking', $booking->id, $before, [
            'current_eta_at' => $eta?->toIso8601String(),
            'reason' => $reason,
            'source' => $source,
            'revised_at' => $revisionTime->toIso8601String(),
        ], actor: $operator, actorType: $operator ? 'OPERATOR' : 'SYSTEM');

        $customer = $booking->shipper;
        $baseline = $booking->original_eta_at?->timestamp;
        $limit = config('shipment.delay_notification_hours') * 3600;
        $crossed = $eta && $baseline !== null && $eta->timestamp - $baseline > $limit
            && ! $booking->delay_notification_sent;
        $timezone = $customer ? app(UserTimezoneService::class)->resolve($customer) : config('app.timezone');
        $dateChanged = $previousKnown && $eta && $previousKnown->tz($timezone)->toDateString() !== $eta->tz($timezone)->toDateString();
        if ($customer && ($crossed || $dateChanged)) {
            if ($crossed) {
                $booking->update(['delay_notification_sent' => true]);
            }
            DB::afterCommit(fn () => $customer->notify(new ShipmentEtaNotification(
                $booking->tracking_number, $booking->cargo_status, 'Shipment arrival estimate updated',
                $eta->tz($timezone)->format('d M Y H:i T'), route('customer.tracking.show', $booking->id, false)
            )));
        }
    }
}
