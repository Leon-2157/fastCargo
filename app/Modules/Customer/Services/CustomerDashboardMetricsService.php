<?php

namespace App\Modules\Customer\Services;

use App\Modules\Shared\Models\AdmInvoice;
use App\Modules\Shared\Models\CustomerCreditLedger;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\User;
use App\Modules\Shared\Services\ExchangeRateService;
use Illuminate\Database\Eloquent\Builder;

class CustomerDashboardMetricsService
{
    public function __construct(
        private ExchangeRateService $fx,
        private CustomerTrafficSeries $traffic,
        private ConsignmentPosition $position,
        private CustomerDashboardActivity $activity,
    ) {}

    public function buildFor(User $user, string $displayCurrency): array
    {
        $currency = $this->fx->normalizeCurrency($displayCurrency);
        $bookings = OpsCargoBooking::where('shipper_id', $user->id);
        $valid = (clone $bookings)->whereNotIn('cargo_status', ['DRAFT', 'CANCELLED']);
        $invoices = AdmInvoice::where('user_id', $user->id);
        $paid = (clone $invoices)->where('payment_status', 'PAID_SETTLED');

        return [
            'kpis' => $this->kpis($bookings, $invoices, $paid, $currency),
            'traffic' => $this->traffic->build($valid, $paid, $currency),
            'consignments' => $this->consignments($bookings),
            'mode_sla' => $this->modeSla($valid),
            'next_actions' => $this->activity->actions($bookings, $invoices, $currency),
            'activity_feed' => $this->activity->feed($user),
            'unread_notification_count' => $user->unreadNotifications()->count(),
            'credit_wallet' => [
                'balance_idr' => (float) ($user->credit_balance_idr ?? 0),
                'formatted' => $this->fx->convertFromIdr((float) ($user->credit_balance_idr ?? 0), $currency)['formatted'],
                'ledger' => CustomerCreditLedger::where('user_id', $user->id)->latest()->orderByDesc('id')->limit(8)->get(),
            ],
        ];
    }

    private function kpis(Builder $bookings, Builder $invoices, Builder $paid, string $currency): array
    {
        $month = now()->startOfMonth()->toImmutable();
        $paidTotal = fn ($start, $end) => (clone $paid)->whereRaw('COALESCE(paid_at, updated_at) >= ? AND COALESCE(paid_at, updated_at) < ?', [$start, $end])
            ->selectRaw('COUNT(*) AS qty, COALESCE(SUM(total_invoice_amount + COALESCE(credit_used_idr, 0)), 0) AS amount')->toBase()->first();
        $current = $paidTotal($month, $month->addMonth());
        $previous = $paidTotal($month->subMonth(), $month);
        $unpaid = (clone $invoices)->whereIn('payment_status', AdmInvoice::OUTSTANDING)
            ->selectRaw("COUNT(*) AS qty, SUM(total_invoice_amount) AS amount, SUM(CASE WHEN payment_status = 'OVERDUE' THEN 1 ELSE 0 END) AS overdue")->toBase()->first();
        $active = (clone $bookings)->whereNotIn('cargo_status', OpsCargoBooking::INACTIVE);
        $held = (clone $bookings)->onHold()->selectRaw("COUNT(*) AS qty, SUM(CASE WHEN cargo_status = 'WEATHER_HOLD' THEN 1 ELSE 0 END) AS weather,
            SUM(CASE WHEN cargo_status = 'CUSTOMS_HOLD' OR customs_channel IN ('RED', 'RED_CHANNEL') THEN 1 ELSE 0 END) AS customs")->toBase()->first();

        return [
            'active' => ['count' => $active->count(), 'in_transit_count' => $active->whereIn('cargo_status', ['IN_TRANSIT', 'SAILING'])->count(), 'href' => route('customer.bookings.index', ['status' => 'ACTIVE_TRANSIT'])],
            'monthly_spend' => ['amount_idr' => (float) $current->amount, 'formatted' => $this->fx->convertFromIdr((float) $current->amount, $currency)['formatted'],
                'delta_pct' => $previous->amount > 0 ? round(100 * ($current->amount - $previous->amount) / $previous->amount, 1) : null,
                'paid_count' => (int) $current->qty, 'href' => route('customer.invoices.index', ['status' => 'PAID_SETTLED'])],
            'unpaid' => ['amount_idr' => (float) $unpaid->amount, 'formatted' => $this->fx->convertFromIdr((float) $unpaid->amount, $currency)['formatted'],
                'invoice_count' => (int) $unpaid->qty, 'overdue_count' => (int) $unpaid->overdue, 'href' => route('customer.invoices.index', ['status' => 'UNPAID'])],
            'on_hold' => ['count' => (int) $held->qty, 'customs_count' => (int) $held->customs, 'weather_count' => (int) $held->weather, 'href' => route('customer.bookings.index', ['status' => 'hold'])],
        ];
    }

    private function consignments(Builder $bookings): array
    {
        return (clone $bookings)->with(['originHub', 'destinationHub', 'route.originPort', 'route.destinationPort', 'shipmentLegs.fromHub', 'shipmentLegs.toHub'])
            ->withExists(['invoices as trackable' => fn ($q) => $q->where('payment_status', 'PAID_SETTLED')])
            ->orderByRaw("CASE WHEN cargo_status = 'DELIVERED' THEN 1 WHEN cargo_status IN ('CANCELLED', 'FAILED', 'DRAFT') THEN 2 ELSE 0 END")
            ->latest()->orderByDesc('id')->limit(20)->get()->map(function ($booking) {
                $position = $this->position->describe($booking);
                $status = $booking->cargo_status;
                $held = in_array($status, OpsCargoBooking::HOLDS) || (in_array($booking->customs_channel, ['RED', 'RED_CHANNEL']) && ! in_array($status, OpsCargoBooking::INACTIVE));

                return $position + ['id' => $booking->id, 'tracking_number' => $booking->tracking_number, 'service_tier' => $booking->service_tier ?? 'REGULAR',
                    'cargo_status' => $status, 'status_tone' => $status === 'DELIVERED' ? 'emerald' : ($held ? 'amber' : 'cyan'),
                    'trackable' => (bool) $booking->trackable, 'legs_count' => $booking->shipmentLegs->count(), 'detail_url' => route('customer.bookings.show', $booking),
                    'search_haystack' => mb_strtolower(implode(' ', [$booking->tracking_number, $position['corridor'], $position['realtime_location']]))];
            })->all();
    }

    private function modeSla(Builder $valid): array
    {
        $linehaul = "SELECT transport_mode FROM ops_shipment_legs WHERE cargo_booking_id = ops_cargo_bookings.id
            ORDER BY CASE WHEN leg_type LIKE '%LINEHAUL' THEN 0 ELSE 1 END, distance_km DESC, sequence_order LIMIT 1";
        $groups = (clone $valid)->leftJoin('routes', 'routes.id', '=', 'ops_cargo_bookings.route_id')
            ->selectRaw("COALESCE(($linehaul), routes.transport_mode, CASE WHEN service_tier = 'EXPRESS' THEN 'AIR' ELSE 'TRUCK' END) AS mode, COUNT(*) AS qty")
            ->groupBy('mode')->pluck('qty', 'mode');
        $total = (int) $groups->sum();
        $modes = [];
        foreach (['SEA', 'AIR', 'TRUCK'] as $mode) {
            $count = $mode === 'TRUCK' ? $total - $groups->get('AIR', 0) - $groups->get('SEA', 0) : (int) $groups->get($mode, 0);
            $modes[$mode] = ['count' => $count, 'pct' => round(100 * $count / max(1, $total), 1)];
        }
        $delivered = (clone $valid)->where('cargo_status', 'DELIVERED');
        $count = $delivered->count();
        $onTime = $delivered->whereDoesntHave('shipmentLegs', fn ($q) => $q->where('sla_status', 'BREACHED'))->count();

        return ['modes' => $modes, 'total_valid' => $total, 'sla' => ['delivered_count' => $count, 'on_time_count' => $onTime, 'on_time_pct' => $count ? round(100 * $onTime / $count, 1) : null]];
    }
}
