<?php

namespace App\Modules\Shared\Services\PayG;

use InvalidArgumentException;
use Throwable;

class EmvcoTlvCodec
{
    public static function cleanQrisString(string $qris): string
    {
        return trim(str_replace(["\r", "\n"], '', $qris));
    }

    /**
     * @return array<string, string>
     */
    public function parseTlv(string $payload): array
    {
        $len = strlen($payload);
        $cursor = 0;
        $tags = [];

        while ($cursor < $len) {
            if ($cursor + 4 > $len) {
                throw new InvalidArgumentException("Malformed QRIS TLV header at offset {$cursor}.");
            }
            $tag = substr($payload, $cursor, 2);
            $lengthText = substr($payload, $cursor + 2, 2);
            $cursor += 4;
            if (! ctype_digit($tag) || ! ctype_digit($lengthText)) {
                throw new InvalidArgumentException("Invalid QRIS TLV tag or length at offset {$cursor}.");
            }
            $valueLen = (int) $lengthText;
            if ($cursor + $valueLen > $len) {
                throw new InvalidArgumentException("QRIS TLV value for tag {$tag} exceeds payload length.");
            }
            $tags[$tag] = substr($payload, $cursor, $valueLen);
            $cursor += $valueLen;
        }

        return $tags;
    }

    /**
     * Extract EMVCo Merchant Account Information sub-tags (Tags 26-51).
     *
     * @param  array<string, string>  $tags
     * @return array{acquirer_domain: ?string, merchant_pan: ?string, merchant_id: ?string, nmid: ?string, criteria: ?string, accounts: array<int, array{tag: string, domain: ?string, pan: ?string, merchant_id: ?string, criteria: ?string}>}
     */
    public function extractMerchantAccounts(array $tags): array
    {
        $accounts = [];
        $acquirerDomain = $merchantPan = $merchantId = $nmid = $criteria = null;

        for ($tagNum = 26; $tagNum <= 51; $tagNum++) {
            $tagKey = str_pad((string) $tagNum, 2, '0', STR_PAD_LEFT);
            if (! isset($tags[$tagKey])) {
                continue;
            }
            try {
                $sub = $this->parseTlv($tags[$tagKey]);
            } catch (Throwable) {
                $sub = [];
            }
            $domain = $sub['00'] ?? null;
            $pan = $sub['01'] ?? null;
            $mid = $sub['02'] ?? null;
            $crit = $sub['03'] ?? null;
            $accounts[] = ['tag' => $tagKey, 'domain' => $domain, 'pan' => $pan, 'merchant_id' => $mid, 'criteria' => $crit];

            if ($tagNum < 51 && $acquirerDomain === null && $domain !== null) {
                $acquirerDomain = $domain;
            }
            $merchantPan ??= $pan;
            if ($tagNum < 51 && $merchantId === null && $mid !== null) {
                $merchantId = $mid;
            }
            if ($tagNum === 51 && $mid !== null) {
                $nmid = $mid;
            }
            $criteria ??= $crit;
        }

        return [
            'acquirer_domain' => $acquirerDomain ?? ($accounts[0]['domain'] ?? null),
            'merchant_pan' => $merchantPan,
            'merchant_id' => $merchantId,
            'nmid' => $nmid ?? $merchantId,
            'criteria' => $criteria,
            'accounts' => $accounts,
        ];
    }

    /**
     * Inject dynamic Tag 54 integer IDR nominal and POI 12 while preserving merchant tags.
     */
    public function injectDynamicAmount(string $staticQr, float $amount): string
    {
        $tags = $this->parseTlv(self::cleanQrisString($staticQr));
        $tags['01'] = '12';
        $tags['54'] = (string) max(1, (int) round($amount));
        $tags['53'] ??= '360';
        $tags['58'] ??= 'ID';
        unset($tags['63']);
        uksort($tags, static fn (string $a, string $b): int => ((int) $a) <=> ((int) $b));

        $body = '';
        foreach ($tags as $tag => $value) {
            $len = strlen($value);
            if ($len > 99) {
                throw new InvalidArgumentException("EMVCo tag {$tag} exceeds 99-byte limit ({$len} bytes).");
            }
            $body .= $tag.sprintf('%02d', $len).$value;
        }
        $body .= '6304';

        return $body.self::calculateCrc16Ccitt($body);
    }

    public static function resolveAcquirerLabel(?string $domain): ?string
    {
        if ($domain === null || trim($domain) === '') {
            return null;
        }
        $upper = strtoupper(trim($domain));

        return match (true) {
            str_contains($upper, 'GO-JEK') || str_contains($upper, 'GOPAY') => 'GoPay / GoBiz',
            str_contains($upper, 'SHOPEE') || str_contains($upper, 'AIRPAY') => 'ShopeePay',
            str_contains($upper, 'DANA') => 'DANA',
            str_contains($upper, 'LINKAJA') => 'LinkAja',
            str_contains($upper, 'OVO') => 'OVO',
            str_contains($upper, 'BCA') => 'BCA QRIS',
            str_contains($upper, 'BRI') => 'BRI QRIS',
            str_contains($upper, 'MANDIRI') => 'Bank Mandiri',
            str_contains($upper, 'BNI') => 'BNI QRIS',
            str_contains($upper, 'NOBU') => 'Nobu Bank QRIS',
            str_contains($upper, 'QRIS.WWW') => 'QRIS National',
            default => $domain,
        };
    }

    public static function calculateCrc16Ccitt(string $data): string
    {
        $crc = 0xFFFF;
        $len = strlen($data);
        for ($i = 0; $i < $len; $i++) {
            $crc ^= (ord($data[$i]) << 8);
            for ($j = 0; $j < 8; $j++) {
                $crc = ($crc & 0x8000) ? ((($crc << 1) ^ 0x1021) & 0xFFFF) : (($crc << 1) & 0xFFFF);
            }
        }

        return sprintf('%04X', $crc);
    }
}
