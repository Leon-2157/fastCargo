<?php

namespace App\Modules\Admin\Controllers\Auth;

use App\Modules\Shared\Services\AuthLoginGuardService;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;

class LoginController extends Controller
{
    public function showForm()
    {
        return view('admin.auth.login');
    }

    public function login(Request $request, AuthLoginGuardService $loginGuard)
    {
        $credentials = $request->validate([
            'login' => 'required|string|max:255',
            'password' => 'required|string',
        ]);

        $identifier = $credentials['login'];
        if ($message = $loginGuard->ensureNotLockedOut('admin', $identifier, $request)) {
            return back()->withErrors(['login' => $message])->onlyInput('login');
        }

        $key = $loginGuard->throttleKey('admin', $identifier, $request->ip());
        $fieldType = filter_var($identifier, FILTER_VALIDATE_EMAIL) ? 'email' : 'username';
        $guard = Auth::guard('admin');

        if (! $guard->attempt([$fieldType => $identifier, 'password' => $credentials['password']], $request->boolean('remember'))) {
            $loginGuard->recordFailedAttempt($key);

            return back()->withErrors(['login' => __('Invalid administrative credentials.')])->onlyInput('login');
        }

        $user = $guard->user();

        if (! $user->isAdmin() || ! $user->isActive()) {
            $guard->logout();
            $request->session()->regenerateToken();

            return back()->withErrors(['login' => __('Access denied: administrative account is inactive or unauthorized.')]);
        }

        $loginGuard->clearAttempts($key);
        $request->session()->regenerate();

        return $loginGuard->redirectIntendedForPortal($request, config('app.domains.admin', 'admin.fastcargo.local'), 'admin.dashboard');
    }

    public function logout(Request $request)
    {
        Auth::guard('admin')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('admin.login');
    }
}
