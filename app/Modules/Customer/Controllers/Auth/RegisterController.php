<?php

namespace App\Modules\Customer\Controllers\Auth;

use App\Modules\Customer\Services\RegisterCustomer;
use App\Modules\Shared\Models\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;

class RegisterController extends Controller
{
    public function showForm()
    {
        return view('customer.auth.register');
    }

    public function register(Request $request)
    {
        $user = app(RegisterCustomer::class)->register($request);
        Auth::guard('customer')->login($user);
        $request->session()->regenerate();

        return redirect()->route('verification.notice')
            ->with('status', __('Account created. Check your email to verify it before signing in.'));
    }

    public function verifyEmail(string $id, string $hash)
    {
        $user = User::findOrFail($id);
        abort_unless($user->isRetail() && $user->isActive(), 403);

        if (! hash_equals(sha1($user->getEmailForVerification()), (string) $hash)) {
            abort(403, __('Invalid verification link.'));
        }

        if (! $user->hasVerifiedEmail()) {
            $user->markEmailAsVerified();
            event(new Verified($user));
        }

        if ((string) Auth::guard('customer')->id() === (string) $user->id) {
            return redirect()->route('customer.dashboard')->with('status', __('Email verified. Welcome to FastCargo!'));
        }

        return redirect()->route('customer.login')->with('status', __('Email verified. Please sign in.'));
    }
}
