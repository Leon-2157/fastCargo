<?php

namespace App\Modules\Customer\Controllers;

use App\Modules\Customer\Services\BulkBookingImportService;
use App\Modules\Shared\Models\Port;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class BulkBookingImportController
{
    public function index(Request $request)
    {
        return view('customer.cargo_bookings.bulk', [
            'role' => 'customer',
            'preview' => $request->session()->get('cargo_bulk'),
            'hubs' => Port::serviceable()->orderBy('country_code')->orderBy('id')->get(['id', 'name', 'city', 'country_code', 'hub_tier']),
            'hsCodes' => DB::table('hs_codes')->orderBy('code')->get(['code', 'description', 'is_dangerous']),
        ]);
    }

    public function template()
    {
        $sampleHs = DB::table('hs_codes')->where('is_dangerous', false)->value('code') ?? '8517.12';
        $sampleRow = ['IDJKT', 'SGSIN', 'REGULAR', $sampleHs, 'Commercial Spare Parts', 'GENERAL_CARGO', '15', '0.25', '8500000', 'receiver@example.com', '6281234567890'];

        return response()->streamDownload(function () use ($sampleRow): void {
            echo implode(',', BulkBookingImportService::HEADERS)."\r\n";
            echo implode(',', $sampleRow)."\r\n";
        }, 'fastcargo-bookings.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function preview(Request $request, BulkBookingImportService $imports)
    {
        $request->session()->forget(['cargo_bulk', 'cargo_bulk_committed']);
        $data = $request->validate(['file' => 'required|file|mimes:csv,txt|max:256']);
        $rows = $this->readRows($data['file']->getRealPath());
        $request->session()->put('cargo_bulk', [
            'id' => Str::uuid()->toString(), 'user' => Auth::guard('customer')->id(),
            'deadline' => now()->addMinutes(30)->timestamp, 'rows' => $imports->preview($rows),
        ]);

        return redirect()->route('customer.bookings.bulk.index');
    }

    public function clearPreview(Request $request)
    {
        $request->session()->forget(['cargo_bulk', 'cargo_bulk_committed']);

        return redirect()->route('customer.bookings.bulk.index')
            ->with('info', __('Bulk import preview cleared.'));
    }

    public function commit(Request $request, BulkBookingImportService $imports)
    {
        $data = $request->validate(['preview_id' => 'required|uuid']);
        $user = Auth::guard('customer')->user();

        if ($request->session()->get('cargo_bulk_committed') === $data['preview_id']) {
            return redirect()->route('customer.bookings.index')
                ->with('info', __('This CSV batch has already been confirmed.'));
        }

        $pending = $request->session()->get('cargo_bulk');
        if (! $pending || $pending['id'] !== $data['preview_id'] || $pending['user'] !== $user->id
            || $pending['deadline'] < now()->timestamp || collect($pending['rows'])->contains(fn ($row) => $row['errors'] !== [])) {
            return back()->withErrors(['file' => __('Upload a CSV and resolve all validation errors before confirming.')]);
        }

        $count = $imports->commit($user, $pending['rows']);
        $request->session()->forget('cargo_bulk');
        $request->session()->put('cargo_bulk_committed', $data['preview_id']);

        return redirect()->route('customer.bookings.index')->with('success', __('Created :count shipments and invoices.', ['count' => $count]));
    }

    private function readRows(string $path): array
    {
        $stream = fopen($path, 'rb');
        $rows = [];
        try {
            $header = fgetcsv($stream, 0, ',', '"', '');
            if ($header) {
                $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', $header[0]);
            }
            if ($header !== BulkBookingImportService::HEADERS) {
                throw ValidationException::withMessages(['file' => __('Use the official CSV template and keep its column headers.')]);
            }

            while (($row = fgetcsv($stream, 0, ',', '"', '')) !== false) {
                if ($row === [null]) {
                    continue;
                }
                if (count($rows) >= 50 || count($row) !== count($header)) {
                    throw ValidationException::withMessages(['file' => __('Include at most 50 rows and keep every template column.')]);
                }
                $rows[] = array_combine($header, $row);
            }
        } finally {
            fclose($stream);
        }

        if ($rows === []) {
            throw ValidationException::withMessages(['file' => __('Enter at least one shipment.')]);
        }

        return $rows;
    }
}
