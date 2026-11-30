<?php

namespace App\Modules\Shared\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OpsOperatorProfile extends Model
{
    use HasUuids;

    protected $table = 'ops_operator_profiles';

    const SCOPE_COUNTRY_OPERATOR = 'COUNTRY_OPERATOR';

    const SCOPE_HUB_OPERATOR = 'HUB_OPERATOR';

    protected $fillable = [
        'user_id',
        'employee_id',
        'scope_level',
        'country_code',
        'assigned_hub_id',
        'role_tier',
        'wireguard_pubkey',
        'device_fingerprint',
        'payout_account',
        'kpi_rating',
        'is_on_duty',
    ];

    protected $hidden = ['payout_account'];

    protected function casts(): array
    {
        return [
            'payout_account' => 'encrypted',
            'kpi_rating' => 'decimal:2',
            'is_on_duty' => 'boolean',
        ];
    }

    public static function formatPayoutAccount(string $bankName, string $accountNumber, string $accountName): string
    {
        return sprintf(
            '%s - %s (%s)',
            strtoupper(trim($bankName)),
            preg_replace('/\D+/', '', $accountNumber),
            preg_replace('/\s+/', ' ', trim($accountName))
        );
    }

    public function maskedPayoutAccount(): ?string
    {
        $raw = trim((string) ($this->payout_account ?? ''));
        if ($raw === '') {
            return null;
        }

        $masked = preg_replace_callback(
            '/(?<= - )\d[\d -]*\d(?= \()/',
            static function (array $matches): string {
                $number = preg_replace('/\D+/', '', $matches[0]);

                return str_repeat('*', max(1, strlen($number) - 4)).substr($number, -4);
            },
            $raw
        );

        if ($masked !== null && $masked !== $raw) {
            return $masked;
        }

        $len = mb_strlen($raw);
        if ($len <= 4) {
            return str_repeat('*', $len);
        }

        return str_repeat('*', $len - 4).mb_substr($raw, -4);
    }

    /**
     * @return array{bank_name: string, masked_number: ?string, bank_account_name: string}
     */
    public function parsedPayoutAccount(): array
    {
        $raw = trim((string) ($this->payout_account ?? ''));
        if ($raw === '') {
            return [
                'bank_name' => '',
                'masked_number' => null,
                'bank_account_name' => '',
            ];
        }

        if (preg_match('/^(.+?)\s*-\s*([0-9\-\s]+)\s*\((.+)\)$/u', $raw, $matches) === 1) {
            $digits = preg_replace('/\s+/', '', trim($matches[2])) ?: '';
            $maskedNum = strlen($digits) > 4
                ? str_repeat('*', strlen($digits) - 4).substr($digits, -4)
                : str_repeat('*', strlen($digits));

            return [
                'bank_name' => trim($matches[1]),
                'masked_number' => $maskedNum,
                'bank_account_name' => trim($matches[3]),
            ];
        }

        return [
            'bank_name' => '',
            'masked_number' => $this->maskedPayoutAccount(),
            'bank_account_name' => '',
        ];
    }

    public function isCountryOperator(): bool
    {
        return filled($this->country_code);
    }

    public function isHubOperator(): bool
    {
        return false;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function hub(): BelongsTo
    {
        return $this->belongsTo(Port::class, 'assigned_hub_id');
    }

    public function cargoBookings(): HasMany
    {
        return $this->hasMany(OpsCargoBooking::class, 'assigned_operator_id');
    }
}
