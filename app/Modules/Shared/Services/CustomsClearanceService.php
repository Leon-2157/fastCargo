<?php

namespace App\Modules\Shared\Services;

use App\Jobs\SendWhatsAppNotification;
use App\Modules\Shared\Models\OpsShipmentLeg;
use App\Modules\Shared\WhatsApp\WaGatewayClient;
use App\Notifications\CustomsHoldNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CustomsClearanceService
{
    public function update(OpsShipmentLeg $leg, array $data): void
    {
        DB::transaction(function () use ($leg, $data): void {
            $leg = OpsShipmentLeg::lockForUpdate()->findOrFail($leg->id);
            if (in_array($leg->status, [OpsShipmentLeg::STATUS_COMPLETED, OpsShipmentLeg::STATUS_CANCELLED, OpsShipmentLeg::STATUS_FAILED], true)) {
                throw ValidationException::withMessages(['customs_status' => 'This leg cannot be updated.']);
            }

            $now = now();
            $holding = $data['customs_status'] === 'CUSTOMS_HOLD';
            $newHold = $holding && ! $leg->sla_paused_at;
            $leg->fill([
                'customs_status' => $holding ? 'CUSTOMS_HOLD' : ($leg->sla_paused_at ? 'RELEASED' : 'GREEN_CLEARED'),
                'customs_reference' => $data['customs_reference'] ?? $leg->customs_reference,
                'customs_notes' => $data['customs_notes'] ?? null,
                'customs_cleared_at' => $holding ? null : $now,
            ]);
            if ($holding) {
                $leg->sla_paused_at ??= $now;
            } elseif ($leg->sla_paused_at) {
                $leg->sla_due_at = $leg->sla_due_at?->addSeconds((int) max(0, $leg->sla_paused_at->diffInSeconds($now, false)));
                $leg->sla_paused_at = null;
            }

            $leg->save();

            if ($newHold) {
                DB::afterCommit(fn () => $this->notifyCustomer($leg));
            }
        });
    }

    private function notifyCustomer(OpsShipmentLeg $leg): void
    {
        $booking = $leg->cargoBooking;
        $user = $booking?->shipper;
        if (! $user) {
            return;
        }

        $url = route('customer.bookings.show', $booking->id).'#customs';
        $message = 'Customs requires revised documents for shipment '.$booking->tracking_number.'.';
        $user->notify(new CustomsHoldNotification($booking->tracking_number, $message, $url));

        $phone = WaGatewayClient::normalizePhone((string) $user->phone);
        if (strlen($phone) >= 8 && $user->notificationChannelEnabled('whatsapp')) {
            SendWhatsAppNotification::dispatch($phone, $message."\n".$url, 'customs_hold');
        }
    }
}
