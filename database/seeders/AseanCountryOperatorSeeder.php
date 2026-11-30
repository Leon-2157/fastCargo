<?php

namespace Database\Seeders;

use App\Modules\Shared\Models\OpsOperatorProfile;
use App\Modules\Shared\Models\User;
use App\Modules\Shared\WhatsApp\WaGatewayClient;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;

class AseanCountryOperatorSeeder extends Seeder
{
    /**
     * @var array<string, array{name: string, timezone: string}>
     */
    private const COUNTRIES = [
        'ID' => ['name' => 'Indonesia Country Operator', 'timezone' => 'Asia/Jakarta'],
        'SG' => ['name' => 'Singapore Country Operator', 'timezone' => 'Asia/Singapore'],
        'MY' => ['name' => 'Malaysia Country Operator', 'timezone' => 'Asia/Kuala_Lumpur'],
        'TH' => ['name' => 'Thailand Country Operator', 'timezone' => 'Asia/Bangkok'],
        'VN' => ['name' => 'Vietnam Country Operator', 'timezone' => 'Asia/Ho_Chi_Minh'],
        'PH' => ['name' => 'Philippines Country Operator', 'timezone' => 'Asia/Manila'],
        'MM' => ['name' => 'Myanmar Country Operator', 'timezone' => 'Asia/Yangon'],
        'KH' => ['name' => 'Cambodia Country Operator', 'timezone' => 'Asia/Phnom_Penh'],
        'LA' => ['name' => 'Laos Country Operator', 'timezone' => 'Asia/Vientiane'],
        'BN' => ['name' => 'Brunei Country Operator', 'timezone' => 'Asia/Brunei'],
    ];

    /**
     * @var array<string, string>
     */
    public const PRIMARY_GATEWAYS = [
        'ID' => 'IDJKT',
        'SG' => 'SGSIN',
        'MY' => 'MYPKG',
        'TH' => 'THBKK',
        'VN' => 'VNSGN',
        'PH' => 'PHMNL',
        'MM' => 'MMRGN',
        'KH' => 'KHPNH',
        'LA' => 'LHKVL',
        'BN' => 'BNDWN',
    ];

    public const INDONESIA_PROFILE_ID = '019445a2-0001-7000-9000-000000000001';

    public static function buildCountryEmail(string $baseEmail, string $countryCode): string
    {
        $cc = strtolower(trim($countryCode));

        return "operator.{$cc}@fastcargo.com";
    }

    public static function resolveRecoveryEmail(string $baseEmail): ?string
    {
        $trimmed = trim($baseEmail);
        if (! filter_var($trimmed, FILTER_VALIDATE_EMAIL)) {
            return null;
        }
        $lower = strtolower($trimmed);
        if (str_ends_with($lower, '@example.com') || str_ends_with($lower, '@fastcargo.com')) {
            return null;
        }

        return $trimmed;
    }

    public static function normalizeE164Phone(string $rawPhone): string
    {
        $digits = WaGatewayClient::normalizePhone($rawPhone);

        return $digits !== '' ? '+'.$digits : '+628000000000';
    }

    public function run(): void
    {
        $baseEmail = (string) config('app.operator_seeder.base_email', 'operator@example.com');
        $recoveryEmail = self::resolveRecoveryEmail($baseEmail);
        $rawPhone = (string) config('app.operator_seeder.phone', '080000000000');
        $passwordHash = Hash::make((string) config('app.operator_seeder.default_password', 'password'));
        $normalizedPhone = self::normalizeE164Phone($rawPhone);

        $roleInternational = Role::firstOrCreate(['name' => 'operator_international', 'guard_name' => 'operator']);

        $seq = 1;
        foreach (self::COUNTRIES as $countryCode => $meta) {
            $ccLower = strtolower($countryCode);

            // Country Operator (ON): strictly 1 account per country.
            $emailOn = self::buildCountryEmail($baseEmail, $countryCode);
            $userOn = User::where('username', 'on_'.$ccLower)
                ->orWhere('email', $emailOn)
                ->first();

            if (! $userOn) {
                $userOn = new User;
                $userOn->id = sprintf('019445a2-00%02d-7000-8000-0000000000%02d', $seq, $seq);
                $userOn->fill([
                    'name' => $meta['name'],
                    'username' => 'on_'.$ccLower,
                    'email' => $emailOn,
                    'recovery_email' => $recoveryEmail,
                    'phone' => $normalizedPhone,
                    'password' => $passwordHash,
                    'user_type' => 'OPERATOR_USER',
                    'status' => 'ACTIVE',
                    'email_verified_at' => now(),
                    'timezone' => $meta['timezone'],
                ]);
                $userOn->save();
            } else {
                $userOn->fill([
                    'name' => $meta['name'],
                    'timezone' => $meta['timezone'],
                    'recovery_email' => $userOn->recovery_email ?: $recoveryEmail,
                ]);
                $userOn->save();
            }

            if (! $userOn->hasRole($roleInternational)) {
                $userOn->assignRole($roleInternational);
            }

            $profileOn = OpsOperatorProfile::where('user_id', $userOn->id)
                ->orWhere('country_code', $countryCode)
                ->first();
            if (! $profileOn) {
                $profileOn = new OpsOperatorProfile;
                $profileOn->id = sprintf('019445a2-00%02d-7000-9000-0000000000%02d', $seq, $seq);
                $profileOn->user_id = $userOn->id;
                $profileOn->fill([
                    'employee_id' => 'ON-'.$countryCode.'-001',
                    'scope_level' => OpsOperatorProfile::SCOPE_COUNTRY_OPERATOR,
                    'country_code' => $countryCode,
                    'assigned_hub_id' => null,
                    'role_tier' => 'OPERATOR_INTERNATIONAL',
                    'kpi_rating' => 5.00,
                    'is_on_duty' => true,
                ]);
                $profileOn->save();
            } else {
                $profileOn->fill([
                    'employee_id' => 'ON-'.$countryCode.'-001',
                    'scope_level' => OpsOperatorProfile::SCOPE_COUNTRY_OPERATOR,
                    'country_code' => $countryCode,
                    'assigned_hub_id' => null,
                    'role_tier' => 'OPERATOR_INTERNATIONAL',
                ]);
                $profileOn->save();
            }

            $seq++;
        }
    }
}
