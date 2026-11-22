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
        if ($normalized === '') {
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

        $hasDot = str_contains($rawNumber, '.');
        $hasComma = str_contains($rawNumber, ',');

        if ($hasDot && $hasComma) {
            $lastDot = (int) strrpos($rawNumber, '.');
            $lastComma = (int) strrpos($rawNumber, ',');

            if ($lastComma > $lastDot) {
                $integerDigits = str_replace('.', '', substr($rawNumber, 0, $lastComma));
            } else {
                $integerDigits = str_replace(',', '', substr($rawNumber, 0, $lastDot));
            }
        } elseif ($hasComma) {
            if (preg_match('/^\d+(?:,\d{3})+$/', $rawNumber) === 1) {
                $integerDigits = str_replace(',', '', $rawNumber);
            } elseif (preg_match('/^(\d+),\d{1,2}$/', $rawNumber, $m) === 1) {
                $integerDigits = $m[1];
            } else {
                $integerDigits = str_replace(',', '', $rawNumber);
            }
        } elseif ($hasDot) {
            if (preg_match('/^(\d+(?:\.\d{3})+)\.\d{1,2}$/', $rawNumber, $m) === 1) {
                $integerDigits = str_replace('.', '', $m[1]);
            } elseif (preg_match('/^\d+(?:\.\d{3})+$/', $rawNumber) === 1) {
                $integerDigits = str_replace('.', '', $rawNumber);
            } elseif (preg_match('/^(\d+)\.\d{1,2}$/', $rawNumber, $m) === 1) {
                $integerDigits = $m[1];
            } else {
                $integerDigits = str_replace('.', '', $rawNumber);
            }
        } else {
            $integerDigits = $rawNumber;
        }

        $integerDigits = (string) preg_replace('/\D/', '', $integerDigits);
        if ($integerDigits === '') {
            return null;
        }

        $parsed = (int) $integerDigits;

        return $parsed > 0 ? $parsed : null;
    }
}
