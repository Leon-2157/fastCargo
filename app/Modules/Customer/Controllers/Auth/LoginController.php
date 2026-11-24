<?php

namespace App\Modules\Customer\Controllers\Auth;

use App\Modules\Shared\Services\AuthLoginGuardService;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;

class LoginController extends Controller
{
    public function showForm()
    {
        return view('customer.auth.login');
    }

    public function login(Request $request, AuthLoginGuardService $loginGuard)
    {
        $credentials = $request->validate([
            'email' => 'required|email|max:255',
            'password' => 'required|string',
            'browser_timezone' => 'nullable|string|max:50',
        ]);

        $identifier = $credentials['email'];
        if ($message = $loginGuard->ensureNotLockedOut('customer', $identifier, $request)) {
            return back()->withErrors(['email' => $message])->onlyInput('email');
        }

        $key = $loginGuard->throttleKey('customer', $identifier, $request->ip());
        $guard = Auth::guard('customer');
        if (! $guard->attempt(['email' => $identifier, 'password' => $credentials['password']], $request->boolean('remember'))) {
            $loginGuard->recordFailedAttempt($key);

            return back()->withErrors(['email' => 'Invalid email or password credentials.'])->onlyInput('email');
        }

        $user = $guard->user();
        if (! $user->isRetail() || ! $user->isActive()) {
            $guard->logout();

            return back()->withErrors(['email' => 'This customer account is unavailable. Contact FastCargo support.'])->onlyInput('email');
        }

        $loginGuard->clearAttempts($key);
        $request->session()->regenerate();

        if (! empty($credentials['browser_timezone']) && $user->timezone !== $credentials['browser_timezone']) {
            $user->update(['timezone' => $credentials['browser_timezone']]);
        }

        if (! $user->hasVerifiedEmail()) {
            return redirect()->route('verification.notice');
        }

        return $loginGuard->redirectIntendedForPortal($request, config('app.domains.customer', 'customer.fastcargo.local'), 'customer.dashboard');
    }

    public function logout(Request $request)
    {
        Auth::guard('customer')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('customer.login');
    }
}
