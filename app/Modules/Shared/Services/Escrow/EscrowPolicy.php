<?php

namespace App\Modules\Shared\Services\Escrow;

use App\Modules\Shared\Models\AdmSystemSetting;
use Illuminate\Validation\ValidationException;

class EscrowPolicy
{
    public const FEES = ['platform_fee_percent' => 12.0, 'operator_pool_percent' => 78.0, 'port_dues_percent' => 10.0];

    public const MILESTONES = ['escrow_milestone_1_percent' => 30.0, 'escrow_milestone_2_percent' => 40.0, 'escrow_milestone_3_percent' => 30.0];

    public static function percentages(array $defaults): array
    {
        $percentages = self::configured($defaults);

        return self::isValid($percentages) ? $percentages : $defaults;
    }

    public static function validateUpdate(array $input): void
    {
        foreach ([self::FEES, self::MILESTONES] as $defaults) {
            $updates = array_intersect_key($input, $defaults);
            if ($updates !== [] && ! self::isValid(array_replace(self::configured($defaults, lock: true), $updates))) {
                throw ValidationException::withMessages([
                    array_key_first($updates) => __('Each group of escrow percentages must total 100%.'),
                ]);
            }
        }
    }

    private static function configured(array $defaults, bool $lock = false): array
    {
        $settings = AdmSystemSetting::whereIn('key', array_keys($defaults))->orderBy('key');
        if ($lock) {
            $settings->lockForUpdate();
        }

        return array_replace($defaults, $settings->pluck('value', 'key')->all());
    }

    private static function isValid(array $values): bool
    {
        $totalHundredths = 0;
        foreach ($values as $value) {
            if (! is_numeric($value) || $value < 0 || $value > 100) {
                return false;
            }
            $hundredths = round((float) $value * 100, 6);
            if ($hundredths !== round($hundredths)) {
                return false;
            }
            $totalHundredths += (int) $hundredths;
        }

        return $totalHundredths === 10000;
    }
}
