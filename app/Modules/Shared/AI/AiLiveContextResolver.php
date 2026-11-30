<?php

namespace App\Modules\Shared\AI;

use App\Modules\Shared\Models\AdmEscrowLedger;
use App\Modules\Shared\Models\AdmInvoice;
use App\Modules\Shared\Models\AdmOperatorInvitation;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsIncidentEscalation;
use App\Modules\Shared\Models\OpsManifest;
use App\Modules\Shared\Models\OpsShipmentLeg;
use App\Modules\Shared\Models\Port;
use App\Modules\Shared\Models\User;
use App\Modules\Shared\Services\KnowledgeArticleSearch;
use App\Modules\Shared\Services\Routing\RouteTariffCalculator;
use App\Modules\Shared\Services\RoutingEngineService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

class AiLiveContextResolver
{
    public function __construct(private readonly RoutingEngineService $routing, private readonly RouteTariffCalculator $tariffs) {}

    /**
     * @param  array<string, mixed>  $pageContext
     * @return array<string, mixed>
     */
    public function resolve(string $message, ?User $user, string $scope, array $pageContext = []): array
    {
        preg_match_all('/\bRPN-[A-Z0-9]+(?:-[A-Z0-9]+)*\b/i', $message, $matches);
        $waybills = array_slice(array_unique(array_map('strtoupper', $matches[0])), 0, 5);
        $quote = preg_match('/\b(ongkir|tarif|harga|biaya kirim|rates?|tariffs?|quotes?|freight cost|shipping cost)\b/i', $message)
            ? $this->quote($message)
            : null;
        $facts = $quote !== null ? ['rate_quote' => $quote] : [];
        if ($articles = app(KnowledgeArticleSearch::class)->find($message)) {
            $facts['knowledge_articles'] = $articles;
        }
        $scope = $user?->isActive() ? match (true) {
            $scope === 'customer' && $user->isRetail() => 'customer',
            $scope === 'operator' && $user->isOperator() => 'operator',
            $scope === 'admin' && $user->isAdmin() => 'admin',
            default => 'public',
        } : 'public';

        preg_match_all('/\bINV-[A-Z0-9]+(?:-[A-Z0-9]+)*\b/i', $message, $invoiceMatches);
        if ($invoiceMatches[0] !== []) {
            $numbers = array_slice(array_unique(array_map('strtoupper', $invoiceMatches[0])), 0, 5);
            $facts['requested_invoices'] = $numbers;
            $facts['invoice_records'] = (match ($scope) {
                'customer' => AdmInvoice::where('user_id', $user->id)->whereIn('invoice_number', $numbers)->get(),
                'admin' => AdmInvoice::whereIn('invoice_number', $numbers)->get(),
                default => collect(),
            })->map(fn (AdmInvoice $invoice) => [
                'number' => $invoice->invoice_number, 'amount' => $invoice->total_invoice_amount, 'status' => $invoice->payment_status,
            ])->all();
        }

        if ($scope === 'public') {
            if ($waybills !== []) {
                $facts['requested_waybills'] = $waybills;
                $facts['shipments'] = $this->shipments(OpsCargoBooking::query(), $waybills, true);
            }

            return $facts;
        }

        if ($pageContext !== []) {
            $facts['page_context'] = $pageContext;
        }

        $bookings = OpsCargoBooking::query();
        $profile = $scope === 'operator' ? $user->operatorProfile : null;
        if ($scope === 'customer') {
            $bookings->where('shipper_id', $user->id);
        } elseif ($scope === 'operator') {
            $bookings = $bookings->forOperatorCountry($profile);
        }

        if ($waybills !== []) {
            $facts['requested_waybills'] = $waybills;
            $facts['shipments'] = $this->shipments(clone $bookings, $waybills);
            $bookings->whereIn('tracking_number', $waybills);
        } elseif (preg_match('/\b(shipments?|bookings?|deliveries|resi|kiriman|pengiriman)\b/i', $message)) {
            $facts['booking_counts'] = (clone $bookings)->selectRaw('cargo_status, count(*) as total')->groupBy('cargo_status')->pluck('total', 'cargo_status');
            if ($scope === 'customer') {
                $facts['shipments'] = $this->shipments(clone $bookings);
                $facts['unpaid_invoices'] = AdmInvoice::where('user_id', $user->id)->whereIn('payment_status', AdmInvoice::OUTSTANDING)->count();
            }
        }

        if ($scope === 'customer' && preg_match('/\b(invoices?|bills?|billing|unpaid|overdue|partially_paid|payments?|paid|lunas|dibayar|wallets?|credits?|balances?|tagihan|faktur|belum\s+dibayar|belum\s+lunas|bayar|pembayaran|dompet|saldo|kredit)\b/i', $message)) {
            $outstandingQuery = AdmInvoice::where('user_id', $user->id)->whereIn('payment_status', AdmInvoice::OUTSTANDING);
            $facts['credit_balance_idr'] = (float) ($user->credit_balance_idr ?? 0);
            $facts['outstanding_invoices_count'] = (clone $outstandingQuery)->count();
            $facts['outstanding_invoices_total_idr'] = (float) (clone $outstandingQuery)->sum('total_invoice_amount');
            $facts['unpaid_invoices'] = $facts['outstanding_invoices_count'];
            $facts['outstanding_invoices'] = (clone $outstandingQuery)
                ->latest()
                ->limit(10)
                ->get(['invoice_number', 'cargo_booking_id', 'total_invoice_amount', 'promo_discount_idr', 'credit_used_idr', 'payment_status', 'due_date'])
                ->map(fn (AdmInvoice $invoice): array => [
                    'invoice_number' => $invoice->invoice_number,
                    'status' => $invoice->payment_status,
                    'amount_idr' => (float) $invoice->total_invoice_amount,
                    'promo_discount_idr' => (float) ($invoice->promo_discount_idr ?? 0),
                    'credit_used_idr' => (float) ($invoice->credit_used_idr ?? 0),
                    'due_date' => $invoice->due_date?->toDateString(),
                ])
                ->all();
        }

        if (preg_match('/\b(escrow|payout|refund|dana|settlement)\b/i', $message)) {
            $facts['escrow'] = AdmEscrowLedger::whereIn('cargo_booking_id', (clone $bookings)->select('id'))
                ->selectRaw('escrow_status, count(*) as total, sum(total_paid_amount) as paid_idr, sum(refunded_amount) as refunded_idr')
                ->groupBy('escrow_status')->get()->toArray();
        }
        if (preg_match('/\b(incidents?|claims?|klaim|insiden|breaches?)\b/i', $message)) {
            $facts['incidents'] = OpsIncidentEscalation::whereIn('cargo_booking_id', (clone $bookings)->select('id'))
                ->when($scope === 'customer', fn (Builder $query) => $query->where('reported_by_role', 'CUSTOMER'))
                ->selectRaw('approval_status, count(*) as total')->groupBy('approval_status')->pluck('total', 'approval_status');
        }
        if ($scope !== 'customer' && preg_match('/\b(manifests?|dispatch|voyage|kapal|manifes)\b/i', $message)) {
            $manifests = OpsManifest::query();
            if ($scope === 'operator') {
                $manifests = $manifests->forOperatorCountry($profile);
            }
            $facts['manifest_counts'] = $manifests->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        }

        if ($scope === 'operator' && preg_match('/\b(ops|brief|workload|pending|actions?|dispatch|hubs?|duty|handover|incidents?|customs|holds?|manifests?|ringkas|ringkasan|operasi|beban|tugas|tunda|siap|antrian|insiden|bea\s*cukai|manifes|segel)\b/i', $message)) {
            $countryCode = strtoupper((string) ($profile?->country_code ?? ''));
            $terminalStatuses = [
                OpsCargoBooking::STATUS_DELIVERED,
                OpsCargoBooking::STATUS_CANCELLED,
                OpsCargoBooking::STATUS_FAILED,
            ];
            $paidCountryLegs = OpsShipmentLeg::query()->whereHas(
                'cargoBooking',
                fn (Builder $bq) => $bq->forOperatorCountry($profile)->paidSettled()->whereNotIn('cargo_status', $terminalStatuses)
            );

            $facts['operator_brief'] = [
                'country_code' => $countryCode,
                'on_duty' => (bool) ($profile?->is_on_duty ?? true),
                'active_hubs' => $countryCode !== '' ? Port::where('country_code', $countryCode)->activeApproved()->count() : 0,
                'pending_hubs' => $countryCode !== '' ? Port::where('country_code', $countryCode)->where('approval_status', Port::APPROVAL_PENDING)->count() : 0,
                'ready_dispatch_legs' => (clone $paidCountryLegs)->whereIn('status', [OpsShipmentLeg::STATUS_PENDING, OpsShipmentLeg::STATUS_ASSIGNED])->count(),
                'in_transit_legs' => (clone $paidCountryLegs)->where('status', OpsShipmentLeg::STATUS_IN_TRANSIT)->count(),
                'arrived_hub_legs' => (clone $paidCountryLegs)->where('status', OpsShipmentLeg::STATUS_ARRIVED_HUB)->count(),
                'customs_hold_bookings' => OpsCargoBooking::forOperatorCountry($profile)->where('cargo_status', 'CUSTOMS_HOLD')->count(),
                'open_incidents' => OpsIncidentEscalation::where('approval_status', OpsIncidentEscalation::STATUS_PENDING_REVIEW)
                    ->whereHas('cargoBooking', fn (Builder $bq) => $bq->forOperatorCountry($profile))
                    ->count(),
                'active_manifests' => OpsManifest::forOperatorCountry($profile)
                    ->whereIn('status', [OpsManifest::STATUS_PREPARING, OpsManifest::STATUS_LOCKED_SEALED, OpsManifest::STATUS_SAILING])
                    ->count(),
            ];
            $facts['manifest_counts'] ??= OpsManifest::forOperatorCountry($profile)
                ->selectRaw('status, count(*) as total')
                ->groupBy('status')
                ->pluck('total', 'status');
        }

        if ($scope === 'admin' && preg_match('/\b(governance|brief|risk|compliance|backlog|onboarding|hubs?|shipments?|ringkas|ringkasan|tata\s*kelola|risiko|kepatuhan|antrian|aplikasi)\b/i', $message)) {
            $facts['admin_brief'] = [
                'active_shipments' => OpsCargoBooking::whereNotIn('cargo_status', [OpsCargoBooking::STATUS_DELIVERED, OpsCargoBooking::STATUS_CANCELLED])->count(),
                'open_incidents' => OpsIncidentEscalation::where('approval_status', OpsIncidentEscalation::STATUS_PENDING_REVIEW)->count(),
                'pending_hubs' => Port::where('approval_status', Port::APPROVAL_PENDING)->count(),
                'pending_invitations' => AdmOperatorInvitation::where('status', AdmOperatorInvitation::STATUS_PENDING_REVIEW)->count(),
            ];
            $facts['escrow'] ??= AdmEscrowLedger::query()
                ->selectRaw('escrow_status, count(*) as total, sum(total_paid_amount) as paid_idr, sum(refunded_amount) as refunded_idr')
                ->groupBy('escrow_status')
                ->get()
                ->toArray();
        }

        return $facts;
    }

    private function shipments(Builder $query, array $waybills = [], bool $public = false): array
    {
        return $query->when($waybills !== [], fn (Builder $query) => $query->whereIn('tracking_number', $waybills))
            ->when($public, fn (Builder $query) => $query->where('cargo_status', '!=', OpsCargoBooking::STATUS_DRAFT))
            ->with(['route.originPort', 'route.destinationPort', 'originHub', 'destinationHub'])->latest()->limit(5)->get()
            ->map(fn (OpsCargoBooking $booking) => [
                'waybill' => $booking->tracking_number,
                'status' => $booking->cargo_status,
                'origin' => ($booking->originHub ?? $booking->route?->originPort)?->name,
                'destination' => ($booking->destinationHub ?? $booking->route?->destinationPort)?->name,
            ])->all();
    }

    private function quote(string $message): array
    {
        if (! preg_match('/(?:\bfrom\s+|\bdari\s+)([\pL\d .-]+?)\s+(?:to|ke)\s+([\pL\d .-]+)/iu', $message, $route)
            || ! preg_match('/(\d+(?:[.,]\d+)?)\s*kg\b/i', $message, $weight)) {
            return ['status' => 'needs_origin_destination_and_weight'];
        }

        $origin = $this->hub(trim($route[1]));
        $destination = $this->hub(trim(preg_split('/\s+(?:\d|for\b|untuk\b|regular\b|express\b|please\b|dong\b)/i', $route[2], 2)[0], ' .'));
        $kg = (float) str_replace(',', '.', $weight[1]);
        if (! $origin || ! $destination || $kg < 0.5 || $kg > 50000) {
            return ['status' => 'needs_valid_hubs_and_weight'];
        }

        $tier = preg_match('/\bexpress\b/i', $message) ? 'EXPRESS' : 'REGULAR';
        try {
            $plan = $this->routing->planRoute($origin, $destination, $tier, 'GENERAL_CARGO', $kg, 0);
        } catch (ValidationException) {
            return ['status' => 'tier_unavailable', 'tier' => $tier];
        }
        $route = $this->tariffs->corridor($origin->id, $destination->id, $plan['linehaul_mode']);

        return [
            'status' => 'estimate', 'origin' => $origin->name, 'destination' => $destination->name,
            'weight_kg' => $kg, 'tier' => $tier, 'total_idr' => $plan['total_fee_idr'],
            'estimated_hours' => $route?->estimated_transit_hours,
        ];
    }

    private function hub(string $label): ?Port
    {
        $label = mb_strtolower($label);

        return Port::activeApproved()->where(
            fn (Builder $query) => $query->whereRaw('LOWER(id) = ?', [$label])
                ->orWhereRaw('LOWER(name) = ?', [$label])->orWhereRaw('LOWER(city) = ?', [$label])
        )->orderByRaw('CASE WHEN LOWER(id) = ? THEN 0 ELSE 1 END', [$label])->orderBy('id')->first();
    }
}
