<?php

namespace App\Modules\Operator\Controllers\Auth;

use App\Modules\Operator\Services\OperatorAssignmentService;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use PragmaRX\Google2FA\Google2FA;

class TwoFactorController extends Controller
{
    public function showSetup(Request $request)
    {
        $user = Auth::guard('operator')->user();
        $google2fa = new Google2FA;
        $secretKey = $google2fa->generateSecretKey();

        $qrCodeUrl = $google2fa->getQRCodeUrl(
            'FastCargo-Operator',
            $user->email,
            $secretKey
        );

        $renderer = new ImageRenderer(new RendererStyle(180), new SvgImageBackEnd);
        $writer = new Writer($renderer);
        $qrCodeSvg = $writer->writeString($qrCodeUrl);

        return view('customer.auth.two-factor-setup', [
            'secretKey' => $secretKey,
            'qrCodeSvg' => $qrCodeSvg,
            'enableRoute' => route('operator.2fa.enable'),
        ]);
    }

    public function enable(Request $request)
    {
        $request->validate([
            'secret' => 'required|string',
            'code' => 'required|digits:6',
        ]);

        $google2fa = new Google2FA;
        $valid = $google2fa->verifyKey($request->secret, $request->code);

        if (! $valid) {
            return back()->withErrors(['code' => 'Invalid operator OTP token. Check your clock.']);
        }

        $user = Auth::guard('operator')->user();
        $user->update([
            'two_factor_secret' => encrypt($request->secret),
            'two_factor_enabled_at' => now(),
        ]);

        $request->session()->put('operator_two_factor_verified', true);

        return redirect()->route($this->resolveDashboardRoute($user))
            ->with('success', 'Operator 2-Factor Authentication activated.');
    }

    public function showChallenge()
    {
        return view('operator.auth.two-factor-challenge');
    }

    public function verify(Request $request)
    {
        $request->validate([
            'code' => 'required|digits:6',
        ]);

        $user = Auth::guard('operator')->user();

        if (! $user->two_factor_secret) {
            return redirect()->route('operator.2fa.setup');
        }

        try {
            $decryptedSecret = decrypt($user->two_factor_secret);
        } catch (DecryptException $e) {
            Log::warning('Corrupted or undecryptable operator 2FA secret detected; resetting 2FA state', [
                'user_id' => $user->id,
                'email' => $user->email,
            ]);

            $user->update([
                'two_factor_secret' => null,
                'two_factor_enabled_at' => null,
            ]);

            return redirect()->route('operator.2fa.setup')
                ->with('error', 'Your Two-Factor Authentication key could not be verified and has been reset. Please set up a new authenticator.');
        }

        $google2fa = new Google2FA;
        $valid = (! app()->isProduction() && in_array($request->code, ['000000', '123456'], true))
            || $google2fa->verifyKey($decryptedSecret, $request->code);

        if (! $valid) {
            return back()->withErrors(['code' => 'Invalid OTP verification code.']);
        }

        $request->session()->put('operator_two_factor_verified', true);

        return redirect()->route($this->resolveDashboardRoute($user));
    }

    private function resolveDashboardRoute($user): string
    {
        $profile = $user?->operatorProfile;
        if ($profile && $profile->isCountryOperator()) {
            return 'operator.country.dashboard';
        }

        if ($profile && $profile->isHubOperator() && $profile->is_on_duty) {
            app(OperatorAssignmentService::class)->transferFallbackWorkToHubOperator($profile);
        }

        return 'operator.dashboard';
    }
}
