<?php

namespace App\Modules\Shared\WhatsApp;

use App\Jobs\SendWhatsAppNotification;
use App\Modules\Shared\Models\AdmInvoice;
use App\Modules\Shared\Models\AdmOperatorInvitation;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsIncidentEscalation;
use App\Modules\Shared\Models\OpsOperatorProfile;
use App\Modules\Shared\Models\OpsShipmentLeg;

// Centralized service for formatting and queuing operational WhatsApp notifications.
class WaNotificationService
{
    public static function trackingUrl(string $trackingNumber): string
    {
        $base = rtrim((string) config('app.portal_urls.landing', 'http://fastcargo.local:8080'), '/');

        return "{$base}/track/{$trackingNumber}";
    }

    public static function notifyBookingCreated(OpsCargoBooking $booking, ?AdmInvoice $invoice = null): void
    {
        $booking->loadMissing(['shipper', 'originHub', 'destinationHub', 'route.originPort', 'route.destinationPort']);
        $phone = self::resolveBookingPhone($booking);
        if ($phone === null) {
            return;
        }

        $origin = $booking->originHub?->id ?? $booking->route?->originPort?->id ?? 'ORIGIN';
        $dest = $booking->destinationHub?->id ?? $booking->route?->destinationPort?->id ?? 'DEST';
        $tierLabel = $booking->service_tier ?: $booking->booking_type;
        $invoiceLine = $invoice
            ? "\nInvoice: *{$invoice->invoice_number}* (IDR ".number_format((float) $invoice->total_invoice_amount, 0, ',', '.').')'
            : '';

        $message = "*[FastCargo Booking Confirmed]*\n"
            ."Waybill: *{$booking->tracking_number}*\n"
            ."Corridor: {$origin} -> {$dest} ({$tierLabel})\n"
            ."Status: *{$booking->cargo_status}*{$invoiceLine}\n"
            .'Track: '.self::trackingUrl($booking->tracking_number);

        self::dispatchMessage($phone, $message, 'booking_created');
    }

    public static function notifyBookingStatusUpdated(OpsCargoBooking $booking, string $eventTitle, ?string $details = null): void
    {
        $booking->loadMissing(['shipper', 'originHub', 'destinationHub', 'route.originPort', 'route.destinationPort']);
        $phone = self::resolveBookingPhone($booking);
        if ($phone === null) {
            return;
        }

        $origin = $booking->originHub?->id ?? $booking->route?->originPort?->id ?? 'ORIGIN';
        $dest = $booking->destinationHub?->id ?? $booking->route?->destinationPort?->id ?? 'DEST';
        $detailLine = $details ? "\nNote: {$details}" : '';

        $message = "*[FastCargo Tracking Update]*\n"
            ."Waybill: *{$booking->tracking_number}*\n"
            ."Corridor: {$origin} -> {$dest}\n"
            ."Status: *{$booking->cargo_status}*\n"
            ."Milestone: {$eventTitle}{$detailLine}\n"
            .'Track: '.self::trackingUrl($booking->tracking_number);

        self::dispatchMessage($phone, $message, 'booking_status_updated');
    }

    public static function notifyDelivered(OpsCargoBooking $booking, string $recipientName, ?string $recipientPhone = null): void
    {
        $booking->loadMissing(['shipper']);
        $trackingUrl = self::trackingUrl($booking->tracking_number);

        $message = "*[FastCargo Delivery Completed]*\n"
            ."Waybill: *{$booking->tracking_number}*\n"
            ."Status: *DELIVERED*\n"
            ."Signed by: {$recipientName}\n"
            ."Receipt & timeline: {$trackingUrl}";

        $shipperPhone = self::resolveBookingPhone($booking);
        if ($shipperPhone !== null) {
            self::dispatchMessage($shipperPhone, $message, 'booking_delivered_shipper');
        }

        if ($recipientPhone !== null && WaGatewayClient::normalizePhone($recipientPhone) !== WaGatewayClient::normalizePhone((string) $shipperPhone)) {
            self::dispatchMessage($recipientPhone, $message, 'booking_delivered_recipient');
        }
    }

    public static function notifyIncidentUpdate(OpsIncidentEscalation $incident, string $decisionLabel): void
    {
        $incident->loadMissing(['cargoBooking', 'reporter.user']);
        $operatorPhone = $incident->reporter?->user?->phone;
        if (! is_string($operatorPhone) || trim($operatorPhone) === '') {
            return;
        }

        $trackingNo = $incident->cargoBooking?->tracking_number ?? '-';
        $message = "*[FastCargo Incident Governance]*\n"
            ."Ticket: *{$incident->incident_ticket_no}*\n"
            ."Waybill: {$trackingNo}\n"
            ."Decision: *{$decisionLabel}*";

        self::dispatchMessage($operatorPhone, $message, 'incident_review');
    }

    public static function notifyCustomerRefunded(
        OpsCargoBooking $booking,
        string $refundRef,
        float $refundAmount,
        float $demurrageAmount = 0.0,
        string $ticketNo = ''
    ): void {
        $booking->loadMissing(['shipper']);
        $phone = self::resolveBookingPhone($booking);
        if ($phone === null) {
            return;
        }

        $isPartial = $demurrageAmount > 0.0;
        $title = $isPartial ? 'Partial Escrow Refund & Hub Demurrage Settlement' : 'Full Escrow Refund Approved';
        $demurrageLine = $isPartial
            ? "\nHub Demurrage Deduction: IDR ".number_format($demurrageAmount, 0, ',', '.')
            : '';
        $ticketLine = $ticketNo !== '' ? "\nIncident Ticket: {$ticketNo}" : '';

        $message = "*[FastCargo {$title}]*\n"
            ."Waybill: *{$booking->tracking_number}*\n"
            ."Refund Reference: *{$refundRef}*\n"
            .'Refund Amount: *IDR '.number_format($refundAmount, 0, ',', '.')."*{$demurrageLine}{$ticketLine}\n"
            .'Track: '.self::trackingUrl($booking->tracking_number);

        self::dispatchMessage($phone, $message, 'customer_escrow_refund');
    }

    public static function notifyOperatorApplicationApproved(AdmOperatorInvitation $invitation, string $registrationUrl): void
    {
        $message = "*[FastCargo Operator Onboarding]*\n"
            ."Hello {$invitation->name}, your FastCargo Terminal Operator application for *{$invitation->hub_name}* has been *APPROVED*.\n"
            ."Activate your operator account here:\n{$registrationUrl}";

        self::dispatchMessage($invitation->phone, $message, 'operator_approved');
    }

    /**
     * Notify Origin & Destination Country Operators ONLY when a cross-border invoice settles (transit countries excluded).
     */
    public static function notifyCountryPreAlert(OpsCargoBooking $booking): void
    {
        $booking->loadMissing(['originHub', 'destinationHub', 'route.originPort', 'route.destinationPort']);
        $originHub = $booking->originHub ?? $booking->route?->originPort;
        $destHub = $booking->destinationHub ?? $booking->route?->destinationPort;

        $origCountry = strtoupper((string) ($originHub?->country_code ?? ''));
        $destCountry = strtoupper((string) ($destHub?->country_code ?? ''));

        if ($origCountry === '' || $destCountry === '' || $origCountry === $destCountry) {
            return;
        }

        if ($booking->pre_alert_sent_at === null) {
            $booking->update(['pre_alert_sent_at' => now()]);
        }

        $countryOps = OpsOperatorProfile::with('user')
            ->where('scope_level', OpsOperatorProfile::SCOPE_COUNTRY_OPERATOR)
            ->whereIn('country_code', [$origCountry, $destCountry])
            ->whereHas('user', fn ($q) => $q->where('status', 'ACTIVE'))
            ->get();

        $tierLabel = $booking->service_tier ?: OpsCargoBooking::SERVICE_TIER_REGULAR;
        $corridor = ($originHub?->id ?? $origCountry).' -> '.($destHub?->id ?? $destCountry);
        $message = "*[FastCargo Cross-Border Pre-Alert]*\n"
            ."Waybill: *{$booking->tracking_number}* ({$tierLabel})\n"
            ."Corridor: {$corridor}\n"
            .'Customs Export/Import desk alert: Invoice PAID_SETTLED & Escrow funded.';

        foreach ($countryOps as $onProfile) {
            $phone = $onProfile->user?->phone;
            if (is_string($phone) && trim($phone) !== '') {
                self::dispatchMessage($phone, $message, 'country_pre_alert');
            }
        }
    }

    /**
     * Report completed route leg automatically to the responsible Hub Officer (PJH) or fallback Country Operator.
     */
    public static function notifyLegCompletedReport(
        OpsCargoBooking $booking,
        OpsShipmentLeg $leg,
        ?OpsOperatorProfile $recipient
    ): void {
        if (! $recipient) {
            return;
        }

        $recipient->loadMissing('user');
        $phone = $recipient->user?->phone;
        if (! is_string($phone) || trim($phone) === '') {
            return;
        }

        $leg->loadMissing(['fromHub', 'toHub']);
        $segment = ($leg->from_hub_id ?? 'PIN').' -> '.($leg->to_hub_id ?? 'PIN');
        $roleLabel = $recipient->isHubOperator()
            ? 'PJH Hub Report'
            : 'Country Fallback Report';

        $message = "*[FastCargo Route Completion Report]*\n"
            ."To: *{$roleLabel}* ({$recipient->country_code})\n"
            ."Waybill: *{$booking->tracking_number}*\n"
            ."Leg #{$leg->sequence_order}: *{$leg->leg_type}* ({$leg->transport_mode})\n"
            ."Segment: {$segment}\n"
            ."Status: *COMPLETED*\n"
            .'Track: '.self::trackingUrl($booking->tracking_number);

        self::dispatchMessage($phone, $message, 'leg_completion_report');
    }

    private static function resolveBookingPhone(OpsCargoBooking $booking): ?string
    {
        $phone = $booking->shipper?->phone;

        return is_string($phone) && trim($phone) !== '' ? trim($phone) : null;
    }

    private static function dispatchMessage(?string $phone, string $message, string $tag): void
    {
        if (! is_string($phone) || trim($phone) === '') {
            return;
        }

        $normalized = WaGatewayClient::normalizePhone($phone);
        if (strlen($normalized) < 8) {
            return;
        }

        SendWhatsAppNotification::dispatch($normalized, $message, $tag)->afterCommit();
    }
}
