<?php

namespace App\Modules\Admin\Services\Reports;

use App\Modules\Shared\Models\AdmEscrowLedger;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsIncidentEscalation;
use App\Modules\Shared\Models\OpsShipmentLeg;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Response;

class ReportPdfExporter
{
    public function download(array $range): Response
    {
        $escrow = $this->dateRange(AdmEscrowLedger::query(), $range, 'created_at')
            ->selectRaw('escrow_status, count(*) AS total, sum(total_paid_amount) AS paid')
            ->groupBy('escrow_status')->orderBy('escrow_status')->get();

        $corridors = $this->dateRange(OpsCargoBooking::query(), $range, 'ops_cargo_bookings.created_at')
            ->leftJoin('routes', 'routes.id', '=', 'ops_cargo_bookings.route_id')
            ->leftJoin('ports as route_origin', 'route_origin.id', '=', 'routes.origin_port_id')
            ->leftJoin('ports as route_destination', 'route_destination.id', '=', 'routes.destination_port_id')
            ->leftJoin('ports as hub_origin', 'hub_origin.id', '=', 'ops_cargo_bookings.origin_hub_id')
            ->leftJoin('ports as hub_destination', 'hub_destination.id', '=', 'ops_cargo_bookings.destination_hub_id')
            ->selectRaw("COALESCE(hub_origin.country_code, route_origin.country_code, 'N/A') as origin_country, COALESCE(hub_destination.country_code, route_destination.country_code, 'N/A') as destination_country, count(*) as bookings")
            ->groupBy('origin_country', 'destination_country')->orderByDesc('bookings')->get();

        $sla = $this->dateRange(OpsShipmentLeg::query(), $range, 'ops_shipment_legs.created_at')
            ->join('ports', 'ports.id', '=', 'ops_shipment_legs.from_hub_id')
            ->selectRaw("ports.name as hub, count(*) as tracked, sum(case when sla_status = 'BREACHED' then 1 else 0 end) as breached")
            ->whereNotNull('sla_due_at')->groupBy('ports.id', 'ports.name')->orderBy('ports.name')->get();

        $incidents = $this->dateRange(OpsIncidentEscalation::query(), $range, 'created_at')
            ->selectRaw('approval_status, count(*) as total')->groupBy('approval_status')->orderBy('approval_status')->get();
        $refunds = $this->dateRange(AdmEscrowLedger::verifiedRefunds(), $range, 'refunded_at')
            ->whereNotNull('refunded_at')->sum('refunded_amount');

        return Pdf::loadView('pdf.admin-executive-report', compact('range', 'escrow', 'corridors', 'sla', 'incidents', 'refunds'))
            ->setPaper('a4')->download('FastCargo_executive_'.now()->format('Ymd_His').'.pdf');
    }

    private function dateRange(Builder $query, array $range, string $column): Builder
    {
        return $query
            ->when($range['start'], fn (Builder $query, $start) => $query->where($column, '>=', $start))
            ->when($range['end'], fn (Builder $query, $end) => $query->where($column, '<=', $end));
    }
}
