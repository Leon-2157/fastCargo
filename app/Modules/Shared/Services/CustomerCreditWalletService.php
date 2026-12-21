<?php

namespace App\Modules\Shared\Services;

use App\Modules\Shared\Models\CustomerCreditLedger;
use App\Modules\Shared\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CustomerCreditWalletService
{
    public function redeem(string $userId, string $bookingId, float $due): float
    {
        return DB::transaction(function () use ($userId, $bookingId, $due): float {
            $user = User::lockForUpdate()->findOrFail($userId);
            $amount = min((float) $user->credit_balance_idr, max(0, round($due, 2)));
            if ($amount > 0) {
                $this->post($user, $bookingId, 'CHECKOUT_DEBIT', -$amount, 'FastCargo checkout');
            }

            return $amount;
        });
    }

    public function credit(string $userId, ?string $bookingId, float $amount, string $description, string $type = 'REFUND_CREDIT'): void
    {
        if (round($amount, 2) <= 0) {
            return;
        }

        DB::transaction(function () use ($userId, $bookingId, $amount, $description, $type): void {
            $user = User::lockForUpdate()->findOrFail($userId);
            if ($user->anonymized_at) {
                throw ValidationException::withMessages([
                    'credit_wallet' => __('Credit cannot be added to a closed account.'),
                ]);
            }

            $this->post($user, $bookingId, $type, round($amount, 2), $description);
        });
    }

    private function post(User $user, ?string $bookingId, string $type, float $amount, string $description): void
    {
        $balance = round((float) $user->credit_balance_idr + $amount, 2);
        $user->forceFill(['credit_balance_idr' => $balance])->save();
        CustomerCreditLedger::create([
            'user_id' => $user->id, 'cargo_booking_id' => $bookingId, 'entry_type' => $type,
            'amount_idr' => $amount, 'balance_after_idr' => $balance, 'description' => $description,
        ]);
    }
}
