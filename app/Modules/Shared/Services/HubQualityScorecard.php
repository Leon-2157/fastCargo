<?php

namespace App\Modules\Shared\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class HubQualityScorecard
{
    public function summarize(?string $countryCode = null): Collection
    {
        $ratings = DB::table('shipment_ratings')
            ->select('destination_hub_id')->selectRaw('AVG(rating) AS score, COUNT(*) AS ratings')->groupBy('destination_hub_id');
        $sla = DB::table('ops_shipment_legs')->where('status', 'COMPLETED')->whereNotNull('sla_due_at')
            ->whereNotNull('arrived_at')->select('to_hub_id')
            ->selectRaw('COUNT(*) AS tracked, SUM(CASE WHEN arrived_at <= sla_due_at THEN 1 ELSE 0 END) AS on_time')
            ->groupBy('to_hub_id');
        $incidents = DB::table('ops_cargo_bookings AS bookings')
            ->leftJoin('ops_incident_escalations AS incidents', 'incidents.cargo_booking_id', '=', 'bookings.id')
            ->where('bookings.cargo_status', 'DELIVERED')->select('bookings.destination_hub_id')
            ->selectRaw('COUNT(DISTINCT bookings.id) AS deliveries, COUNT(DISTINCT incidents.cargo_booking_id) AS incidents')
            ->groupBy('bookings.destination_hub_id');

        return DB::table('ports')->when($countryCode, fn ($query) => $query->where('ports.country_code', $countryCode))
            ->leftJoinSub($ratings, 'rating_metrics', 'rating_metrics.destination_hub_id', '=', 'ports.id')
            ->leftJoinSub($sla, 'sla_metrics', 'sla_metrics.to_hub_id', '=', 'ports.id')
            ->leftJoinSub($incidents, 'incident_metrics', 'incident_metrics.destination_hub_id', '=', 'ports.id')
            ->where(fn ($query) => $query->whereNotNull('ratings')->orWhereNotNull('tracked')->orWhereNotNull('deliveries'))
            ->orderBy('ports.id')->get(['ports.id', 'ports.name', 'score', 'ratings', 'on_time', 'tracked', 'incidents', 'deliveries']);
    }
}
