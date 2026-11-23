<?php

namespace App\Modules\Customer\Controllers;

use App\Modules\Customer\Services\BulkBookingImportService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class BulkBookingImportController
{
    public function index(Request $request)
    {
        return view('customer.cargo_bookings.bulk', ['role' => 'customer', 'preview' => $request->session()->get('cargo_bulk')]);
    }

    public function template()
    {
        return response()->streamDownload(function (): void {
            echo implode(',', BulkBookingImportService::HEADERS)."\r\n";
        }, 'fastcargo-bookings.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function preview(Request $request, BulkBookingImportService $imports)
    {
        $request->session()->forget('cargo_bulk');
        $data = $request->validate(['file' => 'required|file|mimes:csv,txt|max:256']);
        $rows = $this->readRows($data['file']->getRealPath());
        $request->session()->put('cargo_bulk', [
            'id' => Str::uuid()->toString(), 'user' => Auth::guard('customer')->id(),
            'deadline' => now()->addMinutes(30)->timestamp, 'rows' => $imports->preview($rows),
        ]);

        return redirect()->route('customer.bookings.bulk.index');
    }

    public function commit(Request $request, BulkBookingImportService $imports)
    {
        $data = $request->validate(['preview_id' => 'required|uuid']);
        $user = Auth::guard('customer')->user();
        $pending = $request->session()->get('cargo_bulk');
        if (! $pending || $pending['id'] !== $data['preview_id'] || $pending['user'] !== $user->id
            || $pending['deadline'] < now()->timestamp || collect($pending['rows'])->contains(fn ($row) => $row['errors'] !== [])) {
            return back()->withErrors(['file' => 'Upload a CSV and resolve all validation errors before confirming.']);
        }

        $count = $imports->commit($user, $pending['rows']);
        $request->session()->forget('cargo_bulk');

        return redirect()->route('customer.bookings.index')->with('success', "Created {$count} shipments and invoices.");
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
                throw ValidationException::withMessages(['file' => 'Use the official CSV template and keep its column headers.']);
            }

            while (($row = fgetcsv($stream, 0, ',', '"', '')) !== false) {
                if ($row === [null]) {
                    continue;
                }
                if (count($rows) >= 50 || count($row) !== count($header)) {
                    throw ValidationException::withMessages(['file' => 'Include at most 50 rows and keep every template column.']);
                }
                $rows[] = array_combine($header, $row);
            }
        } finally {
            fclose($stream);
        }

        if ($rows === []) {
            throw ValidationException::withMessages(['file' => 'Enter at least one shipment.']);
        }

        return $rows;
    }
}
