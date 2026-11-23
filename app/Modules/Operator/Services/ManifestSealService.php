<?php

namespace App\Modules\Operator\Services;

use App\Modules\Shared\Models\OpsIncidentEscalation;
use App\Modules\Shared\Models\OpsManifest;
use App\Modules\Shared\Models\OpsOperatorProfile;
use App\Modules\Shared\Models\User;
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

    public function verify(OpsManifest $manifest, OpsOperatorProfile $actor, string $serial, bool $damaged): void
    {
        DB::transaction(function () use ($manifest, $actor, $serial, $damaged): void {
            $locked = OpsManifest::query()->lockForUpdate()->findOrFail($manifest->id);
            if (! in_array($locked->status, [OpsManifest::STATUS_ARRIVED, OpsManifest::STATUS_UNLOADED], true)
                || $locked->seal_status !== 'SEALED_INTACT' || ! $locked->origin_seal_number) {
                throw ValidationException::withMessages(['arrival_seal_number' => 'This manifest is unavailable for arrival seal verification.']);
            }

            $matched = ! $damaged && strtoupper($locked->origin_seal_number) === strtoupper($serial);
            $locked->update([
                'arrival_seal_number' => $serial,
                'seal_status' => $matched ? 'VERIFIED_MATCH' : 'SEAL_TAMPER_ALERT',
            ]);

            if (! $matched) {
                $this->report($locked, $actor, $damaged);
            }
        });
    }

    private function report(OpsManifest $manifest, OpsOperatorProfile $actor, bool $damaged): void
    {
        $manifest->loadMissing(['destinationPort', 'manifestItems.cargoBooking']);
        $notes = "Manifest {$manifest->manifest_number}, origin seal {$manifest->origin_seal_number}, arrival seal {$manifest->arrival_seal_number}.";
        if ($damaged) {
            $notes .= ' Seal reported damaged on arrival.';
        }

        foreach ($manifest->manifestItems->pluck('cargoBooking')->filter()->unique('id') as $booking) {
            $incident = OpsIncidentEscalation::create([
                'incident_ticket_no' => 'SEAL-'.substr(hash('sha256', $manifest->id.$booking->id), 0, 22),
                'cargo_booking_id' => $booking->id,
                'reporter_operator_id' => $actor->id,
                'reported_by_role' => 'OPERATOR',
                'incident_type' => 'SEAL_TAMPER_ALERT',
                'approval_status' => OpsIncidentEscalation::STATUS_PENDING_REVIEW,
                'admin_notes' => $notes,
            ]);

            DB::afterCommit(function () use ($manifest, $booking, $incident, $notes): void {
                $country = $manifest->destinationPort?->country_code;
                User::query()->where('status', 'ACTIVE')
                    ->where(fn ($query) => $query->whereNotNull('admin_role')->orWhereHas('operatorProfile',
                        fn ($profile) => $profile->where('scope_level', OpsOperatorProfile::SCOPE_COUNTRY_OPERATOR)->where('country_code', $country)))
                    ->each(function (User $user) use ($booking, $incident, $notes): void {
                        $url = $user->admin_role
                            ? route('admin.incidents.show', $incident->id, false)
                            : route('operator.country.bookings.show', $booking->id, false);
                        $user->notify(new ShipmentStatusNotification($booking->tracking_number, 'SEAL_TAMPER_ALERT', 'Arrival seal discrepancy', $notes, $url));
                    });
            });
        }
    }
}
