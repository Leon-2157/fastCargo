<?php

namespace App\Modules\Operator\Services;

use App\Modules\Shared\Models\AdmEscrowLedger;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsIncidentEscalation;
use App\Modules\Shared\Models\OpsManifest;
use App\Modules\Shared\Models\OpsOperatorProfile;
use App\Modules\Shared\Models\OpsShipmentLeg;
use App\Modules\Shared\Models\OpsTrackingEvent;
use App\Modules\Shared\Models\User;
use App\Modules\Shared\Services\AuditLogService;
use App\Modules\Shared\Services\LiveTelemetryCacheService;
use App\Modules\Shared\WhatsApp\WaNotificationService;
use App\Notifications\ShipmentStatusNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ManifestSealService
{
    public function requiresIsoContainer(OpsManifest $manifest): bool
    {
        if ($manifest->transport_mode) {
            return $manifest->transport_mode === 'SEA';
        }

        return $manifest->manifestItems->contains(fn ($item) => ($item->shipmentLeg?->transport_mode ?? $item->cargoBooking?->route?->transport_mode) === 'SEA');
    }

    public function verify(OpsManifest $manifest, OpsOperatorProfile $actor, string $serial, bool $damaged): string
    {
        return DB::transaction(function () use ($manifest, $actor, $serial, $damaged): string {
            $locked = OpsManifest::query()->lockForUpdate()->findOrFail($manifest->id);
            if (! in_array($locked->status, [OpsManifest::STATUS_ARRIVED, OpsManifest::STATUS_UNLOADED], true)
                || $locked->seal_status !== 'SEALED_INTACT' || ! $locked->origin_seal_number) {
                throw ValidationException::withMessages(['arrival_seal_number' => __('This manifest is unavailable for arrival seal verification.')]);
            }

            $normalizedSerial = strtoupper(trim($serial));
            $matched = ! $damaged && strtoupper((string) $locked->origin_seal_number) === $normalizedSerial;
            $nextSealStatus = $matched ? 'VERIFIED_MATCH' : 'SEAL_TAMPER_ALERT';
            $locked->update([
                'arrival_seal_number' => $normalizedSerial,
                'seal_status' => $nextSealStatus,
            ]);

            if (! $matched) {
                $this->report($locked, $actor, $damaged);
            } else {
                $actor->loadMissing('user');
                AuditLogService::record(
                    'ARRIVAL_SEAL_VERIFIED',
                    'OpsManifest',
                    $locked->id,
                    ['seal_status' => 'SEALED_INTACT'],
                    ['seal_status' => 'VERIFIED_MATCH', 'arrival_seal_number' => $normalizedSerial],
                    request(),
                    $actor->user,
                    'OPERATOR'
                );
            }

            return $nextSealStatus;
        });
    }

    private function report(OpsManifest $manifest, OpsOperatorProfile $actor, bool $damaged): void
    {
        $actor->loadMissing('user');
        $manifest->loadMissing([
            'originPort',
            'destinationPort',
            'manifestItems.cargoBooking.shipper',
            'manifestItems.cargoBooking.escrowLedger',
            'manifestItems.cargoBooking.shipmentLegs',
        ]);
        $notes = "Manifest {$manifest->manifest_number}, origin seal {$manifest->origin_seal_number}, arrival seal {$manifest->arrival_seal_number}.";
        if ($damaged) {
            $notes .= ' Seal reported damaged on arrival.';
        }

        $now = now();

        foreach ($manifest->manifestItems->pluck('cargoBooking')->filter()->unique('id') as $booking) {
            $previousBookingStatus = $booking->cargo_status;
            if (! in_array($booking->cargo_status, [
                OpsCargoBooking::STATUS_DELIVERED,
                OpsCargoBooking::STATUS_CANCELLED,
                OpsCargoBooking::STATUS_FAILED,
            ], true)) {
                $booking->update(['cargo_status' => OpsCargoBooking::STATUS_CLAIM_HOLD]);
            }

            OpsShipmentLeg::where('cargo_booking_id', $booking->id)
                ->whereNotIn('status', [
                    OpsShipmentLeg::STATUS_COMPLETED,
                    OpsShipmentLeg::STATUS_FAILED,
                    OpsShipmentLeg::STATUS_CANCELLED,
                ])
                ->whereNull('sla_paused_at')
                ->update(['sla_paused_at' => $now]);

            $escrow = AdmEscrowLedger::where('cargo_booking_id', $booking->id)->lockForUpdate()->first();
            if ($escrow && ! in_array($escrow->escrow_status, [
                AdmEscrowLedger::STATUS_REFUNDED,
                AdmEscrowLedger::STATUS_PARTIAL_REFUNDED,
                'PARTIALLY_REFUNDED',
                AdmEscrowLedger::STATUS_FULLY_SETTLED,
            ], true)) {
                $escrow->update(['escrow_status' => AdmEscrowLedger::STATUS_DISPUTE_FROZEN]);
            }

            OpsTrackingEvent::create([
                'cargo_booking_id' => $booking->id,
                'event_type' => 'manifest_seal_mismatch',
                'source' => 'operator',
                'actor_role' => 'operator',
                'actor_user_id' => $actor->user_id,
                'event_name' => __('Security Alert: Arrival seal mismatch/tamper on manifest :number (:arrival vs :origin)', [
                    'number' => $manifest->manifest_number,
                    'arrival' => $manifest->arrival_seal_number,
                    'origin' => $manifest->origin_seal_number,
                ]),
                'current_status' => OpsCargoBooking::STATUS_CLAIM_HOLD,
                ...OpsTrackingEvent::hubLocation($manifest->destinationPort),
                'operator_id' => $actor->id,
                'event_timestamp' => $now,
            ]);

            $incident = OpsIncidentEscalation::create([
                'incident_ticket_no' => 'SEAL-'.substr(hash('sha256', $manifest->id.$booking->id), 0, 22),
                'cargo_booking_id' => $booking->id,
                'reporter_operator_id' => $actor->id,
                'reported_by_role' => 'OPERATOR',
                'claim_category' => 'DAMAGE',
                'claim_description' => $notes,
                'incident_type' => 'SEAL_TAMPER_ALERT',
                'approval_status' => OpsIncidentEscalation::STATUS_PENDING_REVIEW,
                'admin_notes' => $notes,
            ]);

            AuditLogService::record(
                'SEAL_TAMPER_ALERT',
                'OpsManifest',
                $manifest->id,
                ['seal_status' => 'SEALED_INTACT', 'cargo_status' => $previousBookingStatus],
                [
                    'seal_status' => 'SEAL_TAMPER_ALERT',
                    'cargo_status' => $booking->cargo_status,
                    'cargo_booking_id' => $booking->id,
                    'incident_id' => $incident->id,
                    'escrow_status' => $escrow?->escrow_status,
                ],
                request(),
                $actor->user,
                'OPERATOR'
            );

            DB::afterCommit(function () use ($manifest, $booking, $incident, $notes): void {
                app(LiveTelemetryCacheService::class)->forgetBooking($booking->id);

                $countries = array_values(array_unique(array_filter([
                    strtoupper((string) ($manifest->originPort?->country_code ?? '')),
                    strtoupper((string) ($manifest->destinationPort?->country_code ?? '')),
                ])));

                $notifiedIds = [];
                User::query()->where('status', 'ACTIVE')
                    ->where(function ($query) use ($countries): void {
                        $query->whereNotNull('admin_role');
                        if ($countries !== []) {
                            $query->orWhereHas('operatorProfile', fn ($profile) => $profile
                                ->where('scope_level', OpsOperatorProfile::SCOPE_COUNTRY_OPERATOR)
                                ->whereIn('country_code', $countries));
                        }
                    })
                    ->each(function (User $user) use ($booking, $incident, $notes, &$notifiedIds): void {
                        if (isset($notifiedIds[$user->id])) {
                            return;
                        }
                        $notifiedIds[$user->id] = true;
                        $url = $user->admin_role
                            ? route('admin.incidents.show', $incident->id, false)
                            : route('operator.bookings.show', $booking->id, false);
                        $user->notify(new ShipmentStatusNotification(
                            $booking->tracking_number,
                            'SEAL_TAMPER_ALERT',
                            __('Arrival seal discrepancy'),
                            $notes,
                            $url
                        ));
                    });

                if ($booking->shipper) {
                    $booking->shipper->notify(new ShipmentStatusNotification(
                        $booking->tracking_number,
                        'SEAL_TAMPER_ALERT',
                        __('Security Seal Tamper Alert'),
                        __('Shipment :tracking has been placed on hold due to an arrival seal discrepancy on manifest :manifest.', [
                            'tracking' => $booking->tracking_number,
                            'manifest' => $manifest->manifest_number,
                        ]),
                        route('customer.bookings.show', $booking->id, false)
                    ));
                }

                WaNotificationService::notifyBookingStatusUpdated($booking, 'SEAL_TAMPER_ALERT', $notes);
            });
        }
    }
}
