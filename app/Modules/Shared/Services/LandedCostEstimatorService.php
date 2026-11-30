<?php

namespace App\Modules\Shared\Services;

use App\Modules\Shared\Models\CountryTaxProfile;
use App\Modules\Shared\Models\OpsCargoBooking;

class LandedCostEstimatorService
{
    public function __construct(private ExchangeRateService $rates) {}

    public function forBooking(OpsCargoBooking $booking): ?array
    {
        $booking->loadMissing(['originHub', 'destinationHub', 'route.originPort', 'route.destinationPort', 'shipmentLegs']);

        return $this->estimate(
            $booking->originHub?->country_code ?? $booking->route?->originPort?->country_code,
            $booking->destinationHub?->country_code ?? $booking->route?->destinationPort?->country_code,
            (float) $booking->declared_goods_value * $this->rates->rateToIdr($booking->currency ?? 'IDR'),
            (float) $booking->shipmentLegs->sum('leg_fee_idr'),
        );
    }

    public function estimate(?string $origin, ?string $destination, float $goodsIdr, float $freightIdr): ?array
    {
        if (! $origin || ! $destination || $origin === $destination) {
            return null;
        }

        $profile = CountryTaxProfile::find($destination);
        if (! $profile) {
            return null;
        }

        $value = round(max(0, $goodsIdr) + max(0, $freightIdr), 2);
        $taxable = $value > (float) $profile->de_minimis_usd * $this->rates->rateToIdr('USD') ? $value : 0;
        $tax = (float) $profile->vat_gst_rate_pct;

        return [
            'country' => $destination,
            'customs_value_idr' => $value,
            'normal' => $this->calculate($taxable, (float) $profile->default_duty_rate_pct, $tax),
            'atiga' => in_array($origin, CountryTaxProfile::COUNTRIES, true)
                && in_array($destination, CountryTaxProfile::COUNTRIES, true)
                ? $this->calculate($taxable, (float) $profile->atiga_preferential_duty_pct, $tax)
                : null,
        ];
    }

    private function calculate(float $value, float $dutyRate, float $taxRate): array
    {
        $duty = round($value * $dutyRate / 100, 2);
        $tax = round(($value + $duty) * $taxRate / 100, 2);

        return ['duty_rate' => $dutyRate, 'tax_rate' => $taxRate, 'duty' => $duty, 'tax' => $tax, 'total' => $duty + $tax];
    }
}
