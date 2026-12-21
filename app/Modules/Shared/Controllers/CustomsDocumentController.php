<?php

namespace App\Modules\Shared\Controllers;

use App\Modules\Shared\Models\AdmInvoice;
use App\Modules\Shared\Models\BookingCustomsDocument;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Services\CustomsDocumentVault;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class CustomsDocumentController
{
    public function store(Request $request, string $booking, CustomsDocumentVault $vault)
    {
        $consignment = $this->customerBooking($booking);
        $data = $request->validate([
            'document_type' => ['required', Rule::in(BookingCustomsDocument::TYPES)],
            'document' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
        ]);
        $vault->upload($consignment, $consignment->shipper_id, $data['document_type'], $data['document']);

        return redirect()->to(route('customer.bookings.show', $consignment).'#customs')
            ->with('success', __('Customs document uploaded for review.'));
    }

    public function customerDownload(string $booking, string $document)
    {
        return $this->download($this->customerBooking($booking), $document);
    }

    public function operatorIndex(Request $request)
    {
        $search = trim((string) ($request->validate(['search' => 'nullable|string|max:100'])['search'] ?? ''));
        $query = $this->operatorBookings()
            ->whereHas('invoices', fn (Builder $invoice) => $invoice->whereIn('payment_status', AdmInvoice::OUTSTANDING))
            ->whereNotIn('cargo_status', [OpsCargoBooking::STATUS_DELIVERED, OpsCargoBooking::STATUS_CANCELLED, OpsCargoBooking::STATUS_FAILED])
            ->has('customsDocuments');
        if ($search !== '') {
            $query->where('tracking_number', $search);
        }

        return view('operator.customs.index', ['bookings' => $query->latest()->paginate(20)->withQueryString()]);
    }

    public function operatorShow(string $booking)
    {
        return view('operator.customs.show', ['booking' => $this->operatorBooking($booking, true)]);
    }

    public function operatorDownload(string $booking, string $document)
    {
        return $this->download($this->operatorBooking($booking, true), $document);
    }

    public function review(Request $request, string $booking, string $document, CustomsDocumentVault $vault)
    {
        $consignment = $this->operatorBooking($booking);
        $customsDocument = $consignment->customsDocuments()->findOrFail($document);
        $request->merge(['document_id' => $customsDocument->id]);
        $data = $request->validate([
            'verification_status' => ['required', 'in:VERIFIED,REVISION_REQUIRED'],
            'reviewer_notes' => ['required_if:verification_status,REVISION_REQUIRED', 'nullable', 'string', 'max:3000'],
        ]);
        $vault->review(
            $consignment,
            $customsDocument,
            Auth::guard('operator')->id(),
            ['reviewer_notes' => null, ...$data],
        );

        return back()->with('success', __('Customs review saved.'));
    }

    private function customerBooking(string $id): OpsCargoBooking
    {
        return OpsCargoBooking::where('shipper_id', Auth::guard('customer')->id())->findOrFail($id);
    }

    private function operatorBookings(): Builder
    {
        return OpsCargoBooking::forOperatorCountry(Auth::guard('operator')->user()?->operatorProfile);
    }

    private function operatorBooking(string $id, bool $allowRefunded = false): OpsCargoBooking
    {
        $statuses = [AdmInvoice::STATUS_PAID_SETTLED, ...AdmInvoice::OUTSTANDING];
        if ($allowRefunded) {
            $statuses = [...$statuses, AdmInvoice::STATUS_REFUNDED, AdmInvoice::STATUS_PARTIALLY_REFUNDED];
        }

        return $this->operatorBookings()->whereHas('invoices', fn (Builder $invoice) => $invoice->whereIn('payment_status', $statuses))
            ->findOrFail($id);
    }

    private function download(OpsCargoBooking $booking, string $id)
    {
        $document = $booking->customsDocuments()->findOrFail($id);
        $disk = Storage::disk('local');
        abort_unless($disk->exists($document->storage_path), 404);

        return $disk->download($document->storage_path, $document->original_name, [
            'Content-Type' => $document->mime_type,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
