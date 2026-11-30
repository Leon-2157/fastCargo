<?php

namespace App\Modules\Shared\Services;

use App\Modules\Shared\Services\PayG\EmvcoTlvCodec;
use App\Modules\Shared\Services\PayG\IdrNotificationAmountParser;
use Throwable;

class EmvcoQrisService
{
    public function __construct(
        private readonly EmvcoTlvCodec $tlvCodec = new EmvcoTlvCodec,
    ) {}

    public static function cleanQrisString(string $qris): string
    {
        return EmvcoTlvCodec::cleanQrisString($qris);
    }

    /**
     * @return array<string, string>
     */
    public function parseEmvcoTlv(string $payload): array
    {
        return $this->tlvCodec->parseTlv($payload);
    }

    /**
     * Parse EMVCo ASPI QRIS metadata including CRC-16 validation and merchant account details.
     *
     * @return array{
     *     valid: bool, crc_valid: bool, payload_format: ?string, poi_method: ?string,
     *     poi_label: string, merchant_name: ?string, merchant_city: ?string, postal_code: ?string,
     *     country_code: ?string, currency_code: ?string, mcc: ?string, amount: ?string,
     *     acquirer_domain: ?string, acquirer_label: ?string, merchant_pan: ?string, merchant_id: ?string,
     *     nmid: ?string, criteria: ?string, crc_provided: ?string, crc_computed: ?string,
     *     accounts: array<int, array{tag: string, domain: ?string, pan: ?string, merchant_id: ?string, criteria: ?string}>,
     *     error: ?string
     * }
     */
    public function parseEmvcoMetadata(string $qris): array
    {
        $cleaned = self::cleanQrisString($qris);
        $result = $this->emptyMetadata();

        if ($cleaned === '') {
            return $this->failMetadata($result, 'QRIS string is empty.');
        }

        if (! str_starts_with($cleaned, '000201')) {
            return $this->failMetadata($result, 'QRIS string must start with EMVCo Payload Format Indicator 000201.');
        }

        if (preg_match('/6304([0-9A-Fa-f]{4})$/', $cleaned, $crcMatch) !== 1) {
            return $this->failMetadata($result, 'Missing or malformed trailing EMVCo Tag 63 CRC-16 checksum.');
        }

        $crcProvided = strtoupper($crcMatch[1]);
        $crcComputed = self::calculateCrc16Ccitt(substr($cleaned, 0, -4));
        $crcValid = hash_equals($crcComputed, $crcProvided);
        $result['crc_provided'] = $crcProvided;
        $result['crc_computed'] = $crcComputed;
        $result['crc_valid'] = $crcValid;

        try {
            $tags = $this->parseEmvcoTlv($cleaned);
        } catch (Throwable $e) {
            return $this->failMetadata($result, $e->getMessage());
        }

        $payloadFormat = $tags['00'] ?? null;
        $poiMethod = $tags['01'] ?? null;
        $accountData = $this->tlvCodec->extractMerchantAccounts($tags);

        $merchantName = isset($tags['59']) ? trim($tags['59']) : null;
        $merchantCity = isset($tags['60']) ? trim($tags['60']) : null;

        $result['payload_format'] = $payloadFormat;
        $result['poi_method'] = $poiMethod;
        $result['poi_label'] = match ($poiMethod) {
            '11' => 'Static (11)',
            '12' => 'Dynamic (12)',
            default => $poiMethod !== null ? "POI ({$poiMethod})" : 'Unknown',
        };
        $result['merchant_name'] = $merchantName !== '' ? $merchantName : null;
        $result['merchant_city'] = $merchantCity !== '' ? $merchantCity : null;
        $result['postal_code'] = isset($tags['61']) && trim($tags['61']) !== '' ? trim($tags['61']) : null;
        $result['country_code'] = $tags['58'] ?? null;
        $result['currency_code'] = $tags['53'] ?? null;
        $result['mcc'] = $tags['52'] ?? null;
        $result['amount'] = $tags['54'] ?? null;
        $result['acquirer_domain'] = $accountData['acquirer_domain'];
        $result['acquirer_label'] = self::resolveAcquirerLabel($accountData['acquirer_domain']);
        $result['merchant_pan'] = $accountData['merchant_pan'];
        $result['merchant_id'] = $accountData['merchant_id'];
        $result['nmid'] = $accountData['nmid'];
        $result['criteria'] = $accountData['criteria'];
        $result['accounts'] = $accountData['accounts'];

        if (! $crcValid) {
            return $this->failMetadata($result, "CRC-16 checksum mismatch (expected {$crcComputed}, found {$crcProvided}).");
        }
        if ($payloadFormat !== '01') {
            return $this->failMetadata($result, 'Invalid EMVCo Tag 00 payload format indicator.');
        }
        if ($accountData['accounts'] === []) {
            return $this->failMetadata($result, 'Missing Merchant Account Information tags (Tag 26-51).');
        }
        if ($result['merchant_name'] === null) {
            return $this->failMetadata($result, 'Missing Merchant Name (EMVCo Tag 59).');
        }

        $result['valid'] = true;

        return $result;
    }

    public function isPilotMerchantQr(array $meta): bool
    {
        return $meta['valid'] && $meta['poi_method'] === '11' && $meta['currency_code'] === '360'
            && $meta['country_code'] === 'ID' && filled($meta['merchant_pan'])
            && $meta['acquirer_label'] === 'GoPay / GoBiz';
    }

    public function isValidEmvcoQris(string $qris): bool
    {
        return $this->parseEmvcoMetadata($qris)['valid'] === true;
    }

    public function injectDynamicAmountIntoStaticQris(string $staticQr, float $amount): string
    {
        return $this->tlvCodec->injectDynamicAmount($staticQr, $amount);
    }

    public static function extractIdrAmount(string $text): ?int
    {
        return IdrNotificationAmountParser::extract($text);
    }

    public static function resolveAcquirerLabel(?string $domain): ?string
    {
        return EmvcoTlvCodec::resolveAcquirerLabel($domain);
    }

    public static function calculateCrc16Ccitt(string $data): string
    {
        return EmvcoTlvCodec::calculateCrc16Ccitt($data);
    }

    /**
     * @return array<string, mixed>
     */
    private function emptyMetadata(): array
    {
        return [
            'valid' => false,
            'crc_valid' => false,
            'payload_format' => null,
            'poi_method' => null,
            'poi_label' => 'Unknown',
            'merchant_name' => null,
            'merchant_city' => null,
            'postal_code' => null,
            'country_code' => null,
            'currency_code' => null,
            'mcc' => null,
            'amount' => null,
            'acquirer_domain' => null,
            'acquirer_label' => null,
            'merchant_pan' => null,
            'merchant_id' => null,
            'nmid' => null,
            'criteria' => null,
            'crc_provided' => null,
            'crc_computed' => null,
            'accounts' => [],
            'error' => null,
        ];
    }

    /**
     * @param  array<string, mixed>  $result
     * @return array<string, mixed>
     */
    private function failMetadata(array $result, string $error): array
    {
        $result['error'] = $error;

        return $result;
    }
}
