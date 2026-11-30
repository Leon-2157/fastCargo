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
use Illuminate\Validation\ValidationException;

class CustomsDocumentController
{
    public function store(Request $request, string $booking, CustomsDocumentVault $vault)
    {
        $consignment = $this->customerBooking($booking);
        if (in_array($consignment->cargo_status, [
            OpsCargoBooking::STATUS_DELIVERED,
            OpsCargoBooking::STATUS_CANCELLED,
            OpsCargoBooking::STATUS_FAILED,
        ], true)) {
            throw ValidationException::withMessages([
                'document' => __('Customs document uploads are closed for :status shipments.', [
                    'status' => $consignment->cargo_status,
                ]),
            ]);
        }

        $data = $request->validate([
            'document_type' => ['required', Rule::in(BookingCustomsDocument::TYPES)],
            'document' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
        ]);
        $vault->upload($consignment, $consignment->shipper_id, $data['document_type'], $data['document']);

        return back()->with('success', __('Customs document uploaded for review.'));
    }

    public function customerDownload(string $booking, string $document)
    {
        return $this->download($this->customerBooking($booking), $document);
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

    private function operatorBooking(string $id, bool $allowRefunded = false): OpsCargoBooking
    {
        $query = OpsCargoBooking::forOperatorCountry(Auth::guard('operator')->user()?->operatorProfile);

        if ($allowRefunded) {
            $query->whereHas('invoices', fn (Builder $iq): Builder => $iq->whereIn('payment_status', [
                AdmInvoice::STATUS_PAID_SETTLED,
                AdmInvoice::STATUS_REFUNDED,
                AdmInvoice::STATUS_PARTIALLY_REFUNDED,
            ]));
        } else {
            $query->paidSettled();
        }

        return $query->findOrFail($id);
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
