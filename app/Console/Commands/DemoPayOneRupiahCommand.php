<?php

namespace App\Console\Commands;

use App\Modules\Shared\Models\AdmInvoice;
use App\Modules\Shared\Services\EmvcoQrisService;
use App\Modules\Shared\Services\PayG\EmvcoTlvCodec;
use App\Modules\Shared\Services\PayG\InvoiceCodeLookup;
use App\Modules\Shared\Services\PayG\PayGDaemonClient;
use App\Modules\Shared\Services\PayG\QrisCheckoutBuilder;
use App\Modules\Shared\Services\PayGPaymentGatewayService;
use Illuminate\Console\Command;

class DemoPayOneRupiahCommand extends Command
{
    protected $signature = 'cli:pay1rp {code : Invoice number, tracking number, QRIS ref, or UUID}';

    protected $description = 'Update dynamic QRIS payload & webhook matcher for an active checkout to 1 IDR';

    public function handle(
        InvoiceCodeLookup $lookup,
        PayGPaymentGatewayService $payg,
        EmvcoQrisService $emvco,
        QrisCheckoutBuilder $builder,
        PayGDaemonClient $daemonClient
    ): int {
        if (app()->isProduction() && ! config('app.cli_payment_helper_enabled', false)) {
            $this->error('CLI payment helper is disabled in production.');

            return self::FAILURE;
        }

        $code = (string) $this->argument('code');
        $resolved = $lookup->resolveForCheckout($code, $payg);

        if (! $resolved) {
            $this->error("No invoice or transaction found matching [{$code}].");

            return self::FAILURE;
        }

        $invoice = $resolved['invoice'];
        $tx = $resolved['transaction'];

        if ($invoice->payment_status === AdmInvoice::STATUS_PAID_SETTLED) {
            $this->error("Invoice {$invoice->invoice_number} is already settled.");

            return self::FAILURE;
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

        $daemonClient->syncCheckoutOverride($tx->transaction_ref, 1.00, $newQr);

        $this->info("Updated {$invoice->invoice_number} ({$tx->transaction_ref}) QRIS payable amount -> IDR 1 (CRC-16 valid).");

        return self::SUCCESS;
    }
}
