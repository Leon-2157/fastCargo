<?php

namespace App\Modules\Shared\Services;

use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsManifest;
use App\Modules\Shared\Models\OpsManifestItem;
use App\Modules\Shared\Models\OpsShipmentLeg;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

class ManifestCapacityService
{
    public const SEGREGATIONS = ['GENERAL', 'REEFER_COLD_CHAIN', 'HAZMAT_CERTIFIED'];

    public function assertLoadable(OpsManifest $manifest, OpsCargoBooking $booking, ?OpsShipmentLeg $leg = null): void
    {
        if (! in_array($manifest->status, OpsManifest::LOADING_STATUSES, true) || $manifest->cut_off_at?->isPast()) {
            throw ValidationException::withMessages(['manifest' => __('This manifest is closed for loading.')]);
        }
        if ($leg && ($leg->manifest_id && $leg->manifest_id !== $manifest->id
            || ! in_array($leg->status, [OpsShipmentLeg::STATUS_PENDING, OpsShipmentLeg::STATUS_ASSIGNED], true)
            || ($manifest->transport_mode && $leg->transport_mode !== $manifest->transport_mode))) {
            throw ValidationException::withMessages(['manifest' => __('This leg cannot be assigned to the selected manifest.')]);
        }

        $loaded = $this->consignments($manifest)->get(['id', 'cargo_type', 'total_weight_kg', 'total_volume_cbm'])->keyBy('id');
        $loaded->put($booking->id, $booking);
        $hazmat = $loaded->contains(fn (OpsCargoBooking $row) => in_array($row->cargo_type, ['HAZMAT', 'DANGEROUS_GOODS'], true));
        $reefer = $loaded->contains('cargo_type', 'REEFER_PERISHABLE');
        if ($hazmat && $manifest->segregation_type !== 'HAZMAT_CERTIFIED') {
            throw ValidationException::withMessages(['manifest' => __('Hazardous or dangerous goods require a HAZMAT_CERTIFIED manifest.')]);
        }
        if ($reefer && ($hazmat || $manifest->segregation_type !== 'REEFER_COLD_CHAIN')) {
            throw ValidationException::withMessages(['manifest' => __('Perishables require a reefer manifest without hazardous cargo.')]);
        }

        if (round($loaded->sum('total_weight_kg'), 2) > (float) $manifest->max_weight_kg
            || round($loaded->sum('total_volume_cbm'), 4) > (float) $manifest->max_volume_cbm) {
            throw ValidationException::withMessages(['manifest' => __('This load would exceed the manifest weight or volume limit.')]);
        }

        app(CustomsDocumentPrerequisite::class)->assertReady($booking, 'manifest');
    }

    public function totals(OpsManifest $manifest): array
    {
        $totals = $this->consignments($manifest)
            ->selectRaw('COALESCE(SUM(total_weight_kg), 0) AS kg, COALESCE(SUM(total_volume_cbm), 0) AS cbm')
            ->toBase()->first();

        return ['kg' => (float) $totals->kg, 'cbm' => (float) $totals->cbm];
    }

    public function upcoming(?string $origin = null, ?string $destination = null, ?string $hub = null, ?string $country = null): array
    {
        $assignments = OpsManifestItem::query()->select('manifest_id', 'cargo_booking_id')->distinct();
        $loads = OpsCargoBooking::query()
            ->joinSub($assignments, 'assigned', 'assigned.cargo_booking_id', '=', 'ops_cargo_bookings.id')
            ->selectRaw('manifest_id, SUM(total_weight_kg) AS kg, SUM(total_volume_cbm) AS cbm')
            ->groupBy('manifest_id');

        return OpsManifest::query()->with(['originPort', 'destinationPort'])
            ->leftJoinSub($loads, 'loads', 'loads.manifest_id', '=', 'ops_manifests.id')
            ->select('ops_manifests.*', 'loads.kg', 'loads.cbm')
            ->whereIn('status', OpsManifest::LOADING_STATUSES)
            ->whereRaw('COALESCE(scheduled_etd, departure_eta) >= ?', [now()])
            ->when($origin, fn ($q) => $q->where('origin_port_id', $origin))
            ->when($destination, fn ($q) => $q->where('destination_port_id', $destination))
            ->when($hub, fn ($q) => $q->where(fn ($scoped) => $scoped->where('origin_port_id', $hub)->orWhere('destination_port_id', $hub)))
            ->when($country, function ($q) use ($country): void {
                $cc = strtoupper(trim($country));
                $q->where(fn ($scoped) => $scoped
                    ->whereHas('originPort', fn ($pq) => $pq->where('country_code', $cc))
                    ->orWhereHas('destinationPort', fn ($pq) => $pq->where('country_code', $cc)));
            })
            ->orderByRaw('COALESCE(scheduled_etd, departure_eta)')->limit(8)->get()
            ->map(fn (OpsManifest $manifest) => ['manifest' => $manifest, 'load' => ['kg' => (float) $manifest->kg, 'cbm' => (float) $manifest->cbm]])->all();
    }

    private function consignments(OpsManifest $manifest): Builder
    {
        return OpsCargoBooking::query()->whereIn('id', $manifest->manifestItems()->select('cargo_booking_id'));
    }
}
