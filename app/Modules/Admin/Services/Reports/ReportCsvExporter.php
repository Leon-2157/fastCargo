<?php

namespace App\Modules\Admin\Services\Reports;

use App\Modules\Shared\Models\AdmEscrowLedger;
use App\Modules\Shared\Models\AdmInvoice;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsManifest;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class ReportCsvExporter
{
    /**
     * Stream the requested report category rows to the CSV output handle.
     *
     * @param  resource  $handle
     * @param  array{start: ?Carbon, end: ?Carbon}  $dateRange
     */
    public function streamCategory($handle, string $category, array $dateRange, ?string $status): void
    {
        match ($category) {
            'invoices' => $this->streamInvoices($handle, $dateRange, $status),
            'manifests' => $this->streamManifests($handle, $dateRange, $status),
            'escrow' => $this->streamEscrow($handle, $dateRange, $status),
            'bookings' => $this->streamBookings($handle, $dateRange, $status),
            'audit' => $this->streamAudit($handle, $dateRange, $status),
        };
    }

    private function streamInvoices($handle, array $dates, ?string $status): void
    {
        fputcsv($handle, [
            'Invoice Number', 'Tracking / Waybill Resi', 'Customer Name', 'Customer Email',
            'Currency', 'Total Invoice Amount', 'Due Date', 'Payment Status',
            'Issued Date', 'Paid Date', 'Gateway Partner Reference',
            'Refunded Amount', 'Refunded Date', 'Refund Reference', 'Refund Disbursement State', 'Transfer Reference', 'Approved Refund Amount',
        ]);

        $query = AdmInvoice::with(['booking.shipper', 'booking.escrowLedger', 'paymentTransactions']);
        $this->applyDateFilter($query, $dates);

        if (! empty($status)) {
            $status === 'UNPAID'
                ? $query->whereIn('payment_status', ['UNPAID', 'PENDING', 'PARTIALLY_PAID', 'OVERDUE'])
                : $query->where('payment_status', $status);
        }

        $query->chunkByIdDesc(200, function ($invoices) use ($handle): void {
            foreach ($invoices as $invoice) {
                $tx = $invoice->paymentTransactions->first();
                $refundState = $invoice->refundDisbursementState();
                fputcsv($handle, $this->sanitizeCsvRow([
                    $invoice->invoice_number,
                    $invoice->booking?->tracking_number ?? 'N/A',
                    $invoice->booking?->shipper?->name ?? 'Guest/Unknown',
                    $invoice->booking?->shipper?->email ?? 'N/A',
                    $invoice->currency ?? 'IDR',
                    number_format((float) $invoice->total_invoice_amount, 2, '.', ''),
                    $invoice->due_date?->format('Y-m-d') ?? 'N/A',
                    $invoice->payment_status,
                    $invoice->created_at?->format('Y-m-d H:i:s') ?? 'N/A',
                    $invoice->paid_at?->format('Y-m-d H:i:s') ?? 'Unpaid',
                    $tx?->transaction_ref ?? 'N/A',
                    $invoice->refunded_amount !== null ? number_format((float) $invoice->refunded_amount, 2, '.', '') : '0.00',
                    $invoice->refunded_at?->format('Y-m-d H:i:s') ?? 'N/A',
                    $invoice->refund_transaction_ref ?? 'N/A',
                    $refundState ?? 'N/A',
                    $refundState === 'recorded' ? $invoice->booking->escrowLedger->refund_transfer_reference : 'N/A',
                    in_array($refundState, ['pending', 'recorded', 'wallet'], true) ? $invoice->booking->escrowLedger->approved_refund_amount : 'N/A',
                ]));
            }
        });
    }

    private function streamManifests($handle, array $dates, ?string $status): void
    {
        fputcsv($handle, [
            'Manifest Number', 'Vessel / Vehicle Name', 'Voyage / Trip Number', 'Modality',
            'Origin Hub', 'Destination Hub', 'Operational Status', 'Total Consignment Items',
            'Estimated Departure (ETD)', 'Estimated Arrival (ETA)', 'Created Date',
        ]);

        $query = OpsManifest::with(['originPort', 'destinationPort'])->withCount('items');
        $this->applyDateFilter($query, $dates);
        if (! empty($status)) {
            $query->where('status', $status);
        }

        $query->chunkByIdDesc(200, function ($manifests) use ($handle): void {
            foreach ($manifests as $manifest) {
                $modality = $manifest->transport_mode ?: match ($manifest->originPort?->port_type) {
                    'AIRPORT' => 'AIR',
                    'LAND_HUB' => 'TRUCK',
                    default => 'SEA',
                };

                fputcsv($handle, $this->sanitizeCsvRow([
                    $manifest->manifest_number,
                    $manifest->vessel_or_vehicle_name,
                    $manifest->voyage_number,
                    $modality,
                    "{$manifest->origin_port_id} - ".($manifest->originPort?->name ?? 'Hub'),
                    "{$manifest->destination_port_id} - ".($manifest->destinationPort?->name ?? 'Hub'),
                    $manifest->status,
                    $manifest->items_count ?? 0,
                    $manifest->departure_eta?->format('Y-m-d H:i:s') ?? 'N/A',
                    $manifest->arrival_eta?->format('Y-m-d H:i:s') ?? 'N/A',
                    $manifest->created_at?->format('Y-m-d H:i:s') ?? 'N/A',
                ]));
            }
        });
    }

    private function streamEscrow($handle, array $dates, ?string $status): void
    {
        fputcsv($handle, [
            'Escrow Ledger ID', 'Tracking / Waybill Resi', 'Total Escrow Held (IDR)',
            'M1 Gate-In 30% Amount', 'M1 Released At', 'M2 Sailing 40% Amount', 'M2 Released At',
            'M3 Delivered 30% Amount', 'M3 Released At', 'Escrow Status',
            'Operator Share (78%)', 'Platform Fee (12%)', 'Port & Tax Dues (10%)',
            'Refunded Amount (IDR)', 'Demurrage Amount (IDR)', 'Refunded At', 'Refund Reference', 'Refund Disbursement State', 'Transfer Reference', 'Approved Refund Amount',
        ]);

        $query = AdmEscrowLedger::with(['cargoBooking.revenueSplit']);
        $this->applyDateFilter($query, $dates);
        if (! empty($status)) {
            $query->where('escrow_status', $status);
        }

        $query->chunkByIdDesc(200, function ($escrows) use ($handle): void {
            foreach ($escrows as $escrow) {
                $split = $escrow->cargoBooking?->revenueSplit;
                fputcsv($handle, $this->sanitizeCsvRow([
                    $escrow->id,
                    $escrow->cargoBooking?->tracking_number ?? 'N/A',
                    number_format((float) $escrow->total_paid_amount, 2, '.', ''),
                    number_format((float) $escrow->milestone_1_pickup_amount, 2, '.', ''),
                    $escrow->milestone_1_released_at?->format('Y-m-d H:i:s') ?? 'Pending',
                    number_format((float) $escrow->milestone_2_sailing_amount, 2, '.', ''),
                    $escrow->milestone_2_released_at?->format('Y-m-d H:i:s') ?? 'Pending',
                    number_format((float) $escrow->milestone_3_delivered_amount, 2, '.', ''),
                    $escrow->milestone_3_released_at?->format('Y-m-d H:i:s') ?? 'Pending',
                    $escrow->escrow_status,
                    $split ? number_format((float) $split->operator_share_amount, 2, '.', '') : 'N/A',
                    $split ? number_format((float) $split->platform_fee_amount, 2, '.', '') : 'N/A',
                    $split ? number_format((float) $split->tax_and_port_dues, 2, '.', '') : 'N/A',
                    $escrow->refunded_amount !== null ? number_format((float) $escrow->refunded_amount, 2, '.', '') : '0.00',
                    $escrow->demurrage_amount !== null ? number_format((float) $escrow->demurrage_amount, 2, '.', '') : '0.00',
                    $escrow->refunded_at?->format('Y-m-d H:i:s') ?? 'N/A',
                    $escrow->refund_transaction_ref ?? 'N/A',
                    $escrow->refundDisbursementState() ?? 'N/A',
                    $escrow->refund_transfer_reference ?? 'N/A',
                    $escrow->approved_refund_amount ?? 'N/A',
                ]));
            }
        });
    }

    private function streamBookings($handle, array $dates, ?string $status): void
    {
        fputcsv($handle, [
            'Waybill Resi Number', 'Customer / Shipper Name', 'Origin Hub', 'Destination Hub',
            'Modality', 'Cargo Status', 'Total Weight (KG)', 'Declared Value (IDR)',
            'Latest Milestone', 'Latest Coordinates (Lat,Lng)', 'Booking Created Date',
        ]);

        $query = OpsCargoBooking::with([
            'shipper', 'originHub', 'destinationHub', 'route.originPort', 'route.destinationPort',
            'trackingEvents' => fn ($q) => $q->limit(1),
            'positionEvents' => fn ($q) => $q->limit(1),
        ]);
        $this->applyDateFilter($query, $dates);
        if (! empty($status)) {
            $query->where('cargo_status', $status);
        }

        $query->chunkByIdDesc(200, function ($bookings) use ($handle): void {
            foreach ($bookings as $booking) {
                $latestEvent = $booking->trackingEvents->first();
                $position = $booking->positionEvents->first();
                $coordinates = $position
                    ? "{$position->latitude}, {$position->longitude}"
                    : 'N/A';

                fputcsv($handle, $this->sanitizeCsvRow([
                    $booking->tracking_number,
                    $booking->shipper?->name ?? 'Guest Shipper',
                    $booking->origin_hub_id ?? $booking->route?->origin_port_id ?? 'N/A',
                    $booking->destination_hub_id ?? $booking->route?->destination_port_id ?? 'N/A',
                    $booking->service_tier ?? $booking->route?->transport_mode ?? 'REGULAR',
                    $booking->cargo_status,
                    number_format((float) ($booking->total_weight_kg ?? 0), 2, '.', ''),
                    number_format((float) ($booking->declared_goods_value ?? 0), 2, '.', ''),
                    $latestEvent?->current_status ?? $booking->cargo_status,
                    $coordinates,
                    $booking->created_at?->format('Y-m-d H:i:s') ?? 'N/A',
                ]));
            }
        });
    }

    private function streamAudit($handle, array $dates, ?string $status): void
    {
        fputcsv($handle, [
            'Audit ID', 'Timestamp (UTC)', 'Actor ID', 'Actor Name', 'Actor Role',
            'Action Code', 'Target Module', 'Target ID', 'IP Address', 'Before State JSON', 'After State JSON',
        ]);

        $query = DB::table('adm_immutable_audit_trails')
            ->leftJoin('users', 'adm_immutable_audit_trails.actor_id', '=', 'users.id')
            ->select('adm_immutable_audit_trails.*', 'users.name as actor_name');
        $this->applyDateFilter($query, $dates, 'adm_immutable_audit_trails.created_at');
        if ($status !== null && trim($status) !== '' && strtoupper(trim($status)) !== 'ALL') {
            $term = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], trim($status));
            $query->whereRaw('LOWER(adm_immutable_audit_trails.action) LIKE ?', ['%'.mb_strtolower($term).'%']);
        }

        $query->chunkByIdDesc(200, function ($rows) use ($handle): void {
            foreach ($rows as $row) {
                fputcsv($handle, $this->sanitizeCsvRow([
                    $row->id,
                    $row->created_at,
                    $row->actor_id ?? 'SYSTEM',
                    $row->actor_name ?? 'Automated Daemon',
                    $row->actor_type ?? 'SYSTEM',
                    $row->action,
                    $row->target_type ?? 'N/A',
                    $row->target_id ?? 'N/A',
                    $row->ip_address ?? '127.0.0.1',
                    $row->before ?? '{}',
                    $row->after ?? '{}',
                ]));
            }
        }, 'adm_immutable_audit_trails.id', 'id');
    }

    /**
     * @param  array{start: ?Carbon, end: ?Carbon}  $dates
     */
    private function applyDateFilter(object $query, array $dates, string $column = 'created_at'): void
    {
        if ($dates['start']) {
            $query->where($column, '>=', $dates['start']);
        }
        if ($dates['end']) {
            $query->where($column, '<=', $dates['end']);
        }
    }

    /**
     * Prefix formula-triggering characters to prevent spreadsheet CSV injection.
     *
     * @param  array<int, mixed>  $row
     * @return array<int, mixed>
     */
    private function sanitizeCsvRow(array $row): array
    {
        return array_map(static function ($cell) {
            if (! is_string($cell) || $cell === '') {
                return $cell;
            }

            $trimmed = ltrim($cell);
            $first = $cell[0];
            $trimmedFirst = $trimmed !== '' ? $trimmed[0] : '';

            if (in_array($first, ['=', '+', '-', '@', "\t", "\r"], true)
                || in_array($trimmedFirst, ['=', '+', '-', '@'], true)) {
                return "'".$cell;
            }

            return $cell;
        }, $row);
    }
}
