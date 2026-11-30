<?php

namespace App\Modules\Shared\Services\PayG;

use App\Modules\Shared\Models\AdmInvoice;
use App\Modules\Shared\Models\PaymentTransaction;
use App\Modules\Shared\Services\AuditLogService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class DiscardedQrisCheckouts
{
    private const AUDIT_ACTION = 'PAYG_CHECKOUT_DISCARDED';

    public function retain(AdmInvoice $invoice): void
    {
        $transactions = $invoice->paymentTransactions()
            ->whereIn('payment_channel', PaymentTransaction::QRIS_CHANNELS)
            ->where('created_at', '>=', now()->subHours(24))
            ->get();

        foreach ($transactions as $transaction) {
            AuditLogService::record(self::AUDIT_ACTION, 'PaymentTransaction', (string) $transaction->id, null, [
                'transaction_ref' => $transaction->transaction_ref,
                'invoice_id' => $invoice->id,
                'amounts' => array_values(array_unique(array_filter([
                    (int) round((float) $transaction->amount),
                    (int) round((float) $transaction->payable_override_amount),
                ]))),
                'reserved_until' => $transaction->created_at->copy()->addHours(24)->timestamp,
            ], actorType: 'SYSTEM');
        }
    }

    public function find(string $reference): ?array
    {
        return $this->recent()->firstWhere('transaction_ref', $reference);
    }

    public function referencesByAmount(int $amount): array
    {
        return $this->recent()
            ->filter(static fn (array $checkout): bool => in_array($amount, $checkout['amounts'], true))
            ->pluck('transaction_ref')
            ->all();
    }

    public function reservedAmounts(): array
    {
        return $this->recent()->pluck('amounts')->flatten()->all();
    }

    private function recent(): Collection
    {
        return DB::table('adm_immutable_audit_trails')
            ->where('action', self::AUDIT_ACTION)
            ->where('created_at', '>=', now()->subHours(24))
            ->pluck('after')
            ->map(static fn (string $payload): array => json_decode($payload, true, flags: JSON_THROW_ON_ERROR))
            ->filter(static fn (array $checkout): bool => $checkout['reserved_until'] > now()->timestamp);
    }
}
