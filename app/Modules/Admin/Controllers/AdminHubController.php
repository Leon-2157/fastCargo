<?php

namespace App\Modules\Admin\Controllers;

use App\Modules\Admin\Services\CorridorCacheService;
use App\Modules\Shared\Models\Port;
use App\Modules\Shared\Services\AuditLogService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;

class AdminHubController extends Controller
{
    public function __construct(private readonly CorridorCacheService $cache) {}

    public function approve(Request $request, string $hubId): RedirectResponse
    {
        $hub = Port::findOrFail($hubId);
        $before = [
            'approval_status' => $hub->approval_status,
            'is_active' => $hub->is_active,
        ];

        $hub->update([
            'approval_status' => Port::APPROVAL_APPROVED,
            'is_active' => true,
            'approved_by_user_id' => Auth::guard('admin')->id(),
        ]);

        AuditLogService::record(
            'HUB_APPROVED',
            'ports',
            $hub->id,
            $before,
            ['approval_status' => Port::APPROVAL_APPROVED, 'is_active' => true],
            $request
        );

        $this->cache->forgetAll();

        return back()->with('success', "Hub [{$hub->id}] {$hub->name} approved and activated.");
    }

    public function reject(Request $request, string $hubId): RedirectResponse
    {
        $hub = Port::findOrFail($hubId);
        $before = [
            'approval_status' => $hub->approval_status,
            'is_active' => $hub->is_active,
        ];

        $hub->update([
            'approval_status' => Port::APPROVAL_REJECTED,
            'is_active' => false,
            'approved_by_user_id' => Auth::guard('admin')->id(),
        ]);

        AuditLogService::record(
            'HUB_REJECTED',
            'ports',
            $hub->id,
            $before,
            ['approval_status' => Port::APPROVAL_REJECTED, 'is_active' => false],
            $request
        );

        $this->cache->forgetAll();

        return back()->with('warning', "Hub proposal [{$hub->id}] {$hub->name} rejected.");
    }

    public function toggleActive(Request $request, string $hubId): RedirectResponse
    {
        $hub = Port::findOrFail($hubId);

        if ($hub->approval_status !== Port::APPROVAL_APPROVED) {
            return back()->with('error', 'Only approved hubs can be activated or deactivated.');
        }

        $before = ['is_active' => $hub->is_active];
        $nextActive = ! $hub->is_active;

        $hub->update(['is_active' => $nextActive]);

        AuditLogService::record(
            'HUB_STATUS_TOGGLED',
            'ports',
            $hub->id,
            $before,
            ['is_active' => $nextActive],
            $request
        );

        $stateLabel = $nextActive ? 'ACTIVE' : 'INACTIVE';

        $this->cache->forgetAll();

        return back()->with('success', "Hub [{$hub->id}] {$hub->name} marked as {$stateLabel}.");
    }
}
