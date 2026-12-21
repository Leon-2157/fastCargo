<?php

namespace App\Modules\Shared\Services;

use App\Jobs\SendWhatsAppNotification;
use App\Modules\Shared\Models\AdmInvoice;
use App\Modules\Shared\Models\BookingCustomsDocument;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsManifest;
use App\Modules\Shared\Models\OpsOperatorProfile;
use App\Modules\Shared\Models\OpsTrackingEvent;
use App\Modules\Shared\Models\PaymentTransaction;
use App\Modules\Shared\Models\User;
use App\Modules\Shared\WhatsApp\WaGatewayClient;
use App\Notifications\CustomsHoldNotification;
use App\Notifications\ShipmentStatusNotification;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

class CustomsDocumentVault
{
    public function upload(OpsCargoBooking $booking, string $userId, string $type, UploadedFile $file): void
    {
        $path = $file->store('customs/'.$booking->id, 'local');
        abort_unless($path, 503, __('Unable to store the document.'));

        try {
            DB::transaction(function () use ($booking, $userId, $type, $file, $path): void {
                $locked = OpsCargoBooking::query()->lockForUpdate()->findOrFail($booking->id);
                if ($this->isClosed($locked)) {
                    throw ValidationException::withMessages(['document' => __('Customs document uploads are closed for :status shipments.', ['status' => $locked->cargo_status])]);
                }
                $locked->customsDocuments()->create([
                    'uploaded_by' => $userId,
                    'document_type' => $type,
                    'storage_path' => $path,
                    'original_name' => basename(str_replace('\\', '/', $file->getClientOriginalName())),
                    'mime_type' => $file->getMimeType(),
                    'size_bytes' => $file->getSize(),
                ]);
                if (! app(CustomsDocumentPrerequisite::class)->status($locked)['ready']) {
                    $this->expirePendingQris($locked);
                }
            }, 3);
        } catch (Throwable $error) {
            Storage::disk('local')->delete($path);

            throw $error;
        }
    }

    public function review(OpsCargoBooking $booking, BookingCustomsDocument $document, string $userId, array $review): void
    {
        DB::transaction(function () use ($booking, $document, $userId, $review): void {
            $lockedBooking = OpsCargoBooking::query()
                ->with(['shipper', 'originHub', 'destinationHub', 'route.originPort', 'route.destinationPort'])
                ->lockForUpdate()
                ->findOrFail($booking->id);

            if ($this->isClosed($lockedBooking)) {
                throw ValidationException::withMessages([
                    'verification_status' => __('Customs document review is closed for :status shipments.', [
                        'status' => __(str_replace('_', ' ', $lockedBooking->cargo_status)),
                    ]),
                ]);
            }

            $doc = $lockedBooking->customsDocuments()->whereKey($document->id)->lockForUpdate()->firstOrFail();
            $latest = $lockedBooking->customsDocuments()->where('document_type', $doc->document_type)->orderByDesc('id')->firstOrFail();
            if ($latest->id !== $doc->id) {
                throw ValidationException::withMessages(['verification_status' => __('Review the latest upload for this document type.')]);
            }
            $before = [
                'document_id' => $doc->id,
                'document_type' => $doc->document_type,
                'verification_status' => $doc->verification_status,
                'reviewer_notes' => $doc->reviewer_notes,
            ];

            $doc->update([
                ...$review,
                'verified_by' => $userId,
                'verified_at' => $review['verification_status'] === 'VERIFIED' ? now() : null,
            ]);
            $doc->refresh();
            if (app(CustomsDocumentPrerequisite::class)->status($lockedBooking)['ready']) {
                $pendingInvoices = $lockedBooking->invoices()->whereIn('payment_status', AdmInvoice::OUTSTANDING)
                    ->where('awaiting_customs_review', true)
                    ->orderBy('id')->lockForUpdate()->get();
                $approvedAt = now();

                foreach ($pendingInvoices as $invoice) {
                    $invoice->update(['awaiting_customs_review' => false, 'payment_window_started_at' => $approvedAt]);
                    if ((float) $invoice->total_invoice_amount <= 0) {
                        app(CustomsDocumentCheckout::class)->settleCoveredInvoice($lockedBooking, $invoice);
                    }
                }
            } else {
                $this->expirePendingQris($lockedBooking);
            }

            $operatorProfileId = OpsOperatorProfile::where('user_id', $userId)->value('id');
            $isRevision = $doc->verification_status === 'REVISION_REQUIRED';
            $type = __(str_replace('_', ' ', $doc->document_type));
            $eventName = $isRevision
                ? __('Customs document :type requires revision.', ['type' => $type]).' '.$doc->reviewer_notes
                : __('Customs document :type verified.', ['type' => $type]);

            $actorUser = User::find($userId);
            OpsTrackingEvent::create([
                'cargo_booking_id' => $lockedBooking->id,
                'event_type' => 'customs_document_reviewed',
                'source' => 'administrative',
                'actor_role' => $actorUser?->isAdmin() ? 'admin' : 'operator',
                'actor_user_id' => $userId,
                'event_name' => $eventName,
                'current_status' => (string) $lockedBooking->cargo_status,
                'operator_id' => $operatorProfileId,
                'event_timestamp' => now(),
            ]);

            $actorType = $actorUser?->isAdmin() ? 'ADMIN' : 'OPERATOR';
            AuditLogService::record(
                'CUSTOMS_DOCUMENT_REVIEWED',
                'BookingCustomsDocument',
                $doc->id,
                $before,
                [
                    'cargo_booking_id' => $lockedBooking->id,
                    'tracking_number' => $lockedBooking->tracking_number,
                    'document_type' => $doc->document_type,
                    'verification_status' => $doc->verification_status,
                    'reviewer_notes' => $doc->reviewer_notes,
                ],
                null,
                $actorUser,
                $actorType
            );

            DB::afterCommit(fn () => $this->notifyCustomerOnReview($lockedBooking, $doc));
        }, 3);
    }

    private function notifyCustomerOnReview(OpsCargoBooking $booking, BookingCustomsDocument $doc): void
    {
        $shipper = $booking->shipper;
        if (! $shipper) {
            return;
        }

        try {
            $url = route('customer.bookings.show', $booking->id).'#customs';
            $isRevision = $doc->verification_status === 'REVISION_REQUIRED';
            $locale = $shipper->locale;
            $context = [
                'type' => __(str_replace('_', ' ', $doc->document_type), [], $locale),
                'tracking' => $booking->tracking_number,
            ];

            if ($isRevision) {
                $message = __('Customs document :type for shipment :tracking requires revision.', $context, $locale).' '.$doc->reviewer_notes;
                $shipper->notify(new CustomsHoldNotification($booking->tracking_number, $message, $url, $locale));
                $waTag = 'customs_document_revision';
            } else {
                $message = __('Customs document :type for shipment :tracking has been verified.', $context, $locale);
                $shipper->notify((new ShipmentStatusNotification(
                    $booking->tracking_number,
                    'CUSTOMS_DOCUMENT_VERIFIED',
                    __('Customs Document Verified', [], $locale),
                    $message,
                    $url
                ))->locale($locale));
                $waTag = 'customs_document_verified';
            }

            $phone = WaGatewayClient::normalizePhone((string) ($shipper->phone ?? ''));
            if (strlen($phone) >= 8 && $shipper->notificationChannelEnabled('whatsapp')) {
                SendWhatsAppNotification::dispatch($phone, $message."\n".$url, $waTag);
            }
        } catch (Throwable $e) {
            Log::warning('Customer customs document review notification failed', ['error' => $e->getMessage()]);
        }
    }

    public function assertManifestReady(OpsManifest $manifest): void
    {
        $bookings = OpsCargoBooking::query()->whereKey($manifest->manifestItems->pluck('cargo_booking_id')->unique()->all())
            ->with(['destinationHub', 'route.destinationPort', 'customsDocuments', 'shipmentLegs', 'items'])
            ->orderBy('id')->lockForUpdate()->get();

        foreach ($bookings as $booking) {
            app(CustomsDocumentPrerequisite::class)->assertReady($booking, 'manifest');
        }
    }

    private function expirePendingQris(OpsCargoBooking $booking): void
    {
        // QR codes already presented to the customer must not remain eligible for settlement.
        PaymentTransaction::whereIn('invoice_id', $booking->invoices()->whereIn('payment_status', AdmInvoice::OUTSTANDING)->select('id'))
            ->whereIn('payment_channel', PaymentTransaction::QRIS_CHANNELS)
            ->where('payment_status', PaymentTransaction::STATUS_PENDING)
            ->update(['payment_status' => PaymentTransaction::STATUS_EXPIRED]);
    }

    private function isClosed(OpsCargoBooking $booking): bool
    {
        return in_array($booking->cargo_status, [
            OpsCargoBooking::STATUS_DELIVERED,
            OpsCargoBooking::STATUS_CANCELLED,
            OpsCargoBooking::STATUS_FAILED,
        ], true);
    }
}
