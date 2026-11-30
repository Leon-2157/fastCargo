<?php

namespace App\Modules\Shared\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class ShipmentFilters
{
    public function apply(Request $request, Builder $query): array
    {
        $filters = $request->validate([
            'tracking_number' => 'sometimes|nullable|string|max:100', 'status' => 'sometimes|nullable|string|max:50',
            'carrier_id' => 'sometimes|nullable|uuid', 'origin' => 'sometimes|nullable|string|max:10', 'destination' => 'sometimes|nullable|string|max:10',
            'date_from' => 'sometimes|nullable|date_format:Y-m-d', 'date_to' => ['sometimes', 'nullable', 'date_format:Y-m-d', ...($request->filled('date_from') ? ['after_or_equal:date_from'] : [])],
            'needs_eta_check' => 'sometimes|nullable|boolean',
            'delayed' => 'sometimes|nullable|boolean', 'sort' => 'sometimes|nullable|in:newest,oldest,tracking_number,eta',
            'sla_breached' => 'sometimes|nullable|boolean', 'page' => 'sometimes|nullable|integer|min:1|max:1000000', 'per_page' => 'sometimes|nullable|integer|between:1,100',
        ]);
        if (isset($filters['tracking_number'])) {
            $query->where('tracking_number', 'like', '%'.addcslashes($filters['tracking_number'], '\\%_').'%');
        }
        foreach (['status' => 'cargo_status', 'carrier_id' => 'carrier_id'] as $key => $column) {
            if (isset($filters[$key])) {
                $query->where($column, $filters[$key]);
            }
        }
        foreach (['origin', 'destination'] as $end) {
            if (isset($filters[$end])) {
                $hub = $filters[$end];
                $query->where(fn ($q) => $q->where($end.'_hub_id', $hub)
                    ->orWhere(fn ($legacy) => $legacy->whereNull($end.'_hub_id')
                        ->whereHas('route', fn ($route) => $route->where($end.'_port_id', $hub))));
            }
        }
        foreach (['date_from' => '>=', 'date_to' => '<='] as $key => $op) {
            if (isset($filters[$key])) {
                $query->whereDate('created_at', $op, $filters[$key]);
            }
        }
        if (isset($filters['sla_breached'])) {
            $query->whereHas('shipmentLegs', fn ($leg) => $leg->where('sla_status', 'BREACHED'), $request->boolean('sla_breached') ? '>=' : '<', 1);
        }

        if (isset($filters['delayed'])) {
            $query->delayed($request->boolean('delayed'));
        }
        if (isset($filters['needs_eta_check'])) {
            $query->needsEtaCheck($request->boolean('needs_eta_check'));
        }

        match ($filters['sort'] ?? 'newest') {
            'oldest' => $query->oldest(),
            'tracking_number' => $query->orderBy('tracking_number'),
            'eta' => $query->orderByRaw('current_eta_at IS NULL')->orderBy('current_eta_at'),
            default => $query->latest(),
        };

        return [$query->orderByDesc('id'), $filters['per_page'] ?? 20];
    }
}
