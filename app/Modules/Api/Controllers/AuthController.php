<?php

namespace App\Modules\Api\Controllers;

use App\Modules\Api\Middleware\EnsureApiAccount;
use App\Modules\Customer\Services\RegisterCustomer;
use App\Modules\Shared\Middleware\EnsureOperatorIpWhitelist;
use App\Modules\Shared\Models\User;
use App\Modules\Shared\Services\AuthLoginGuardService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AuthController
{
    private const PROFILE = ['id', 'name', 'email', 'user_type'];

    public function register(Request $request, RegisterCustomer $registration)
    {
        $user = $registration->register($request);

        return response()->json(['data' => $user->only(self::PROFILE), 'message' => 'Check your email to verify your account.'], 201);
    }

    public function login(Request $request, AuthLoginGuardService $guard, EnsureApiAccount $access)
    {
        $data = $request->validate([
            'portal' => 'required|in:customer,operator,admin',
            'login' => 'required|string|max:255',
            'password' => 'required|string',
        ]);
        $portal = $data['portal'];
        if ($portal === 'operator') {
            app(EnsureOperatorIpWhitelist::class)->assertAllowed($request);
        }
        $identifier = $data['login'];
        if ($message = $guard->ensureNotLockedOut($portal, $identifier, $request)) {
            abort(429, $message);
        }
        $key = $guard->throttleKey($portal, $identifier, $request->ip());
        $field = $portal === 'customer' || filter_var($identifier, FILTER_VALIDATE_EMAIL) ? 'email' : 'username';
        $type = ['customer' => 'RETAIL_CUSTOMER', 'operator' => 'OPERATOR_USER', 'admin' => 'ADMIN_USER'][$portal];
        $user = User::where($field, $identifier)->where('user_type', $type)->first();
        if (! $user || ! Hash::check($data['password'], $user->password)) {
            $guard->recordFailedAttempt($key);
            abort(401, 'Invalid credentials.');
        }
        $access->check($user, $request);
        $guard->clearAttempts($key);
        $expires = now()->addDay();
        $token = $user->createToken('FastCargo API', [$type], $expires);

        return response()->json(['data' => ['token' => $token->plainTextToken, 'token_type' => 'Bearer', 'expires_at' => $expires, 'user' => $user->only(self::PROFILE)]])
            ->header('Cache-Control', 'no-store');
    }

    public function user(Request $request)
    {
        return ['data' => $request->user()->only(self::PROFILE)];
    }

    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return ['message' => 'Signed out.'];
    }
}
