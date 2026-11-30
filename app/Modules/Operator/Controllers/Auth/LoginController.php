<?php

namespace App\Modules\Operator\Controllers\Auth;

use App\Modules\Shared\Models\AdmOperatorInvitation;
use App\Modules\Shared\Models\OpsOperatorProfile;
use App\Modules\Shared\Models\User;
use App\Modules\Shared\Services\AuthLoginGuardService;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

class LoginController extends Controller
{
    public function showForm()
    {
        return view('operator.auth.login');
    }

    public function login(Request $request, AuthLoginGuardService $loginGuard)
    {
        if ($request->filled('login')) {
            $request->merge(['email' => $request->input('login')]);
        }

        $credentials = $request->validate([
            'email' => 'required|string|max:255',
            'password' => 'required|string',
        ]);

        $identifier = $credentials['email'];
        if ($message = $loginGuard->ensureNotLockedOut('operator', $identifier, $request)) {
            return back()->withErrors(['email' => $message])->onlyInput('email');
        }

        $key = $loginGuard->throttleKey('operator', $identifier, $request->ip());
        $fieldType = filter_var($identifier, FILTER_VALIDATE_EMAIL) ? 'email' : 'username';
        $guard = Auth::guard('operator');

        if (! $guard->attempt([$fieldType => $identifier, 'password' => $credentials['password']], $request->boolean('remember'))) {
            $loginGuard->recordFailedAttempt($key);

            return back()->withErrors(['email' => __('Invalid operator credentials.')])->onlyInput('email');
        }

        $user = $guard->user();

        if (! $user->isOperator()) {
            $guard->logout();

            return back()->withErrors(['email' => __('Access denied: not an authorized operator account.')]);
        }

        if (! $user->isActive()) {
            $guard->logout();

            return back()->withErrors(['email' => __('Operator terminal suspended. Contact Central Dispatch.')]);
        }

        $loginGuard->clearAttempts($key);
        $request->session()->regenerate();

        return $loginGuard->redirectIntendedForPortal($request, config('app.domains.operator', 'operator.fastcargo.local'), 'operator.dashboard');
    }

    /**
     * Resolve an active, non-expired operator invitation by token or abort with 403.
     */
    private function findValidInvitation(string $token): AdmOperatorInvitation
    {
        $invitation = AdmOperatorInvitation::where('invitation_token', $token)
            ->where('status', AdmOperatorInvitation::STATUS_INVITATION_SENT)
            ->first();

        if (! $invitation || $invitation->isExpired()) {
            abort(403, __('Invalid or expired operator invitation token.'));
        }

        return $invitation;
    }

    public function showRegister(string $token)
    {
        $invitation = $this->findValidInvitation($token);

        return view('operator.auth.register', compact('invitation'));
    }

    public function register(Request $request, string $token)
    {
        $invitation = $this->findValidInvitation($token);

        $validated = $request->validate([
            'password' => 'required|string|min:8|confirmed',
            'nik' => 'required|string|max:30',
            'ktp_file' => 'required|file|mimes:jpeg,png,pdf|max:5120',
            'bank_name' => 'required|string|max:100',
            'bank_account_number' => ['required', 'string', 'max:50', 'regex:/^\d(?:[ -]?\d){4,49}$/D'],
            'bank_account_name' => 'required|string|max:100',
        ]);

        if (User::where('email', $invitation->email)->exists()) {
            return back()->withErrors([
                'password' => __('An account with this invited email already exists. Contact Central Dispatch.'),
            ]);
        }

        $countryCode = strtoupper(trim((string) ($invitation->assigned_country_code ?: '')));
        if ($countryCode === '' || strlen($countryCode) !== 2) {
            return back()->withErrors([
                'password' => __('Assigned country code is missing on this onboarding invitation. Contact Central Admin.'),
            ]);
        }

        if (OpsOperatorProfile::where('country_code', $countryCode)->exists()) {
            return back()->withErrors([
                'password' => __('Country :country already has a registered National Operator. New onboarding is blocked unless Admin deletes the existing account.', [
                    'country' => $countryCode,
                ]),
            ]);
        }

        // Upload KTP file
        $ktpPath = $request->file('ktp_file')->store('ktp_documents', 'local');

        $scopeLevel = OpsOperatorProfile::SCOPE_COUNTRY_OPERATOR;
        $roleTier = 'OPERATOR_INTERNATIONAL';
        $baseEmployeeId = 'ON-'.$countryCode.'-001';
        $employeeId = OpsOperatorProfile::where('employee_id', $baseEmployeeId)->exists()
            ? 'ON-'.$countryCode.'-'.strtoupper(Str::random(4))
            : $baseEmployeeId;

        $result = DB::transaction(function () use ($invitation, $validated, $ktpPath, $scopeLevel, $countryCode, $roleTier, $employeeId): array {
            if (OpsOperatorProfile::where('country_code', $countryCode)->lockForUpdate()->exists()) {
                abort(409, __('Country :country already has a registered National Operator.', ['country' => $countryCode]));
            }

            $user = User::create([
                'name' => $invitation->name,
                'email' => $invitation->email,
                'phone' => $invitation->phone,
                'password' => Hash::make($validated['password']),
                'user_type' => 'OPERATOR_USER',
                'status' => 'ACTIVE',
                'nik' => $validated['nik'],
                'ktp_file_url' => $ktpPath,
                'email_verified_at' => now(),
                'timezone' => 'Asia/Jakarta',
            ]);

            $role = Role::where('name', 'operator_international')
                ->where('guard_name', 'operator')
                ->first();

            if ($role) {
                $user->assignRole($role);
            }

            $profile = OpsOperatorProfile::create([
                'user_id' => $user->id,
                'employee_id' => $employeeId,
                'scope_level' => $scopeLevel,
                'country_code' => $countryCode,
                'assigned_hub_id' => null,
                'role_tier' => $roleTier,
                'payout_account' => OpsOperatorProfile::formatPayoutAccount(
                    $validated['bank_name'],
                    $validated['bank_account_number'],
                    $validated['bank_account_name']
                ),
                'is_on_duty' => true,
                'kpi_rating' => 5.00,
            ]);

            $invitation->update([
                'status' => AdmOperatorInvitation::STATUS_REGISTERED,
            ]);

            return ['user' => $user, 'profile' => $profile];
        });

        $user = $result['user'];

        Auth::guard('operator')->login($user);
        $request->session()->regenerate();

        return redirect()->route('operator.dashboard')
            ->with('status', __('Country Operator account registered and activated.'));
    }

    public function logout(Request $request)
    {
        Auth::guard('operator')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('operator.login');
    }
}
