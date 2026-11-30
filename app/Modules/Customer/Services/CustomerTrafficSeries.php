<?php

namespace App\Modules\Customer\Services;

use App\Modules\Shared\Services\ExchangeRateService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

class CustomerTrafficSeries
{
    public function __construct(private ExchangeRateService $fx) {}

    public function build(Builder $valid, Builder $paid, string $currency): array
    {
        $today = CarbonImmutable::today();
        $start = $today->startOfMonth()->subMonths(5);
        $end = $today->addDay();
        $volume = (clone $valid)->where('created_at', '>=', $start)->where('created_at', '<', $end)
            ->selectRaw('DATE(created_at) AS day, COUNT(*) AS volume')->groupBy('day')->pluck('volume', 'day');
        $spend = (clone $paid)->whereRaw('COALESCE(paid_at, updated_at) >= ? AND COALESCE(paid_at, updated_at) < ?', [$start, $end])
            ->selectRaw('DATE(COALESCE(paid_at, updated_at)) AS day, SUM(total_invoice_amount + COALESCE(credit_used_idr, 0)) AS spend')->groupBy('day')->pluck('spend', 'day');
        $rate = $this->fx->rateToIdr($currency);
        $ranges = [];
        foreach (['7d' => [7, 1], '30d' => [30, 5], '6m' => [6, 1]] as $key => [$length, $stride]) {
            $monthly = $key === '6m';
            $date = $monthly ? $start : $end->subDays($length);
            while ($date < $end) {
                $next = $monthly ? $date->addMonth() : $date->addDays($stride);
                $label = $date->translatedFormat($monthly ? 'M Y' : 'j M');
                if ($stride > 1) {
                    $label .= ' – '.$next->subDay()->translatedFormat('j M');
                }
                $count = 0;
                $idr = 0.0;
                for ($day = $date; $day < $next && $day < $end; $day = $day->addDay()) {
                    $count += (int) $volume->get($day->toDateString(), 0);
                    $idr += (float) $spend->get($day->toDateString(), 0);
                }
                $amount = round($idr / $rate, $currency === 'IDR' ? 0 : 2);
                $ranges[$key][] = ['label' => $label, 'volume' => $count, 'spend_idr' => $idr,
                    'spend_display' => $amount, 'spend_formatted' => $this->fx->formatAmount($amount, $currency)];
                $date = $next;
            }
        }
        $tiers = (clone $valid)->selectRaw('service_tier, COUNT(*) AS total')->groupBy('service_tier')->pluck('total', 'service_tier');
        $express = (int) $tiers->get('EXPRESS', 0);
        $regular = (int) $tiers->sum() - $express;
        $total = $express + $regular;
        $split = ['express_count' => $express, 'regular_count' => $regular, 'total' => $total,
            'express_pct' => round(100 * $express / max(1, $total), 1), 'regular_pct' => round(100 * $regular / max(1, $total), 1)];

        $totals = [];
        foreach ($ranges as $key => $points) {
            $vol = array_sum(array_column($points, 'volume'));
            $idr = array_sum(array_column($points, 'spend_idr'));
            $disp = round($idr / $rate, $currency === 'IDR' ? 0 : 2);
            $totals[$key] = [
                'volume_label' => __('dashboard.shipments_unit', ['count' => $vol]),
                'spend_label' => $this->fx->formatAmount($disp, $currency),
            ];
        }

        return ['ranges' => $ranges, 'totals' => $totals, 'tier_split' => $split, 'currency_code' => $currency];
    }
}
