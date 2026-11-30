<?php

namespace App\Modules\Admin\Controllers;

use App\Modules\Shared\Services\AuditLogService;
use App\Modules\Shared\Services\ProfilePasswordService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class ProfileController
{
    public function show(): View
    {
        return view('admin.users.profile', [
            'role' => 'admin',
            'user' => Auth::guard('admin')->user(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $request->user('admin');
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users')->ignore($user)],
            'username' => ['nullable', 'string', 'max:255', Rule::unique('users')->ignore($user)],
            'phone' => ['nullable', 'string', 'max:50'],
            'notification_preferences' => ['sometimes', 'array:in_app,email,whatsapp'],
            'notification_preferences.*' => ['boolean'],
        ]);

        if (isset($validated['notification_preferences'])) {
            $validated['notification_preferences'] = array_map(boolval(...), $validated['notification_preferences']);
        }

        $auditFields = ['name', 'email', 'username', 'phone', 'notification_preferences'];
        $before = $user->only($auditFields);
        $user->update($validated);
        $after = $user->fresh()->only($auditFields);

        AuditLogService::record(
            'ADMIN_PROFILE_UPDATED',
            'users',
            (string) $user->id,
            $before,
            $after,
            $request
        );

        return back()->with('success', __('Profile updated successfully.'));
    }

    public function updatePassword(Request $request, ProfilePasswordService $passwords): RedirectResponse
    {
        return $passwords->update($request, 'admin');
    }
}
