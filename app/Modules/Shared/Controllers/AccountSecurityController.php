<?php

namespace App\Modules\Shared\Controllers;

use App\Modules\Shared\Services\TwoFactorRecoveryCodes;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

class AccountSecurityController
{
    public function profile(): View
    {
        return view('admin.users.profile', ['role' => 'admin']);
    }

    public function regenerate(Request $request, TwoFactorRecoveryCodes $codes): RedirectResponse
    {
        $role = $this->role();
        $request->validate(['password' => ['required', 'current_password:'.$role]]);
        $issued = $codes->issue($request->user($role));
        $request->session()->flash('new_recovery_codes', Crypt::encryptString(json_encode($issued, JSON_THROW_ON_ERROR)));

        return redirect()->route($role.'.2fa.recovery.show');
    }

    public function showCodes(Request $request): Response|RedirectResponse
    {
        $encrypted = $request->session()->pull('new_recovery_codes');
        $role = $this->role();
        if (! is_string($encrypted)) {
            return redirect()->route($role.'.dashboard');
        }

        return response()->view('shared.auth.recovery-codes', [
            'codes' => json_decode(Crypt::decryptString($encrypted), true, flags: JSON_THROW_ON_ERROR),
            'continue' => route($role.'.dashboard'),
        ])->header('Cache-Control', 'no-store, private');
    }

    public function revoke(Request $request): RedirectResponse
    {
        $role = $this->role();
        $data = $request->validate(['password' => ['required', 'current_password:'.$role]]);
        $user = $request->user($role);
        $current = $request->session()->getId();
        Auth::guard($role)->logoutOtherDevices($data['password']);

        $others = DB::table('user_active_sessions')->where('user_id', $user->id)->where('id', '!=', $current);
        $handler = $request->session()->getHandler();
        foreach ($others->pluck('id') as $id) {
            $handler->destroy($id);
        }
        $others->delete();

        if (config('session.driver') === 'database') {
            DB::connection(config('session.connection'))->table(config('session.table', 'sessions'))
                ->where('user_id', $user->id)->where('id', '!=', $current)->delete();
        }

        return back()->with('sessions_updated', 'Other sessions revoked.');
    }

    private function role(): string
    {
        $role = Auth::getDefaultDriver();
        abort_unless(in_array($role, ['admin', 'customer', 'operator'], true), 403);

        return $role;
    }
}
