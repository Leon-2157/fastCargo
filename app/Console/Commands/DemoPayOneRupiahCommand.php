<?php

namespace App\Console\Commands;

use App\Modules\Shared\Models\PaymentTransaction;
use App\Modules\Shared\Services\EmvcoQrisService;
use App\Modules\Shared\Services\PayG\DiscardedQrisCheckouts;
use App\Modules\Shared\Services\PayG\EmvcoTlvCodec;
use App\Modules\Shared\Services\PayG\PayGDaemonClient;
use App\Modules\Shared\Services\PayG\QrisCheckoutBuilder;
use App\Modules\Shared\Services\PayG\QrisPaymentReferenceLookup;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class DemoPayOneRupiahCommand extends Command
{
    protected $signature = 'cli:pay1rp {ref : QRIS payment reference from Copy Payment Code}';

    protected $description = 'Update dynamic QRIS payload & webhook matcher for an active checkout to an unused random amount of 1–999 IDR';

    public function handle(
        QrisPaymentReferenceLookup $lookup,
        EmvcoQrisService $emvco,
        QrisCheckoutBuilder $builder,
        PayGDaemonClient $daemonClient
    ): int {
        if (app()->isProduction() && ! config('app.cli_payment_helper_enabled', false)) {
            $this->error('CLI payment helper is disabled in production.');

            return self::FAILURE;
        }

        $override = Cache::lock('payg:qris:issue', 60)->block(10,
            fn () => DB::transaction(fn () => $this->overrideCheckout($lookup, $emvco, $builder), 3));
        if ($override === null) {
            $this->error('Active QRIS payment reference not found. Refresh the invoice page and use Copy Payment Code.');

            return self::FAILURE;
        }

        [$tx, $newQr, $amount] = $override;
        $daemonClient->syncCheckoutOverride($tx->transaction_ref, $amount, $newQr);
        $this->info("Updated {$tx->invoice->invoice_number} ({$tx->transaction_ref}) QRIS payable amount -> IDR {$amount} (CRC-16 valid).");

        return self::SUCCESS;
    }

    /** @return array{PaymentTransaction, string, int}|null */
    private function overrideCheckout(QrisPaymentReferenceLookup $lookup, EmvcoQrisService $emvco, QrisCheckoutBuilder $builder): ?array
    {
        $tx = $lookup->findForUpdate((string) $this->argument('ref'));
        if (! $tx || ! $lookup->isActive($tx)) {
            return null;
        }

        $discarded = app(DiscardedQrisCheckouts::class);
        $recent = PaymentTransaction::where('created_at', '>=', now()->subHours(24))->get(['amount', 'payable_override_amount']);
        $reserved = array_merge($recent->pluck('amount')->all(), $recent->pluck('payable_override_amount')->all(), $discarded->reservedAmounts());
        $reserved = array_map(static fn ($value): int => (int) round((float) $value), $reserved);
        $available = array_values(array_diff(range(1, 999), $reserved));
        if ($available === []) {
            $this->error('No unused test amount in IDR 1–999. Wait for the 24-hour reservation window to clear.');

            return null;
        }
        $amount = $available[random_int(0, count($available) - 1)];
        // Preserve previous QR amounts so delayed notifications cannot settle a different checkout.
        $discarded->retain($tx->invoice);

        $payload = (array) ($tx->raw_gateway_payload ?? []);
        $baseQr = EmvcoTlvCodec::cleanQrisString((string) ($payload['qr_string'] ?? ''));

        if ($baseQr !== '' && $emvco->isValidEmvcoQris($baseQr)) {
            $newQr = $emvco->injectDynamicAmountIntoStaticQris($baseQr, $amount);
        } else {
            $newQr = $builder->buildEmvcoPayload(
                $tx->transaction_ref,
                $amount,
                (string) ($payload['merchant_name'] ?? 'FASTCARGO ASEAN LOGISTICS')
            );
        }

        $payload['qr_string'] = $newQr;

        $tx->update([
            'payable_override_amount' => $amount,
            'raw_gateway_payload' => $payload,
            'override_meta' => [
                'original_amount' => (float) $tx->amount,
                'payable_amount' => $amount,
                'updated_at' => now()->toIso8601String(),
            ],
        ]);

        return [$tx, $newQr, $amount];
    }
}
