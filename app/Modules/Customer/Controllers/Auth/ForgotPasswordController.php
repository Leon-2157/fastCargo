<?php

namespace App\Modules\Customer\Controllers\Auth;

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
        return view('customer.auth.forgot-password');
    }

    public function sendResetLinkEmail(Request $request): RedirectResponse
    {
        if ($request->filled('identifier')) {
            $request->merge(['email' => $request->input('identifier')]);
        }

        $validated = $request->validate([
            'email' => ['required', 'string', 'max:255', 'email'],
            'channel' => ['nullable', 'in:EMAIL,WHATSAPP'],
        ]);

        $channel = $validated['channel'] ?? 'EMAIL';
        $field = 'email';
        $user = User::where($field, $validated['email'])->first();

        if ($user?->isRetail()) {
            PasswordResetService::sendResetLink($user, 'customer', $request->ip(), $request->userAgent(), $channel);
        }

        $message = $channel === 'WHATSAPP'
            ? 'If your account is eligible and has a WhatsApp number, a reset link will be sent there. If it does not arrive, try Email.'
            : 'If your account is eligible, a reset link will be sent to your registered email address.';

        return back()->with('status', $message)->withInput($validated);
    }
}
