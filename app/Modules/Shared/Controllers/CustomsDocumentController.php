<?php

namespace App\Modules\Shared\Controllers;

use App\Modules\Shared\Models\BookingCustomsDocument;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Services\CustomsDocumentVault;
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

        return back()->with('success', 'Customs document uploaded for review.');
    }

    public function customerDownload(string $booking, string $document)
    {
        return $this->download($this->customerBooking($booking), $document);
    }

    public function operatorDownload(string $booking, string $document)
    {
        return $this->download($this->operatorBooking($booking), $document);
    }

    public function review(Request $request, string $booking, string $document, CustomsDocumentVault $vault)
    {
        $consignment = $this->operatorBooking($booking);
        $data = $request->validate([
            'verification_status' => ['required', 'in:VERIFIED,REVISION_REQUIRED'],
            'reviewer_notes' => ['required_if:verification_status,REVISION_REQUIRED', 'nullable', 'string', 'max:3000'],
        ]);
        $vault->review(
            $consignment,
            $consignment->customsDocuments()->findOrFail($document),
            Auth::guard('operator')->id(),
            ['reviewer_notes' => null, ...$data],
        );

        return back()->with('success', 'Customs review saved.');
    }

    private function customerBooking(string $id): OpsCargoBooking
    {
        return OpsCargoBooking::where('shipper_id', Auth::guard('customer')->id())->findOrFail($id);
    }

    private function operatorBooking(string $id): OpsCargoBooking
    {
        return OpsCargoBooking::forOperatorHub(Auth::guard('operator')->user()?->operatorProfile)->paidSettled()->findOrFail($id);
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
