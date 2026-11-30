<?php

namespace App\Modules\Operator\Controllers\Auth;

use App\Modules\Shared\Services\PasswordResetService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class ResetPasswordController extends Controller
{
    /**
     * Display the password reset form for operator credentials.
     */
    public function showResetForm(Request $request, string $token): View
    {
        return view('operator.auth.reset-password', [
            'token' => $token,
            'email' => (string) $request->query('email', ''),
        ]);
    }

    /**
     * Reset the given terminal operator user's password.
     */
    public function reset(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $result = PasswordResetService::resetPassword(
            $validated['email'],
            $validated['token'],
            $validated['password'],
            $request->ip(),
            'operator',
        );

        if (! $result['success']) {
            return back()->withErrors(['email' => __($result['message'])])->onlyInput('email');
        }

        return redirect()->route('operator.login')
            ->with('status', __($result['message']));
    }
}
