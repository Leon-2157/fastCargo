<?php

namespace App\Modules\Shared\Services;

use App\Modules\Shared\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ProfilePasswordService
{
    public function update(Request $request, string $portal): RedirectResponse
    {
        $validated = $request->validate([
            'current_password' => ['required', "current_password:{$portal}"],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $user = $request->user($portal);
        DB::transaction(function () use ($user, $validated, $request, $portal): void {
            $locked = User::lockForUpdate()->findOrFail($user->id);
            if (! hash_equals($locked->getAuthPassword(), $user->getAuthPassword())) {
                throw ValidationException::withMessages(['current_password' => __('validation.current_password')]);
            }

            $user->forceFill([
                'password' => Hash::make($validated['password']),
                'remember_token' => Str::random(60),
            ])->save();

            DB::table('password_reset_tokens')->where('email', $locked->email)->delete();
            AuditLogService::record(
                'PASSWORD_CHANGED_IN_PROFILE',
                'users',
                $user->id,
                after: ['status' => 'PASSWORD_UPDATED'],
                request: $request,
                actor: $user,
                actorType: strtoupper($portal),
            );
        });

        return back()->with('success', __('Password updated successfully.'));
    }
}
