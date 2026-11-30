<?php

namespace App\Modules\Shared\AI;

use App\Modules\Shared\WhatsApp\WaNotificationService;

class OperationalReply
{
    /** @return array{intent: string, reply: string}|null */
    public static function fromFacts(array $facts, string $question): ?array
    {
        $missing = __('No matching FastCargo data is available for this request.');
        $lines = [];
        if (isset($facts['requested_invoices'])) {
            $records = array_column($facts['invoice_records'], null, 'number');
            foreach ($facts['requested_invoices'] as $number) {
                $row = $records[$number] ?? null;
                $lines[] = $row ? $number.' · '.$row['status'].' · IDR '.number_format($row['amount']) : $number.' · '.$missing;
            }

            return ['intent' => 'invoice_lookup', 'reply' => implode("\n", $lines)];
        }
        if (isset($facts['requested_waybills'])) {
            $records = array_column($facts['shipments'], null, 'waybill');
            foreach ($facts['requested_waybills'] as $number) {
                $row = $records[$number] ?? null;
                $lines[] = $row ? $number.' · '.str_replace('_', ' ', $row['status'])."\n"
                    .implode(' → ', array_filter([$row['origin'], $row['destination']]))."\n".WaNotificationService::trackingUrl($number)
                    : $number.' · '.$missing;
            }

            return ['intent' => 'track_lookup', 'reply' => implode("\n\n", $lines)];
        }
        if ($quote = $facts['rate_quote'] ?? null) {
            $reply = match ($quote['status']) {
                'estimate' => __('Estimated :tier freight from :origin to :destination for :weight kg is IDR :total.', [
                    'tier' => $quote['tier'], 'origin' => $quote['origin'], 'destination' => $quote['destination'],
                    'weight' => $quote['weight_kg'], 'total' => number_format($quote['total_idr']),
                ]),
                'tier_unavailable' => __('This service tier is unavailable for this shipment.'),
                default => __('Send the origin, destination and weight in kg for a freight estimate.'),
            };

            return ['intent' => 'rate_quote', 'reply' => $reply];
        }
        if (isset($facts['booking_counts'])) {
            foreach ($facts['booking_counts'] as $status => $count) {
                $lines[] = $status.' · '.$count;
            }
            foreach ($facts['shipments'] ?? [] as $row) {
                $lines[] = $row['waybill'].' · '.$row['status'];
            }
        }
        if (isset($facts['outstanding_invoices_count'])) {
            $lines[] = __('Outstanding invoices').' · '.$facts['outstanding_invoices_count'].' · IDR '.number_format($facts['outstanding_invoices_total_idr']);
            $lines[] = __('Credit Wallet').' · IDR '.number_format($facts['credit_balance_idr']);
            foreach ($facts['outstanding_invoices'] as $row) {
                $lines[] = $row['invoice_number'].' · '.$row['status'].' · IDR '.number_format($row['amount_idr']);
            }
        }
        if ($lines !== [] || isset($facts['booking_counts']) || preg_match('/\b(resi|lacak|tracking|waybill|tagihan|invoices?|pembayaran|bayar|dibayar|lunas|paid|payments?|saldo|balance|ongkos|berapa biaya|delivery status|status kiriman)\b/i', $question)) {
            return ['intent' => 'account_lookup', 'reply' => $lines ? implode("\n", $lines) : $missing];
        }

        return null;
    }
}
