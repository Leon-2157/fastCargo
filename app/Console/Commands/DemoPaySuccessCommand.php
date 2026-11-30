<?php

namespace App\Console\Commands;

use App\Modules\Shared\Models\PaymentTransaction;
use App\Modules\Shared\Services\PayG\QrisPaymentReferenceLookup;
use App\Modules\Shared\Services\PayGPaymentGatewayService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class DemoPaySuccessCommand extends Command
{
    protected $signature = 'cli:pay-success {ref : QRIS payment reference from Copy Payment Code}';

    protected $description = 'Settle an unpaid invoice through the official PayG & Escrow pipeline';

    public function handle(QrisPaymentReferenceLookup $lookup, PayGPaymentGatewayService $payg): int
    {
        if (app()->isProduction() && ! config('app.cli_payment_helper_enabled', false)) {
            $this->error('CLI payment helper is disabled in production.');

            return self::FAILURE;
        }

        return DB::transaction(fn () => $this->settleCheckout($lookup, $payg), 3);
    }

    private function settleCheckout(QrisPaymentReferenceLookup $lookup, PayGPaymentGatewayService $payg): int
    {
        $tx = $lookup->findForUpdate((string) $this->argument('ref'));
        if ($tx?->payment_status === PaymentTransaction::STATUS_SETTLEMENT) {
            $this->info("QRIS payment {$tx->transaction_ref} is already settled.");

            return self::SUCCESS;
        }

        if (! $tx || ! $lookup->isActive($tx)) {
            $this->error('Active QRIS payment reference not found. Refresh the invoice page and use Copy Payment Code.');

            return self::FAILURE;
        }

        $result = $payg->processSettlement($tx->transaction_ref, [
            'source' => 'CLI_PAY_SUCCESS',
            'settled_via' => 'artisan_cli',
        ]);

        if (! ($result['success'] ?? false)) {
            $this->error((string) ($result['message'] ?? 'Settlement failed.'));

            return self::FAILURE;
        }

        $this->info("Settled {$tx->invoice->invoice_number} (ref {$tx->transaction_ref}) -> PAID_SETTLED & Escrow HELD.");

        return self::SUCCESS;
    }
}
