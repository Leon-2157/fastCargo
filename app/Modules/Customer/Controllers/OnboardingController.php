<?php

namespace App\Modules\Customer\Controllers;

use App\Modules\Shared\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class OnboardingController
{
    public function complete(Request $request): Response
    {
        User::whereKey($request->user('customer')->id)->whereNull('onboarding_completed_at')
            ->update(['onboarding_completed_at' => now()]);

        return response()->noContent();
    }
}
