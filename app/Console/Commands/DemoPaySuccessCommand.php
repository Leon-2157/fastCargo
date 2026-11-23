<?php

namespace App\Console\Commands;

use App\Modules\Shared\Models\AdmInvoice;
use App\Modules\Shared\Services\PayG\InvoiceCodeLookup;
use App\Modules\Shared\Services\PayGPaymentGatewayService;
use Illuminate\Console\Command;

class DemoPaySuccessCommand extends Command
{
    protected $signature = 'cli:pay-success {code : Invoice number, tracking number, QRIS ref, or UUID}';

    protected $description = 'Settle an unpaid invoice through the official PayG & Escrow pipeline';

    public function handle(InvoiceCodeLookup $lookup, PayGPaymentGatewayService $payg): int
    {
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
            $this->info("Invoice {$invoice->invoice_number} is already PAID_SETTLED.");

            return self::SUCCESS;
        }

        $result = $payg->processSettlement($tx->transaction_ref, [
            'source' => 'CLI_PAY_SUCCESS',
            'settled_via' => 'artisan_cli',
        ]);

        if (! ($result['success'] ?? false)) {
            $this->error((string) ($result['message'] ?? 'Settlement failed.'));

            return self::FAILURE;
        }

        $this->info("Settled {$invoice->invoice_number} (ref {$tx->transaction_ref}) -> PAID_SETTLED & Escrow HELD.");

        return self::SUCCESS;
    }
}
