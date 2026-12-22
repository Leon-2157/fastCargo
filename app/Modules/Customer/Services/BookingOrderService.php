<?php

namespace App\Modules\Customer\Services;

use App\Modules\Operator\Services\OperatorAssignmentService;
use App\Modules\Shared\Models\AdmInvoice;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsTrackingEvent;
use App\Modules\Shared\Models\Port;
use App\Modules\Shared\Models\Route;
use App\Modules\Shared\Models\User;
use App\Modules\Shared\Services\ComplianceScreeningService;
use App\Modules\Shared\Services\CustomsDocumentCheckout;
use App\Modules\Shared\Services\CustomsDocumentPrerequisite;
use App\Modules\Shared\Services\ExchangeRateService;
use App\Modules\Shared\Services\PromoCheckoutService;
use App\Modules\Shared\Services\RoutingEngineService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class BookingOrderService
{
    public function __construct(
        private RoutingEngineService $routing,
        private OperatorAssignmentService $assignment,
        private ExchangeRateService $rates,
        private ComplianceScreeningService $compliance,
        private PromoCheckoutService $promos,
    ) {}

    public static function finalPayableIdr(float $net): float
    {
        // Round the open balance before issuing an invoice, never in the QR payload.
        // A small positive balance must remain payable rather than auto-settle as zero.
        return $net <= 0 ? 0.0 : max(1.0, round($net));
    }

    public function create(User $user, Port $from, Port $to, array $plan, array $cargo, array $items, int $transitDays = 2, ?string $promoCode = null, bool $useCredit = false, ?User $actor = null): array
    {
        return DB::transaction(function () use ($user, $from, $to, $plan, $cargo, $items, $transitDays, $promoCode, $useCredit, $actor): array {
            $user = User::lockForUpdate()->findOrFail($user->id);
            abort_unless($user->isActive() && ! $user->anonymized_at, 403);
            $effectiveFrom = $this->resolveEffectivePort($plan['effective_origin_hub'] ?? null, $from);
            $effectiveTo = $this->resolveEffectivePort($plan['effective_destination_hub'] ?? null, $to);

            $this->compliance->assertAllowed($this->compliance->screen(
                $cargo['hs_code'], array_column($items, 'item_name'), array_column($plan['legs'], 'transport_mode'), $effectiveTo->country_code,
            ));
            $route = $effectiveFrom->id !== $effectiveTo->id ? $this->findRoute($effectiveFrom, $effectiveTo, $plan, $plan['transit_days'] ?? $transitDays) : null;
            $hours = (float) ($plan['estimated_transit_hours'] ?? 0);
            $eta = $hours > 0 ? now()->addSeconds((int) round($hours * 3600)) : null;
            $booking = OpsCargoBooking::create([
                ...$cargo,
                'tracking_number' => 'RPN-'.date('Ymd').'-'.Str::upper(Str::random(4)),
                'shipper_id' => $user->id,
                'original_eta_at' => $eta,
                'current_eta_at' => $eta,
                'eta_reason' => $eta ? 'Booking estimate' : null,
                'eta_source' => $eta ? 'booking' : null,
                'total_distance_km' => $plan['total_distance_km'] ?? null,
                'route_id' => $route?->id,
                'booking_type' => 'RETAIL_LCL',
                'service_tier' => $plan['service_tier'],
                'origin_hub_id' => $effectiveFrom->id,
                'destination_hub_id' => $effectiveTo->id,
                'cargo_status' => 'BOOKED',
                'customs_channel' => 'GREEN_CHANNEL',
                'assigned_operator_id' => $this->assignment->resolveAssigneeForHub($effectiveFrom->id)?->id,
            ]);
            $this->routing->persistLegsForBooking($booking, $plan['legs']);
            $booking->items()->createMany($items);
            OpsTrackingEvent::create([
                'cargo_booking_id' => $booking->id,
                'event_type' => 'booking_created',
                'source' => 'booking',
                'actor_role' => $actor?->isOperator() ? 'operator' : 'customer',
                'actor_user_id' => $actor?->id ?? $user->id,
                'event_name' => "Consignment Booked ({$plan['service_tier']}, ".count($plan['legs']).' legs planned)',
                'current_status' => 'BOOKED',
                'event_timestamp' => now(),
            ]);
            $displayCurrency = $this->rates->activeCurrency();
            $gross = (float) $plan['total_fee_idr'];
            $reductions = $this->promos->reserve($booking, $gross, $promoCode, $useCredit);
            $netBeforeRounding = max(0.0, round($gross - $reductions['promo_discount_idr'] - $reductions['credit_used_idr'], 2));
            $payable = self::finalPayableIdr($netBeforeRounding);
            $snapshot = $this->rates->convertFromIdr($payable, $displayCurrency);
            $documentsReady = app(CustomsDocumentPrerequisite::class)->status($booking)['ready'];
            $invoice = AdmInvoice::create([
                'invoice_number' => 'INV-'.date('Ymd').'-'.Str::upper(Str::random(4)),
                'user_id' => $user->id,
                'cargo_booking_id' => $booking->id,
                'total_invoice_amount' => $payable,
                'rounding_adjustment_idr' => round($payable - $netBeforeRounding, 2),
                ...$reductions,
                'display_amount' => $snapshot['amount'],
                'currency' => 'IDR',
                'currency_code' => $displayCurrency,
                'exchange_rate_locked' => 1,
                'exchange_rate_snapshot' => $snapshot['rate_to_idr'],
                'due_date' => now()->addDays(7)->toDateString(),
                'payment_status' => AdmInvoice::STATUS_UNPAID,
                'awaiting_customs_review' => ! $documentsReady,
            ]);

            if ($payable <= 0 && $documentsReady) {
                app(CustomsDocumentCheckout::class)->settleCoveredInvoice($booking, $invoice);
            }

            return [$booking, $invoice];
        });
    }

    private function resolveEffectivePort(mixed $effectiveHub, Port $fallback): Port
    {
        if ($effectiveHub instanceof Port) {
            return $effectiveHub;
        }

        if (is_string($effectiveHub) && $effectiveHub !== '' && $effectiveHub !== $fallback->id) {
            return Port::find($effectiveHub) ?? $fallback;
        }

        return $fallback;
    }

    private function findRoute(Port $from, Port $to, array $plan, int $transitDays): Route
    {
        $mode = $plan['linehaul_mode'] === 'TRUCK' ? 'LAND' : $plan['linehaul_mode'];
        $existing = Route::query()
            ->where('origin_port_id', $from->id)
            ->where('destination_port_id', $to->id)
            ->where('transport_mode', $mode)
            ->orderByDesc('updated_at')
            ->orderBy('id')
            ->first();

        if ($existing !== null) {
            if (! $existing->is_active) {
                throw ValidationException::withMessages([
                    'serviceTier' => __('The selected shipping corridor (:origin -> :destination via :mode) is currently deactivated.', [
                        'origin' => $existing->origin_port_id,
                        'destination' => $existing->destination_port_id,
                        'mode' => $existing->transport_mode,
                    ]),
                ]);
            }

            return $existing;
        }

        return Route::firstOrCreate([
            'origin_port_id' => $from->id, 'destination_port_id' => $to->id,
            'transport_mode' => $mode,
        ], ['transit_days' => $transitDays, 'base_rate_idr' => $plan['base_freight_idr'], 'is_active' => true]);
    }
}
