<?php

namespace App\Modules\Shared\AI;

use App\Modules\Shared\Models\AdmEscrowLedger;
use App\Modules\Shared\Models\AdmInvoice;
use App\Modules\Shared\Models\OpsCargoBooking;
use App\Modules\Shared\Models\OpsIncidentEscalation;
use App\Modules\Shared\Models\OpsManifest;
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

    public function resolve(string $message, ?User $user, string $scope): array
    {
        preg_match_all('/\bRPN-[A-Z0-9]+(?:-[A-Z0-9]+)*\b/i', $message, $matches);
        $waybills = array_slice(array_unique(array_map('strtoupper', $matches[0])), 0, 5);
        $quote = preg_match('/\b(ongkir|tarif|harga|rate|quote|freight cost|shipping cost)\b/i', $message)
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

        if ($scope === 'public') {
            if ($waybills !== []) {
                $facts['requested_waybills'] = $waybills;
                $facts['shipments'] = $this->shipments(OpsCargoBooking::query(), $waybills, true);
            }

            return $facts;
        }

        $bookings = OpsCargoBooking::query();
        $profile = $scope === 'operator' ? $user->operatorProfile : null;
        if ($scope === 'customer') {
            $bookings->where('shipper_id', $user->id);
        } elseif ($scope === 'operator') {
            $bookings = $profile?->isCountryOperator() ? $bookings->forOperatorCountry($profile) : $bookings->forOperatorHub($profile);
        }

        if ($waybills !== []) {
            $facts['requested_waybills'] = $waybills;
            $facts['shipments'] = $this->shipments(clone $bookings, $waybills);
            $bookings->whereIn('tracking_number', $waybills);
        } elseif (preg_match('/\b(shipments?|bookings?|deliveries|resi|kiriman|pengiriman)\b/i', $message)) {
            $facts['booking_counts'] = (clone $bookings)->selectRaw('cargo_status, count(*) as total')->groupBy('cargo_status')->pluck('total', 'cargo_status');
            if ($scope === 'customer') {
                $facts['shipments'] = $this->shipments(clone $bookings);
                $facts['unpaid_invoices'] = AdmInvoice::where('user_id', $user->id)->where('payment_status', AdmInvoice::STATUS_UNPAID)->count();
            }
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
        if ($scope !== 'customer' && preg_match('/\b(manifests?|dispatch|voyage|kapal)\b/i', $message)) {
            $manifests = OpsManifest::query();
            if ($scope === 'operator') {
                $manifests = $profile?->isCountryOperator() ? $manifests->forOperatorCountry($profile) : $manifests->forOperatorHub($profile);
            }
            $facts['manifest_counts'] = $manifests->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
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
