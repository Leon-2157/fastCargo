<?php

namespace App\Modules\Shared\Services;

use App\Jobs\SendWhatsAppNotification;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsShipmentLeg;
use App\Modules\Shared\WhatsApp\WaGatewayClient;
use App\Notifications\DeliveryPreferenceNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;

class DeliveryPreferenceService
{
    public const OPTIONS = [
        'MORNING' => 'Morning', 'AFTERNOON' => 'Afternoon',
        'EVENING' => 'Evening', 'SELF_PICKUP' => 'Self-pickup',
    ];

    public function reachedDestination(OpsShipmentLeg $leg): void
    {
        if ($leg->leg_type === OpsShipmentLeg::TYPE_LAST_MILE || ! $leg->to_hub_id) {
            return;
        }

        DB::transaction(function () use ($leg): void {
            $booking = OpsCargoBooking::query()->with('shipper')->lockForUpdate()->find($leg->cargo_booking_id);
            if (! $booking || $booking->isExecutionHalted() || $booking->delivery_preference_sent_at) {
                return;
            }

            $lastMileFromHubId = $booking->shipmentLegs()
                ->where('leg_type', OpsShipmentLeg::TYPE_LAST_MILE)
                ->orderByDesc('sequence_order')
                ->value('from_hub_id');

            $reachedDestinationHub = $booking->destination_hub_id === $leg->to_hub_id
                || ($lastMileFromHubId !== null && $lastMileFromHubId === $leg->to_hub_id);

            if (! $reachedDestinationHub) {
                return;
            }

            $booking->forceFill(['delivery_preference_sent_at' => now()])->save();
            $signed = URL::temporarySignedRoute('delivery-preference', now()->addDays(3), ['booking' => $booking], absolute: false);
            $url = rtrim((string) config('app.portal_urls.landing'), '/').$signed;
            $shipper = $booking->shipper;
            $email = $booking->recipient_email ?: $shipper?->email;
            $phone = WaGatewayClient::normalizePhone((string) ($booking->recipient_phone ?: $shipper?->phone));
            $emailEnabled = ! $shipper || $shipper->notificationChannelEnabled('email');
            $whatsappEnabled = ! $shipper || $shipper->notificationChannelEnabled('whatsapp');
            $notice = new DeliveryPreferenceNotification($booking->tracking_number, $url);

            DB::afterCommit(function () use ($email, $phone, $emailEnabled, $whatsappEnabled, $notice): void {
                if ($email && $emailEnabled) {
                    Notification::route('mail', $email)->notify($notice);
                }
                if (strlen($phone) >= 8 && $whatsappEnabled) {
                    SendWhatsAppNotification::dispatch($phone, $notice->text(), 'delivery_preference');
                }
            });
        });
    }

    public function available(OpsCargoBooking $booking): bool
    {
        return $booking->delivery_preference_sent_at && ! $booking->isExecutionHalted()
            && $booking->cargo_status !== 'OUT_FOR_DELIVERY';
    }
}
