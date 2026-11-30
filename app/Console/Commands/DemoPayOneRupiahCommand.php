<?php

namespace App\Console\Commands;

use App\Modules\Shared\Models\PaymentTransaction;
use App\Modules\Shared\Services\EmvcoQrisService;
use App\Modules\Shared\Services\PayG\EmvcoTlvCodec;
use App\Modules\Shared\Services\PayG\PayGDaemonClient;
use App\Modules\Shared\Services\PayG\QrisCheckoutBuilder;
use App\Modules\Shared\Services\PayG\QrisPaymentReferenceLookup;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class DemoPayOneRupiahCommand extends Command
{
    protected $signature = 'cli:pay1rp {ref : QRIS payment reference from Copy Payment Code}';

    protected $description = 'Update dynamic QRIS payload & webhook matcher for an active checkout to 1 IDR';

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

        $override = DB::transaction(fn () => $this->overrideCheckout($lookup, $emvco, $builder), 3);
        if ($override === null) {
            $this->error('Active QRIS payment reference not found. Refresh the invoice page and use Copy Payment Code.');

            return self::FAILURE;
        }

        [$tx, $newQr] = $override;
        $daemonClient->syncCheckoutOverride($tx->transaction_ref, 1.00, $newQr);
        $this->info("Updated {$tx->invoice->invoice_number} ({$tx->transaction_ref}) QRIS payable amount -> IDR 1 (CRC-16 valid).");

        return self::SUCCESS;
    }

    /** @return array{PaymentTransaction, string}|null */
    private function overrideCheckout(QrisPaymentReferenceLookup $lookup, EmvcoQrisService $emvco, QrisCheckoutBuilder $builder): ?array
    {
        $tx = $lookup->findForUpdate((string) $this->argument('ref'));
        if (! $tx || ! $lookup->isActive($tx)) {
            return null;
        }

        $payload = (array) ($tx->raw_gateway_payload ?? []);
        $baseQr = EmvcoTlvCodec::cleanQrisString((string) ($payload['qr_string'] ?? ''));

        if ($baseQr !== '' && $emvco->isValidEmvcoQris($baseQr)) {
            $newQr = $emvco->injectDynamicAmountIntoStaticQris($baseQr, 1.0);
        } else {
            $newQr = $builder->buildEmvcoPayload(
                $tx->transaction_ref,
                1.0,
                (string) ($payload['merchant_name'] ?? 'FASTCARGO ASEAN LOGISTICS')
            );
        }

        $payload['qr_string'] = $newQr;

        $tx->update([
            'payable_override_amount' => 1.00,
            'raw_gateway_payload' => $payload,
            'override_meta' => [
                'original_amount' => (float) $tx->amount,
                'payable_amount' => 1.00,
                'updated_at' => now()->toIso8601String(),
            ],
        ]);

        return [$tx, $newQr];
    }
}
