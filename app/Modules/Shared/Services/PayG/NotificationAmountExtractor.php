<?php

namespace App\Modules\Shared\Services\PayG;

use App\Modules\Shared\Services\PayGPaymentGatewayService;
use Illuminate\Http\Request;

class NotificationAmountExtractor
{
    public static function extractFromRequest(Request $request, string $notificationText, string $notificationTitle): ?int
    {
        if (IdrNotificationAmountParser::hasMultipleAmounts($notificationText) || IdrNotificationAmountParser::hasMultipleAmounts($notificationTitle)) {
            return null;
        }

        $rawAmountInput = $request->input('amount');
        if ($rawAmountInput !== null && $rawAmountInput !== '') {
            $reportedAmount = PayGPaymentGatewayService::extractIdrAmount($notificationText);
            $explicitAmount = self::explicitAmount($rawAmountInput);

            return $reportedAmount === null || $reportedAmount === $explicitAmount ? $explicitAmount : null;
        }

        return ($notificationText !== '' ? PayGPaymentGatewayService::extractIdrAmount($notificationText) : null)
            ?? ($notificationTitle !== '' ? PayGPaymentGatewayService::extractIdrAmount($notificationTitle) : null);
    }

    private static function explicitAmount(mixed $rawAmountInput): ?int
    {
        if (is_numeric($rawAmountInput)) {
            $numeric = (float) $rawAmountInput;

            return $numeric > 0 && $numeric < PHP_INT_MAX && floor($numeric) === $numeric ? (int) $numeric : null;
        }

        return is_string($rawAmountInput) ? PayGPaymentGatewayService::extractIdrAmount($rawAmountInput) : null;
    }
}
