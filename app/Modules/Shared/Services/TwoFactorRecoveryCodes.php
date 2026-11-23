<?php

namespace App\Modules\Shared\Services;

use App\Modules\Shared\Models\User;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class TwoFactorRecoveryCodes
{
    public const VALIDATION = ['required', 'string', 'regex:/^(?:\d{6}|[A-Z0-9]{4}-[A-Z0-9]{4})$/iD'];

    public function issue(User $user, ?string $secret = null): array
    {
        $issued = DB::transaction(function () use ($user, $secret): array {
            $locked = User::lockForUpdate()->findOrFail($user->id);
            if ($locked->hasTwoFactorEnabled() === ($secret !== null)) {
                throw ValidationException::withMessages(['code' => 'Two-factor status changed. Refresh the page to continue.']);
            }

            $codes = [];
            while (count($codes) < 8) {
                $raw = Str::upper(Str::random(8));
                $code = substr($raw, 0, 4).'-'.substr($raw, 4);
                $codes[$code] = $this->hash($locked, $code);
            }

            $locked->two_factor_recovery_codes = $this->encode(array_values($codes));
            if ($secret !== null) {
                $locked->two_factor_secret = encrypt($secret);
                $locked->two_factor_enabled_at = now();
            }
            $locked->save();

            return array_keys($codes);
        });
        $user->refresh();

        return $issued;
    }

    public function consume(User $user, string $code): bool
    {
        return DB::transaction(function () use ($user, $code): bool {
            $locked = User::lockForUpdate()->findOrFail($user->id);
            if (! $locked->hasTwoFactorEnabled() || ! $locked->two_factor_recovery_codes) {
                return false;
            }

            try {
                $hashes = json_decode(Crypt::decryptString($locked->two_factor_recovery_codes), true, flags: JSON_THROW_ON_ERROR);
            } catch (DecryptException|\JsonException) {
                return false;
            }

            $candidate = $this->hash($locked, $code);
            foreach ($hashes as $index => $hash) {
                if (hash_equals($hash, $candidate)) {
                    unset($hashes[$index]);
                    $locked->two_factor_recovery_codes = $this->encode(array_values($hashes));
                    $locked->save();

                    return true;
                }
            }

            return false;
        });
    }

    private function hash(User $user, string $code): string
    {
        return hash_hmac('sha256', $user->id.':'.strtoupper($code), (string) config('app.key'));
    }

    private function encode(array $hashes): string
    {
        return Crypt::encryptString(json_encode($hashes, JSON_THROW_ON_ERROR));
    }
}
