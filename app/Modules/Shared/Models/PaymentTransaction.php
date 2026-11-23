<?php

namespace App\Modules\Shared\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaymentTransaction extends Model
{
    use HasUuids;

    protected $table = 'payment_transactions';

    protected $fillable = [
        'invoice_id',
        'payer_user_id',
        'payment_gateway',
        'payment_channel',
        'transaction_ref',
        'amount',
        'currency_code',
        'exchange_rate_snapshot',
        'display_amount',
        'payable_override_amount',
        'payment_status',
        'raw_gateway_payload',
        'override_meta',
        'paid_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'exchange_rate_snapshot' => 'decimal:6',
            'display_amount' => 'decimal:2',
            'payable_override_amount' => 'decimal:2',
            'raw_gateway_payload' => 'array',
            'override_meta' => 'array',
            'paid_at' => 'datetime',
        ];
    }

    // Avoid hardcoded payment status strings across modules.
    const STATUS_PENDING = 'PENDING';

    const STATUS_SETTLEMENT = 'SETTLEMENT';

    const STATUS_EXPIRED = 'EXPIRED';

    const STATUS_FAILED = 'FAILED';

    const STATUS_REFUNDED = 'REFUNDED';

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(AdmInvoice::class, 'invoice_id');
    }

    public function payer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'payer_user_id');
    }
}
