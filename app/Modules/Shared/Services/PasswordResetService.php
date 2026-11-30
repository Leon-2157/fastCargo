<?php

namespace App\Modules\Shared\Services;

use App\Mail\PasswordResetNotificationMail;
use App\Modules\Shared\Models\User;
use App\Modules\Shared\WhatsApp\WaGatewayClient;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

class PasswordResetService
{
    public const VALID_MINUTES = 60;

    public const MAX_ATTEMPTS_PER_WINDOW = 4;

    public const RATE_LIMIT_MINUTES = 15;

    public static function isRateLimited(string $email, ?string $ip = null): bool
    {
        $recentRequests = DB::table('adm_immutable_audit_trails')
            ->where('action', 'PASSWORD_RESET_REQUESTED')
            ->where('created_at', '>=', now()->subMinutes(self::RATE_LIMIT_MINUTES))
            ->where(function ($query) use ($email, $ip) {
                $query->where('before', json_encode(['email' => $email]));
                if ($ip !== null) {
                    $query->orWhere('ip_address', $ip);
                }
            })
            ->count();

        return $recentRequests >= self::MAX_ATTEMPTS_PER_WINDOW;
    }

    /** @return array{success: bool, message: string} */
    public static function sendResetLink(
        User $user,
        string $portal,
        ?string $ip = null,
        ?string $userAgent = null,
        string $channel = 'EMAIL',
        string $triggeredBy = 'SELF',
    ): array {
        $channel = strtoupper($channel) === 'WHATSAPP' ? 'WHATSAPP' : 'EMAIL';

        return DB::transaction(function () use ($user, $portal, $ip, $channel, $triggeredBy): array {
            $user = User::lockForUpdate()->findOrFail($user->id);
            if (! self::canReset($user, $portal)) {
                return ['success' => false, 'message' => __('Password recovery is unavailable for this account. Contact FastCargo support.')];
            }

            $rateLimitIp = strtoupper($triggeredBy) === 'ADMIN' ? null : $ip;
            if (self::isRateLimited($user->email, $rateLimitIp)) {
                return [
                    'success' => false,
                    'message' => __('Too many reset requests. Please wait :minutes minutes before trying again.', ['minutes' => self::RATE_LIMIT_MINUTES]),
                ];
            }

            $phone = WaGatewayClient::normalizePhone((string) $user->phone);
            if ($channel === 'WHATSAPP' && strlen($phone) < 8) {
                return ['success' => false, 'message' => __('This account has no valid WhatsApp number. Please use Email recovery.')];
            }

            $rawToken = Str::random(64);
            $path = route("{$portal}.password.reset", ['token' => $rawToken, 'email' => $user->email], false);
            $absoluteUrl = rtrim((string) config("app.portal_urls.{$portal}"), '/').$path;

            if (! self::dispatch($user, $portal, $channel, $phone, $absoluteUrl)) {
                return ['success' => false, 'message' => __('The password reset link could not be sent. Try again or select another recovery method.')];
            }

            DB::table('password_reset_tokens')->upsert([
                'email' => $user->email,
                'token' => hash('sha256', $rawToken),
                'created_at' => now(),
            ], ['email'], ['token', 'created_at']);

            $adminTriggered = $triggeredBy === 'ADMIN';
            self::audit(
                $user,
                'PASSWORD_RESET_REQUESTED',
                $ip,
                ['status' => 'DISPATCHED', 'channel' => $channel, 'triggered_by' => $triggeredBy, 'valid_minutes' => self::VALID_MINUTES],
                $adminTriggered,
            );

            return [
                'success' => true,
                'message' => $channel === 'EMAIL'
                    ? __('A password reset link was sent via Email.')
                    : __('A password reset link was sent via WhatsApp.'),
            ];
        });
    }

    private static function dispatch(User $user, string $portal, string $channel, string $phone, string $url): bool
    {
        try {
            if ($channel === 'WHATSAPP') {
                return app(WaGatewayClient::class)->sendText(
                    $phone,
                    "FastCargo password recovery\n\nReset your password: {$url}\n\nThis link expires in ".self::VALID_MINUTES.' minutes. If you did not request a reset, ignore this message.',
                );
            }

            MailSettingsService::apply();
            $portalLabel = $portal === 'operator' ? 'Terminal Operator' : 'Customer Enterprise';
            $targetEmail = filled($user->recovery_email) ? (string) $user->recovery_email : $user->email;
            Mail::to($targetEmail)->send(new PasswordResetNotificationMail($user->name, $url, $portalLabel, self::VALID_MINUTES));

            return true;
        } catch (Throwable $exception) {
            Log::warning('Password reset delivery failed.', [
                'user_id' => $user->id,
                'portal' => $portal,
                'channel' => $channel,
                'exception_type' => $exception::class,
            ]);

            return false;
        }
    }

    public static function validateResetToken(string $email, string $rawToken): bool
    {
        $record = DB::table('password_reset_tokens')->where('email', $email)->first();

        return $record && $record->created_at
            && Carbon::parse($record->created_at)->addMinutes(self::VALID_MINUTES)->isFuture()
            && hash_equals($record->token, hash('sha256', $rawToken));
    }

    /** @return array{success: bool, message: string} */
    public static function resetPassword(string $email, string $rawToken, string $newPassword, ?string $ip = null, ?string $portal = null): array
    {
        return DB::transaction(function () use ($email, $rawToken, $newPassword, $ip, $portal): array {
            $user = User::where('email', $email)->lockForUpdate()->first();
            if (! $user || ! self::canReset($user, $portal) || ! self::validateResetToken($user->email, $rawToken)) {
                return [
                    'success' => false,
                    'message' => 'The password reset token is invalid or has expired. Please submit a new reset request.',
                ];
            }

            $user->forceFill([
                'password' => Hash::make($newPassword),
                'remember_token' => Str::random(60),
            ])->save();

            DB::table('password_reset_tokens')->where('email', $user->email)->delete();
            self::audit($user, 'PASSWORD_RESET_COMPLETED', $ip, ['status' => 'PASSWORD_UPDATED']);

            return [
                'success' => true,
                'message' => 'Your password has been successfully updated. Please sign in with your new credentials.',
            ];
        });
    }

    private static function canReset(User $user, ?string $portal): bool
    {
        return $user->isActive() && match ($portal) {
            'customer' => $user->isRetail(),
            'operator' => $user->isOperator(),
            null => $user->isRetail() || $user->isOperator(),
            default => false,
        };
    }

    private static function audit(User $user, string $action, ?string $ip, array $after, bool $adminTriggered = false): void
    {
        DB::table('adm_immutable_audit_trails')->insert([
            'actor_id' => $adminTriggered ? Auth::guard('admin')->id() : $user->id,
            'actor_type' => $adminTriggered ? 'ADMIN' : ($user->isOperator() ? 'OPERATOR' : 'CUSTOMER'),
            'action' => $action,
            'target_type' => 'users',
            'target_id' => $user->id,
            'before' => json_encode(['email' => $user->email]),
            'after' => json_encode($after),
            'ip_address' => $ip,
            'created_at' => now(),
        ]);
    }
}
