<?php

namespace App\Modules\Admin\Services\Reports;

use Carbon\Carbon;
use Illuminate\Http\Request;

class ReportDateRangeResolver
{
    /**
     * Resolve date filtering range based on preset or custom calendar inputs.
     *
     * @return array{start: ?Carbon, end: ?Carbon}
     */
    public function resolve(Request $request): array
    {
        $preset = $request->query('preset');

        if ($preset === 'today') {
            return ['start' => now()->startOfDay(), 'end' => now()->endOfDay()];
        }

        if ($preset === 'last_7_days') {
            return ['start' => now()->subDays(7)->startOfDay(), 'end' => now()->endOfDay()];
        }

        if ($preset === 'this_month') {
            return ['start' => now()->startOfMonth(), 'end' => now()->endOfMonth()];
        }

        $start = $request->filled('start_date') ? Carbon::parse($request->query('start_date'))->startOfDay() : null;
        $end = $request->filled('end_date') ? Carbon::parse($request->query('end_date'))->endOfDay() : null;

        return ['start' => $start, 'end' => $end];
    }
}
