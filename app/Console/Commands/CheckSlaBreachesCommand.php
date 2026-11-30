<?php

namespace App\Console\Commands;

use App\Jobs\SendWhatsAppNotification;
use App\Modules\Shared\Models\OpsOperatorProfile;
use App\Modules\Shared\Models\OpsShipmentLeg;
use App\Modules\Shared\WhatsApp\WaGatewayClient;
use App\Notifications\ShipmentStatusNotification;
use Illuminate\Console\Command;
use Throwable;

class CheckSlaBreachesCommand extends Command
{
    protected $signature = 'ops:check-sla-breaches';

    protected $description = 'Detect approaching or breached leg SLAs and escalate to responsible Country Operators.';

    public function handle(): int
    {
        $now = now();
        $warningCount = 0;
        $breachedCount = 0;

        $legs = OpsShipmentLeg::with(['cargoBooking', 'fromHub', 'toHub'])
            ->whereNotNull('sla_due_at')
            ->whereNull('sla_paused_at')
            ->whereNotIn('status', [
                OpsShipmentLeg::STATUS_COMPLETED,
                OpsShipmentLeg::STATUS_CANCELLED,
                OpsShipmentLeg::STATUS_FAILED,
            ])
            ->get();

        foreach ($legs as $leg) {
            $booking = $leg->cargoBooking;
            if (! $booking) {
                continue;
            }

            // Pause SLA countdown while cargo is in CUSTOMS_HOLD.
            $legCustoms = strtoupper((string) ($leg->getAttribute('customs_status') ?? ''));
            $bookingCustoms = strtoupper((string) ($booking->getAttribute('customs_status') ?? ''));
            if ($legCustoms === 'CUSTOMS_HOLD' || $bookingCustoms === 'CUSTOMS_HOLD' || $booking->cargo_status === 'CUSTOMS_HOLD') {
                continue;
            }

            $startAt = $leg->departed_at ?? $leg->created_at ?? $now->copy()->subHours(24);
            $totalSeconds = max(60, $startAt->diffInSeconds($leg->sla_due_at, false));
            $remainingSeconds = $now->diffInSeconds($leg->sla_due_at, false);

            if ($remainingSeconds <= 0) {
                $updates = ['sla_status' => 'BREACHED'];
                if ($leg->sla_escalated_at === null) {
                    $updates['sla_escalated_at'] = $now;
                    $this->escalateToCountryOperator($leg, $booking->tracking_number);
                }
                $leg->update($updates);
                $breachedCount++;
            } elseif ($remainingSeconds < ($totalSeconds * 0.20)) {
                if ($leg->sla_status !== 'BREACHED') {
                    $leg->update(['sla_status' => 'WARNING']);
                    $warningCount++;
                }
            } elseif ($leg->sla_status !== 'ON_TRACK') {
                $leg->update(['sla_status' => 'ON_TRACK']);
            }
        }

        $this->info("SLA Watchdog complete: {$warningCount} warning(s), {$breachedCount} breached.");

        return self::SUCCESS;
    }

    private function escalateToCountryOperator(OpsShipmentLeg $leg, string $trackingNumber): void
    {
        $countryCode = strtoupper((string) ($leg->fromHub?->country_code ?? $leg->toHub?->country_code ?? ''));
        if ($countryCode === '') {
            return;
        }

        $countryOperators = OpsOperatorProfile::with('user')
            ->where('scope_level', OpsOperatorProfile::SCOPE_COUNTRY_OPERATOR)
            ->where('country_code', $countryCode)
            ->whereHas('user', fn ($q) => $q->where('status', 'ACTIVE'))
            ->get();

        foreach ($countryOperators as $onProfile) {
            $user = $onProfile->user;
            if (! $user) {
                continue;
            }

            try {
                $user->notify(new ShipmentStatusNotification(
                    $trackingNumber,
                    'BREACHED',
                    __('SLA Breach Alert (:country)', ['country' => $countryCode]),
                    __('Leg #:seq (:type) exceeded SLA deadline.', [
                        'seq' => $leg->sequence_order,
                        'type' => __(ucwords(strtolower(str_replace('_', ' ', (string) $leg->leg_type)))),
                    ]),
                    route('operator.bookings.show', $leg->cargo_booking_id, false)
                ));
            } catch (Throwable) {
            }

            if (is_string($user->phone) && trim($user->phone) !== '' && $user->notificationChannelEnabled('whatsapp')) {
                $phone = WaGatewayClient::normalizePhone($user->phone);
                if (strlen($phone) >= 8) {
                    $msg = "*[FastCargo SLA Watchdog]*\n"
                        ."Country Desk: *{$countryCode}*\n"
                        ."Waybill: *{$trackingNumber}*\n"
                        ."Leg #{$leg->sequence_order} ({$leg->leg_type}) has *BREACHED* its SLA deadline.";
                    SendWhatsAppNotification::dispatch($phone, $msg, 'sla_breach_escalation');
                }
            }
        }
    }
}
