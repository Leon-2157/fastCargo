<?php

namespace App\Modules\Admin\Controllers;

use App\Modules\Admin\Services\Reports\ReportCsvExporter;
use App\Modules\Admin\Services\Reports\ReportDateRangeResolver;
use App\Modules\Admin\Services\Reports\ReportPdfExporter;
use App\Modules\Shared\Models\AdmEscrowLedger;
use App\Modules\Shared\Models\AdmInvoice;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsManifest;
use App\Modules\Shared\Services\AuditLogService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportExportController extends Controller
{
    public function __construct(
        private readonly ReportDateRangeResolver $dateRangeResolver,
        private readonly ReportCsvExporter $csvExporter,
    ) {}

    /**
     * Display the managerial reports and data export center.
     */
    public function index(Request $request): View
    {
        $counts = [
            'invoices' => AdmInvoice::count(),
            'manifests' => OpsManifest::count(),
            'escrow' => AdmEscrowLedger::count(),
            'bookings' => OpsCargoBooking::count(),
            'audit' => DB::table('adm_immutable_audit_trails')->count(),
        ];

        $availableAuditActions = DB::table('adm_immutable_audit_trails')
            ->select('action')
            ->distinct()
            ->orderBy('action')
            ->pluck('action');

        return view('admin.reports.index', [
            'role' => 'admin',
            'counts' => $counts,
            'availableAuditActions' => $availableAuditActions,
        ]);
    }

    public function exportPdf(Request $request, ReportPdfExporter $exporter): Response
    {
        if ($request->query('preset') !== 'all') {
            $request->validate([
                'preset' => ['nullable', 'in:today,last_7_days,this_month,all'],
                'start_date' => ['nullable', 'date_format:Y-m-d'],
                'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            ]);
        }
        $range = $this->dateRangeResolver->resolve($request);
        $report = $exporter->download($range);
        $report->headers->set('Cache-Control', 'no-store');
        AuditLogService::record('REPORT_EXPORTED_PDF', 'reports', 'executive', null, [
            'start_date' => $range['start']?->toDateString(),
            'end_date' => $range['end']?->toDateString(),
        ], $request);

        return $report;
    }

    /**
     * Stream CSV export with UTF-8 BOM encoding for Excel/Sheets compatibility.
     */
    public function export(Request $request, string $category): StreamedResponse
    {
        abort_unless(in_array($category, ['invoices', 'manifests', 'escrow', 'bookings', 'audit'], true), 404);

        if ($request->query('preset') !== 'all') {
            $request->validate([
                'preset' => ['nullable', 'in:today,last_7_days,this_month,all'],
                'start_date' => ['nullable', 'date_format:Y-m-d'],
                'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            ]);
        }

        $dateRange = $this->dateRangeResolver->resolve($request);
        $status = $request->query('status');

        $timestamp = now()->format('Ymd_His');
        $filename = "FastCargo_{$category}_report_{$timestamp}.csv";

        DB::table('adm_immutable_audit_trails')->insert([
            'actor_id' => auth('admin')->id(),
            'actor_type' => 'ADMIN',
            'action' => 'REPORT_EXPORTED_CSV',
            'target_type' => 'reports',
            'target_id' => $category,
            'before' => json_encode([
                'category' => $category,
                'preset' => $request->query('preset'),
                'start_date' => $dateRange['start']?->toDateString(),
                'end_date' => $dateRange['end']?->toDateString(),
                'status' => $status,
            ]),
            'after' => json_encode(['filename' => $filename, 'exported_at' => now()->toIso8601String()]),
            'ip_address' => $request->ip(),
            'created_at' => now(),
        ]);

        return new StreamedResponse(function () use ($category, $dateRange, $status): void {
            $handle = fopen('php://output', 'w');

            // Write UTF-8 BOM for Microsoft Excel / Google Sheets auto-formatting.
            fwrite($handle, "\xEF\xBB\xBF");

            $this->csvExporter->streamCategory($handle, $category, $dateRange, $status);

            fclose($handle);
        }, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
            'Cache-Control' => 'no-store, no-cache, must-revalidate, post-check=0, pre-check=0',
            'Pragma' => 'no-cache',
            'Expires' => '0',
        ]);
    }
}
