<?php

namespace App\Modules\Admin\Services\Reports;

use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Throwable;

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

        if ($preset === 'all') {
            return ['start' => null, 'end' => null];
        }

        if ($preset === 'today') {
            return ['start' => now()->startOfDay(), 'end' => now()->endOfDay()];
        }

        if ($preset === 'last_7_days') {
            return ['start' => now()->subDays(6)->startOfDay(), 'end' => now()->endOfDay()];
        }

        if ($preset === 'this_month') {
            return ['start' => now()->startOfMonth(), 'end' => now()->endOfMonth()];
        }

        $start = $this->parseBoundary($request->query('start_date'), true, 'start_date');
        $end = $this->parseBoundary($request->query('end_date'), false, 'end_date');

        if ($start && $end && $end->lt($start)) {
            throw ValidationException::withMessages([
                'end_date' => __('End date must be on or after the start date.'),
            ]);
        }

        return ['start' => $start, 'end' => $end];
    }

    private function parseBoundary(mixed $value, bool $startOfDay, string $field): ?Carbon
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            $parsed = Carbon::createFromFormat('Y-m-d', trim($value));
            if (! $parsed || $parsed->format('Y-m-d') !== trim($value)) {
                throw new \InvalidArgumentException('Invalid Y-m-d date.');
            }

            return $startOfDay ? $parsed->startOfDay() : $parsed->endOfDay();
        } catch (Throwable) {
            throw ValidationException::withMessages([
                $field => __('Please provide a valid calendar date (YYYY-MM-DD).'),
            ]);
        }
    }
}
