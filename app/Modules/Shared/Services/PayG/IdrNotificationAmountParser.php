<?php

namespace App\Modules\Shared\Services\PayG;

class IdrNotificationAmountParser
{
    /**
     * Extract a positive integer IDR amount from an Android payment notification message.
     */
    public static function extract(string $text): ?int
    {
        $normalized = (string) preg_replace("/[\u{00A0}\u{202F}\u{2007}\u{2009}\r\n\t]+/u", ' ', $text);
        $normalized = trim($normalized);
        if ($normalized === '' || self::hasMultipleAmounts($normalized)) {
            return null;
        }

        $matches = [];
        $matched = preg_match('/(?:Rp\.?|IDR)\s*(-?\d[\d.,]*(?:,-)?)/iu', $normalized, $matches, PREG_OFFSET_CAPTURE);
        if ($matched !== 1) {
            $matched = preg_match('/(-?\d[\d.,]*)\s*IDR\b/iu', $normalized, $matches, PREG_OFFSET_CAPTURE);
        }

        if ($matched !== 1) {
            return null;
        }

        $matchOffset = (int) $matches[0][1];
        $leadingContext = substr($normalized, 0, $matchOffset);
        if ($leadingContext !== '' && preg_match('/(?:^|[\s:(])-\s*$/u', $leadingContext) === 1) {
            return null;
        }

        $rawNumber = trim((string) $matches[1][0]);
        $rawNumber = (string) preg_replace('/,-$|[-]+$/', '', $rawNumber);
        $rawNumber = rtrim($rawNumber, '.,');

        if ($rawNumber === '' || str_starts_with($rawNumber, '-')) {
            return null;
        }

        if (preg_match('/^\d+$/D', $rawNumber) === 1) {
            $integerDigits = $rawNumber;
        } elseif (preg_match('/^(\d{1,3}(?:\.\d{3})+)(?:,0{1,2})?$/D', $rawNumber, $groups) === 1) {
            $integerDigits = str_replace('.', '', $groups[1]);
        } elseif (preg_match('/^(\d{1,3}(?:,\d{3})+)(?:\.0{1,2})?$/D', $rawNumber, $groups) === 1) {
            $integerDigits = str_replace(',', '', $groups[1]);
        } elseif (preg_match('/^(\d+)[.,]0{1,2}$/D', $rawNumber, $groups) === 1) {
            $integerDigits = $groups[1];
        } else {
            return null;
        }

        if ((float) $integerDigits >= PHP_INT_MAX) {
            return null;
        }

        $parsed = (int) $integerDigits;

        return $parsed > 0 ? $parsed : null;
    }

    public static function hasMultipleAmounts(string $text): bool
    {
        return preg_match_all('/(?:Rp\.?|IDR)\s*-?\d[\d.,]*|-?\d[\d.,]*\s*IDR\b/iu', $text) > 1;
    }
}
