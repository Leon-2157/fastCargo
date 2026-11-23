<?php

namespace App\Modules\Shared\Services;

use App\Modules\Shared\Models\BookingCustomsDocument;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsManifest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

class CustomsDocumentVault
{
    public function upload(OpsCargoBooking $booking, string $userId, string $type, UploadedFile $file): void
    {
        $path = $file->store('customs/'.$booking->id, 'local');
        abort_unless($path, 503, 'Unable to store the document.');

        try {
            DB::transaction(function () use ($booking, $userId, $type, $file, $path): void {
                OpsCargoBooking::query()->lockForUpdate()->findOrFail($booking->id);
                $booking->customsDocuments()->create([
                    'uploaded_by' => $userId,
                    'document_type' => $type,
                    'storage_path' => $path,
                    'original_name' => basename(str_replace('\\', '/', $file->getClientOriginalName())),
                    'mime_type' => $file->getMimeType(),
                    'size_bytes' => $file->getSize(),
                ]);
            });
        } catch (Throwable $error) {
            Storage::disk('local')->delete($path);

            throw $error;
        }
    }

    public function review(OpsCargoBooking $booking, BookingCustomsDocument $document, string $userId, array $review): void
    {
        DB::transaction(function () use ($booking, $document, $userId, $review): void {
            OpsCargoBooking::query()->lockForUpdate()->findOrFail($booking->id);
            $booking->customsDocuments()->whereKey($document->id)->firstOrFail()->update([
                ...$review,
                'verified_by' => $userId,
                'verified_at' => $review['verification_status'] === 'VERIFIED' ? now() : null,
            ]);
        });
    }

    public function assertManifestReady(OpsManifest $manifest): void
    {
        $crossBorderLeg = $manifest->originPort?->country_code !== $manifest->destinationPort?->country_code;
        $bookings = OpsCargoBooking::query()->whereKey($manifest->manifestItems->pluck('cargo_booking_id')->unique()->all())
            ->with(['originHub', 'destinationHub', 'route.originPort', 'route.destinationPort', 'customsDocuments', 'shipmentLegs', 'items'])
            ->orderBy('id')->lockForUpdate()->get();

        foreach ($bookings as $booking) {
            $origin = $booking->originHub?->country_code ?? $booking->route?->originPort?->country_code;
            $destination = $booking->destinationHub?->country_code ?? $booking->route?->destinationPort?->country_code;
            if (! $crossBorderLeg && (! $origin || ! $destination || $origin === $destination)) {
                continue;
            }

            $required = app(ComplianceScreeningService::class)->requiredDocuments($booking);
            $verified = $booking->customsDocuments->where('verification_status', 'VERIFIED')->pluck('document_type')->all();
            $missing = array_diff($required, $verified);
            if ($missing !== []) {
                throw ValidationException::withMessages([
                    'manifest' => "{$booking->tracking_number} requires verified ".implode(', ', $missing).'.',
                ]);
            }
        }
    }
}
