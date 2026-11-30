<?php

namespace App\Modules\Shared\Services;

use App\Modules\Shared\Models\ExchangeRate;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class ExchangeRateService
{
    public const SUPPORTED_CURRENCIES = ['IDR', 'SGD', 'MYR', 'THB', 'USD'];

    /**
     * Fallback IDR per 1 unit of currency when DB & live FX API are unavailable.
     */
    private const DEFAULT_RATES_TO_IDR = [
        'IDR' => 1.0,
        'SGD' => 11850.0,
        'MYR' => 3600.0,
        'THB' => 465.0,
        'USD' => 15900.0,
    ];

    public function normalizeCurrency(?string $currency): string
    {
        $code = strtoupper(trim((string) $currency));

        return in_array($code, self::SUPPORTED_CURRENCIES, true) ? $code : 'IDR';
    }

    public function activeCurrency(): string
    {
        try {
            if (request()->hasSession()) {
                return $this->normalizeCurrency((string) request()->session()->get('currency', 'IDR'));
            }
        } catch (Throwable) {
        }

        return 'IDR';
    }

    public function rateToIdr(string $currencyCode): float
    {
        $code = $this->normalizeCurrency($currencyCode);
        if ($code === 'IDR') {
            return 1.0;
        }

        try {
            $row = ExchangeRate::query()->where('currency_code', $code)->first();
            if ($row) {
                $rateToIdr = (float) ($row->rate_to_idr ?? 0);
                if ($rateToIdr > 0) {
                    return $rateToIdr;
                }
                if ((float) $row->rate > 0) {
                    return round(1 / (float) $row->rate, 6);
                }
            }
        } catch (Throwable) {
        }

        return self::DEFAULT_RATES_TO_IDR[$code] ?? 1.0;
    }

    /**
     * @return array{currency: string, amount: float, amount_idr: float, rate_to_idr: float, formatted: string}
     */
    public function convertFromIdr(float $amountIdr, ?string $currencyCode = null, ?float $rateToIdr = null): array
    {
        $code = $currencyCode !== null ? $this->normalizeCurrency($currencyCode) : $this->activeCurrency();
        $rateToIdr ??= $this->rateToIdr($code);
        $converted = $code === 'IDR'
            ? round($amountIdr, 0)
            : round($amountIdr / max(0.000001, $rateToIdr), 2);

        return [
            'currency' => $code,
            'amount' => $converted,
            'amount_idr' => round($amountIdr, 2),
            'rate_to_idr' => $rateToIdr,
            'formatted' => $this->formatAmount($converted, $code),
        ];
    }

    public function formatAmount(float $amount, string $currencyCode): string
    {
        $code = $this->normalizeCurrency($currencyCode);

        return $code === 'IDR'
            ? 'IDR '.number_format($amount, 0, ',', '.')
            : $code.' '.number_format($amount, 2, '.', ',');
    }

    /**
     * @return array<string, array{currency_code: string, rate_to_idr: float, source: string, is_manual_override: bool, synced_at: ?string}>
     */
    public function allRates(): array
    {
        $rows = [];
        try {
            $rows = ExchangeRate::query()->whereIn('currency_code', self::SUPPORTED_CURRENCIES)->get()->keyBy('currency_code')->all();
        } catch (Throwable) {
        }

        $result = [];
        foreach (self::SUPPORTED_CURRENCIES as $code) {
            $row = $rows[$code] ?? null;
            $result[$code] = [
                'currency_code' => $code,
                'rate_to_idr' => $row ? (float) ($row->rate_to_idr ?: $this->rateToIdr($code)) : (self::DEFAULT_RATES_TO_IDR[$code] ?? 1.0),
                'source' => (string) ($row->source ?? 'default'),
                'is_manual_override' => (bool) ($row->is_manual_override ?? false),
                'synced_at' => $row?->synced_at?->toIso8601String(),
            ];
        }

        return $result;
    }

    /**
     * @return array{synced: list<string>, skipped: list<string>, fallback: bool, source: string}
     */
    public function syncRates(): array
    {
        $endpoint = (string) config('services.fx.endpoint', 'https://open.er-api.com/v6/latest/IDR');
        $synced = [];
        $skipped = [];

        try {
            $response = Http::timeout(5)->acceptJson()->get($endpoint);
            $rates = $response->successful() ? ($response->json('rates') ?? null) : null;

            if (! is_array($rates) || empty($rates)) {
                return ['synced' => [], 'skipped' => [], 'fallback' => true, 'source' => 'db_fallback'];
            }

            $now = now();
            foreach (self::SUPPORTED_CURRENCIES as $code) {
                $existing = ExchangeRate::query()->where('currency_code', $code)->first();
                if ($existing && $existing->is_manual_override) {
                    $skipped[] = $code;

                    continue;
                }

                if ($code === 'IDR') {
                    $rateToIdr = 1.0;
                    $pairRate = 1.0;
                } else {
                    $apiRate = (float) ($rates[$code] ?? 0);
                    if ($apiRate <= 0) {
                        $skipped[] = $code;

                        continue;
                    }
                    $rateToIdr = round(1 / $apiRate, 6);
                    $pairRate = round($apiRate, 4);
                }

                ExchangeRate::updateOrCreate(
                    ['currency_code' => $code],
                    [
                        'currency_pair' => 'IDR_'.$code,
                        'rate' => $pairRate,
                        'rate_to_idr' => $rateToIdr,
                        'source' => 'open.er-api.com',
                        'is_manual_override' => false,
                        'synced_at' => $now,
                        'locked_at' => $now,
                        'expires_at' => $now->copy()->addDays(30),
                    ]
                );
                $synced[] = $code;
            }

            return ['synced' => $synced, 'skipped' => $skipped, 'fallback' => false, 'source' => 'open.er-api.com'];
        } catch (Throwable $e) {
            Log::warning('FX sync failed; retaining last persisted DB rates.', ['error' => $e->getMessage()]);

            return ['synced' => [], 'skipped' => [], 'fallback' => true, 'source' => 'db_fallback'];
        }
    }
}
