<?php

namespace App\Modules\Admin\Controllers;

use App\Modules\Admin\Services\CorridorCacheService;
use App\Modules\Shared\Models\AdmSystemSetting;
use App\Modules\Shared\Models\Port;
use App\Modules\Shared\Models\Route;
use App\Modules\Shared\Services\AuditLogService;
use App\Modules\Shared\Services\Routing\RouteTariffCalculator;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class CorridorTariffController extends Controller
{
    public const MODES = ['SEA', 'AIR', 'LAND'];

    public function __construct(private readonly CorridorCacheService $cache) {}

    public function index(): View
    {
        $corridors = Route::with(['originPort', 'destinationPort'])->orderBy('origin_port_id')
            ->orderBy('destination_port_id')->orderBy('transport_mode')->paginate(20);

        return view('admin.corridors.index', [
            'role' => 'admin',
            'corridors' => $corridors,
            'activeCorridors' => Route::where('is_active', true)->count(),
            'settings' => RouteTariffCalculator::settings(),
            'hubOptions' => Port::orderBy('country_code')->orderBy('name')->pluck('name', 'id'),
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

        return back()->with('success', 'Corridor created.');
    }

    public function update(Request $request, string $route): RedirectResponse
    {
        $corridor = Route::findOrFail($route);
        $data = $this->validateCorridor($request, $corridor);
        DB::transaction(function () use ($request, $route, $data): void {
            $this->change($request, Route::lockForUpdate()->findOrFail($route), $data, 'CORRIDOR_UPDATED');
        });

        return back()->with('success', 'Corridor updated.');
    }

    public function toggle(Request $request, string $route): RedirectResponse
    {
        DB::transaction(function () use ($request, $route): void {
            $corridor = Route::lockForUpdate()->findOrFail($route);
            $this->change($request, $corridor, ['is_active' => ! $corridor->is_active], 'CORRIDOR_TOGGLED');
        });

        return back()->with('success', 'Corridor availability updated.');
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

        return back()->with('success', 'Tariff multipliers and surcharges updated.');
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
            'base_rate_per_kg' => ['nullable', 'numeric', 'min:0', 'max:100000000'],
            'estimated_transit_hours' => ['nullable', 'integer', 'min:1', 'max:1440'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        if (isset($data['estimated_transit_hours'])) {
            $data['transit_days'] = (int) ceil($data['estimated_transit_hours'] / 24);
        }

        return $data;
    }
}
