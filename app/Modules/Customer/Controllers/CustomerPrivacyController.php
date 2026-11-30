<?php

namespace App\Modules\Customer\Controllers;

use App\Modules\Customer\Services\CustomerPrivacyService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class CustomerPrivacyController
{
    public function export(Request $request, CustomerPrivacyService $privacy)
    {
        return response()->json($privacy->export($request->user('customer')), 200, [
            'Cache-Control' => 'private, no-store',
            'Content-Disposition' => 'attachment; filename="fastcargo-account-data.json"',
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    }

    public function anonymize(Request $request, CustomerPrivacyService $privacy)
    {
        $request->validate(['password' => 'required|current_password:customer', 'confirm_deletion' => 'accepted']);
        foreach ($privacy->anonymize($request->user('customer')) as $id) {
            $request->session()->getHandler()->destroy($id);
        }
        Auth::guard('customer')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('customer.login')->with('status', __('Your account has been closed.'));
    }
}
