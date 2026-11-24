<?php

namespace App\Modules\Operator\Controllers\Auth;

use App\Modules\Shared\Models\User;
use App\Modules\Shared\Services\PasswordResetService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

class ForgotPasswordController extends Controller
{
    public function showLinkRequestForm(): View
    {
        return view('operator.auth.forgot-password');
    }

    public function sendResetLinkEmail(Request $request): RedirectResponse
    {
        if ($request->filled('identifier')) {
            $request->merge(['email' => $request->input('identifier')]);
        }

        $validated = $request->validate([
            'email' => ['required', 'string', 'max:255'],
            'channel' => ['nullable', 'in:EMAIL,WHATSAPP'],
        ]);

        $channel = $validated['channel'] ?? 'EMAIL';
        $field = filter_var($validated['email'], FILTER_VALIDATE_EMAIL) ? 'email' : 'username';
        $user = User::where($field, $validated['email'])->first();

        if ($user?->isOperator()) {
            PasswordResetService::sendResetLink($user, 'operator', $request->ip(), $request->userAgent(), $channel);
        }

        $message = $channel === 'WHATSAPP'
            ? 'If your account is eligible and has a WhatsApp number, a reset link will be sent there. If it does not arrive, try Email.'
            : 'If your account is eligible, a reset link will be sent to your registered email address.';

        return back()->with('status', $message)->withInput($validated);
    }
}
