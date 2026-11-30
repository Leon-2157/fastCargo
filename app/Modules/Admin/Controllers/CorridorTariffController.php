<?php

namespace App\Modules\Admin\Controllers;

use App\Modules\Admin\Services\CorridorCacheService;
use App\Modules\Shared\Models\AdmSystemSetting;
use App\Modules\Shared\Models\Port;
use App\Modules\Shared\Models\Route;
use App\Modules\Shared\Services\AuditLogService;
use App\Modules\Shared\Services\Routing\CorridorGraphResolver;
use App\Modules\Shared\Services\Routing\RouteTariffCalculator;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CorridorTariffController extends Controller
{
    public const MODES = ['SEA', 'AIR', 'LAND'];

    public function __construct(private readonly CorridorCacheService $cache) {}

    public function index(Request $request): View
    {
        $query = Route::with(['originPort', 'destinationPort'])
            ->orderBy('origin_port_id')
            ->orderBy('destination_port_id')
            ->orderBy('transport_mode');

        if ($request->filled('mode') && strtoupper((string) $request->mode) !== 'ALL') {
            $mode = strtoupper(trim((string) $request->mode));
            if (in_array($mode, self::MODES, true)) {
                $query->where('transport_mode', $mode);
            }
        }

        if ($request->filled('status') && strtoupper((string) $request->status) !== 'ALL') {
            $status = strtoupper(trim((string) $request->status));
            if ($status === 'ACTIVE') {
                $query->where('is_active', true);
            } elseif ($status === 'INACTIVE') {
                $query->where('is_active', false);
            }
        }

        if ($request->filled('search')) {
            $term = trim((string) $request->search);
            $query->where(function ($q) use ($term): void {
                $q->where('origin_port_id', 'LIKE', "%{$term}%")
                    ->orWhere('destination_port_id', 'LIKE', "%{$term}%")
                    ->orWhereHas('originPort', function ($pq) use ($term): void {
                        $pq->where('name', 'LIKE', "%{$term}%")
                            ->orWhere('city', 'LIKE', "%{$term}%")
                            ->orWhere('country_code', 'LIKE', "%{$term}%");
                    })
                    ->orWhereHas('destinationPort', function ($pq) use ($term): void {
                        $pq->where('name', 'LIKE', "%{$term}%")
                            ->orWhere('city', 'LIKE', "%{$term}%")
                            ->orWhere('country_code', 'LIKE', "%{$term}%");
                    });
            });
        }

        $corridors = $query->paginate(20)->withQueryString();

        $hubOptions = Port::activeApproved()
            ->orderBy('country_code')
            ->orderBy('name')
            ->get()
            ->mapWithKeys(fn (Port $port): array => [
                $port->id => "{$port->name} ({$port->country_code} · {$port->port_type})",
            ]);

        return view('admin.corridors.index', [
            'role' => 'admin',
            'corridors' => $corridors,
            'activeCorridors' => Route::where('is_active', true)->count(),
            'settings' => RouteTariffCalculator::settings(),
            'hubOptions' => $hubOptions,
            'modeOptions' => array_combine(self::MODES, self::MODES),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validateCorridor($request);

        DB::transaction(function () use ($request, $data): void {
            $route = Route::create($data);
            AuditLogService::record('CORRIDOR_CREATED', 'routes', $route->id, null, $data, $request);
        });
        $this->cache->forgetAll();

        return back()->with('success', __('Corridor created.'));
    }

    public function update(Request $request, string $route): RedirectResponse
    {
        $request->merge(['_modal' => 'editCorridorModal', '_record' => $route]);
        $corridor = Route::findOrFail($route);
        $data = $this->validateCorridor($request, $corridor);
        DB::transaction(function () use ($request, $route, $data): void {
            $this->change($request, Route::lockForUpdate()->findOrFail($route), $data, 'CORRIDOR_UPDATED');
        });

        return back()->with('success', __('Corridor updated.'));
    }

    public function toggle(Request $request, string $route): RedirectResponse
    {
        DB::transaction(function () use ($request, $route): void {
            $corridor = Route::lockForUpdate()->findOrFail($route);
            $this->change($request, $corridor, ['is_active' => ! $corridor->is_active], 'CORRIDOR_TOGGLED');
        });

        return back()->with('success', __('Corridor availability updated.'));
    }

    public function updateSurcharges(Request $request): RedirectResponse
    {
        $values = $request->validate([
            'regular_multiplier' => ['required', 'numeric', 'min:0.01', 'max:100'],
            'express_multiplier' => ['required', 'numeric', 'min:0.01', 'max:100'],
            'reefer_perishable_premium' => ['required', 'numeric', 'min:0', 'max:100'],
            'hazmat_premium' => ['required', 'numeric', 'min:0', 'max:100'],
        ]);

        DB::transaction(function () use ($request, $values): void {
            $before = RouteTariffCalculator::settings();
            foreach ($values as $key => $value) {
                AdmSystemSetting::set(RouteTariffCalculator::SETTINGS[$key][0], $value, 'float');
            }
            AuditLogService::record('TARIFF_SURCHARGES_UPDATED', 'adm_system_settings', null, $before, $values, $request);
        });
        $this->cache->forgetAll();

        return back()->with('success', __('Tariff multipliers and surcharges updated.'));
    }

    private function change(Request $request, Route $corridor, array $data, string $action): void
    {
        $before = $corridor->only(array_keys($data));
        $corridor->update($data);
        AuditLogService::record($action, 'routes', $corridor->id, $before, $data, $request);
        DB::afterCommit(fn () => $this->cache->forgetAll());
    }

    private function validateCorridor(Request $request, ?Route $corridor = null): array
    {
        $unique = Rule::unique('routes', 'destination_port_id')
            ->where(fn (Builder $query) => $query
                ->where('origin_port_id', $request->input('origin_port_id'))
                ->where('transport_mode', $request->input('transport_mode')));
        if ($corridor) {
            $unique->ignore($corridor->id);
        }

        $data = $request->validate([
            'origin_port_id' => ['required', 'string', 'exists:ports,id'],
            'destination_port_id' => ['bail', 'required', 'string', 'exists:ports,id', 'different:origin_port_id', $unique],
            'transport_mode' => ['required', Rule::in(self::MODES)],
            'base_rate_per_kg' => ['required', 'numeric', 'gt:0', 'max:100000000'],
            'estimated_transit_hours' => ['nullable', 'integer', 'min:1', 'max:1440'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $origin = Port::activeApproved()->find($data['origin_port_id']);
        if (! $origin) {
            throw ValidationException::withMessages([
                'origin_port_id' => __('Origin hub must be active and approved.'),
            ]);
        }

        $destination = Port::activeApproved()->find($data['destination_port_id']);
        if (! $destination) {
            throw ValidationException::withMessages([
                'destination_port_id' => __('Destination hub must be active and approved.'),
            ]);
        }

        $mode = strtoupper((string) $data['transport_mode']);
        if ($mode === 'LAND' && ! app(CorridorGraphResolver::class)->areHubsLandConnected($origin, $destination)) {
            throw ValidationException::withMessages([
                'transport_mode' => __('LAND corridors require land-connected hubs on the same landmass.'),
            ]);
        }

        if ($mode === 'SEA' && ($origin->port_type !== 'SEAPORT' || $destination->port_type !== 'SEAPORT')) {
            throw ValidationException::withMessages([
                'transport_mode' => __('SEA corridors require SEAPORT hubs for both origin and destination.'),
            ]);
        }

        if ($mode === 'AIR' && ($origin->port_type !== 'AIRPORT' || $destination->port_type !== 'AIRPORT')) {
            throw ValidationException::withMessages([
                'transport_mode' => __('AIR corridors require AIRPORT hubs for both origin and destination.'),
            ]);
        }

        if (isset($data['estimated_transit_hours'])) {
            $data['transit_days'] = (int) ceil($data['estimated_transit_hours'] / 24);
        }

        return $data;
    }
}
