<?php

namespace App\Modules\Admin\Controllers;

use App\Modules\Admin\Services\CorridorCacheService;
use App\Modules\Shared\Models\AdmLegPayout;
use App\Modules\Shared\Models\OpsOperatorProfile;
use App\Modules\Shared\Models\OpsShipmentLeg;
use App\Modules\Shared\Models\User;
use App\Modules\Shared\Services\AuditLogService;
use App\Modules\Shared\Services\PasswordResetService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class UserManagementController extends Controller
{
    /**
     * Display a listing of system network users.
     */
    public function index(Request $request): View
    {
        $query = User::with(['roles'])->latest();

        if ($request->filled('role') && $request->role !== 'ALL') {
            $query->where('user_type', $request->role);
        }

        if ($request->filled('status') && $request->status !== 'ALL') {
            $query->where('status', $request->status);
        }

        if ($request->filled('search')) {
            $term = trim((string) $request->search);
            $query->where(function ($q) use ($term) {
                $q->where('name', 'LIKE', "%{$term}%")
                    ->orWhere('email', 'LIKE', "%{$term}%")
                    ->orWhere('phone', 'LIKE', "%{$term}%");
            });
        }

        $users = $query->paginate(15)->withQueryString();

        return view('admin.users.index', [
            'role' => 'admin',
            'users' => $users,
        ]);
    }

    /**
     * Display a specific user identity.
     */
    public function show(string $id): View
    {
        $user = User::with(['roles', 'operatorProfile.hub'])->findOrFail($id);

        $auditTrails = DB::table('adm_immutable_audit_trails')
            ->where(function ($q) use ($user) {
                $q->where(function ($sub) use ($user) {
                    $sub->where('target_type', 'users')->where('target_id', (string) $user->id);
                })->orWhere('actor_id', $user->id);
            })
            ->latest('created_at')
            ->take(10)
            ->get();

        return view('admin.users.show', [
            'role' => 'admin',
            'user' => $user,
            'auditTrails' => $auditTrails,
        ]);
    }

    /**
     * Suspend a user account, revoke active sessions, and flush country/corridor caches.
     */
    public function suspend(Request $request, string $id, CorridorCacheService $cache): RedirectResponse
    {
        $user = User::findOrFail($id);

        if ((string) $user->id === (string) Auth::guard('admin')->id()) {
            return back()->with('error', __('Security Policy: You cannot suspend your own active administrator account.'));
        }

        $previousStatus = $user->status;
        $user->forceFill([
            'status' => 'SUSPENDED',
            'remember_token' => Str::random(60),
        ])->save();

        $this->revokeUserSessionsAndCaches($user, $cache);

        AuditLogService::record(
            'USER_SUSPENDED',
            'users',
            (string) $user->id,
            ['status' => $previousStatus, 'email' => $user->email],
            ['status' => 'SUSPENDED', 'email' => $user->email],
            $request
        );

        return back()->with('warning', __('User :email has been SUSPENDED.', ['email' => $user->email]));
    }

    /**
     * Restore a suspended user account.
     */
    public function restore(Request $request, string $id, CorridorCacheService $cache): RedirectResponse
    {
        $user = User::findOrFail($id);
        $previousStatus = $user->status;

        $user->update(['status' => 'ACTIVE']);
        $this->clearCountryCaches($user, $cache);

        AuditLogService::record(
            'USER_RESTORED',
            'users',
            (string) $user->id,
            ['status' => $previousStatus, 'email' => $user->email],
            ['status' => 'ACTIVE', 'email' => $user->email],
            $request
        );

        return back()->with('success', __('User :email has been restored to ACTIVE status.', ['email' => $user->email]));
    }

    /**
     * Blacklist a user account permanently, revoke active sessions, and flush country/corridor caches.
     */
    public function block(Request $request, string $id, CorridorCacheService $cache): RedirectResponse
    {
        $user = User::findOrFail($id);

        if ((string) $user->id === (string) Auth::guard('admin')->id()) {
            return back()->with('error', __('Security Policy: You cannot blacklist your own active administrator account.'));
        }

        $previousStatus = $user->status;
        $user->forceFill([
            'status' => 'BLACKLISTED',
            'remember_token' => Str::random(60),
        ])->save();

        $this->revokeUserSessionsAndCaches($user, $cache);

        AuditLogService::record(
            'USER_BLACKLISTED',
            'users',
            (string) $user->id,
            ['status' => $previousStatus, 'email' => $user->email],
            ['status' => 'BLACKLISTED', 'email' => $user->email],
            $request
        );

        return back()->with('error', __('User :email has been BLACKLISTED.', ['email' => $user->email]));
    }

    public function sendPasswordReset(Request $request, string $id): RedirectResponse
    {
        $validated = $request->validate(['channel' => ['required', 'in:EMAIL,WHATSAPP']]);
        $user = User::findOrFail($id);

        if ($user->isAdmin()) {
            return back()->with('error', __('Administrative accounts do not use external password reset links.'));
        }

        $result = PasswordResetService::sendResetLink(
            $user,
            $user->isOperator() ? 'operator' : 'customer',
            $request->ip(),
            $request->userAgent(),
            $validated['channel'],
            'ADMIN',
        );

        return back()->with($result['success'] ? 'success' : 'error', $result['message']);
    }

    /**
     * Permanently delete a Country Operator account while preserving all historical operational records via ON DELETE SET NULL.
     */
    public function destroy(Request $request, string $id, CorridorCacheService $cache): RedirectResponse
    {
        $user = User::with('operatorProfile')->findOrFail($id);

        if ((string) $user->id === (string) Auth::guard('admin')->id()) {
            return back()->with('error', __('Security Policy: You cannot delete your own active administrator account.'));
        }

        if (! $user->isOperator()) {
            return back()->with('error', __('Permanent deletion from this control is restricted to National Operator accounts.'));
        }

        $profile = $user->operatorProfile;
        $countryCode = strtoupper((string) ($profile?->country_code ?? ''));

        if ($profile && AdmLegPayout::where('operator_profile_id', $profile->id)->whereNull('disbursed_at')->exists()) {
            return back()->with('error', __('Cannot delete operator while undisbursed payouts exist. Disburse or settle pending payouts first.'));
        }

        $hasActiveLegs = OpsShipmentLeg::query()
            ->whereNotIn('status', [
                OpsShipmentLeg::STATUS_COMPLETED,
                OpsShipmentLeg::STATUS_HANDED_OVER,
                OpsShipmentLeg::STATUS_CANCELLED,
                OpsShipmentLeg::STATUS_FAILED,
            ])
            ->where(function ($q) use ($profile, $countryCode): void {
                if ($profile) {
                    $q->where('assigned_operator_id', $profile->id);
                }
                if ($countryCode !== '') {
                    $q->orWhereHas('fromHub', fn ($hq) => $hq->where('country_code', $countryCode))
                        ->orWhereHas('toHub', fn ($hq) => $hq->where('country_code', $countryCode));
                }
            })
            ->exists();

        if ($hasActiveLegs) {
            return back()->with('error', __('Cannot delete operator while active shipment legs remain in country :country.', ['country' => $countryCode ?: '-']));
        }

        $email = $user->email;

        $snapshot = [
            'user_id' => (string) $user->id,
            'name' => $user->name,
            'username' => $user->username,
            'email' => $email,
            'status' => $user->status,
            'profile_id' => $profile ? (string) $profile->id : null,
            'employee_id' => $profile?->employee_id,
            'country_code' => $countryCode ?: null,
        ];

        DB::transaction(function () use ($user, $profile, $snapshot, $request): void {
            AuditLogService::record(
                'OPERATOR_DELETED',
                'users',
                (string) $user->id,
                $snapshot,
                ['deleted' => true, 'country_slot_released' => $snapshot['country_code']],
                $request
            );

            if (Schema::hasTable('sessions')) {
                DB::table('sessions')->where('user_id', $user->id)->delete();
            }

            $user->syncRoles([]);
            $user->syncPermissions([]);

            if ($profile) {
                $profile->delete();
            }

            $user->delete();
        });

        $this->clearCountryCaches($user, $cache);

        return redirect()->route('admin.users.index')->with('success', __($countryCode !== ''
            ? 'Operator account :email permanently deleted while preserving all historical shipment and audit records. Country slot :country is now open for new registration.'
            : 'Operator account :email permanently deleted while preserving all historical shipment and audit records.', ['email' => $email, 'country' => $countryCode]));
    }

    private function revokeUserSessionsAndCaches(User $user, CorridorCacheService $cache): void
    {
        if (Schema::hasTable('sessions')) {
            DB::table('sessions')->where('user_id', $user->id)->delete();
        }

        if ($user->isOperator()) {
            OpsOperatorProfile::where('user_id', $user->id)->update(['is_on_duty' => false]);
        }

        $this->clearCountryCaches($user, $cache);
    }

    private function clearCountryCaches(User $user, CorridorCacheService $cache): void
    {
        Cache::forget('fc.geo.service-countries.v1');
        if ($user->isOperator()) {
            $cache->forgetAll();
        }
    }
}
