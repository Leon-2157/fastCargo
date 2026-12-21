<?php

namespace App\Modules\Shared\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AdmInvoice extends Model
{
    use HasUuids;

    protected $table = 'adm_invoices';

    protected $fillable = [
        'invoice_number',
        'user_id',
        'cargo_booking_id',
        'total_invoice_amount',
        'promo_code',
        'promo_discount_idr',
        'credit_used_idr',
        'rounding_adjustment_idr',
        'display_amount',
        'currency',
        'currency_code',
        'exchange_rate_locked',
        'exchange_rate_snapshot',
        'due_date',
        'payment_status',
        'awaiting_customs_review',
        'payment_window_started_at',
        'paid_at',
        'refunded_amount',
        'refunded_at',
        'refund_transaction_ref',
    ];

    protected function casts(): array
    {
        return [
            'total_invoice_amount' => 'decimal:2',
            'promo_discount_idr' => 'decimal:2',
            'credit_used_idr' => 'decimal:2',
            'rounding_adjustment_idr' => 'decimal:2',
            'display_amount' => 'decimal:2',
            'exchange_rate_locked' => 'decimal:6',
            'exchange_rate_snapshot' => 'decimal:6',
            'due_date' => 'date',
            'awaiting_customs_review' => 'boolean',
            'payment_window_started_at' => 'datetime',
            'paid_at' => 'datetime',
            'refunded_amount' => 'decimal:2',
            'refunded_at' => 'datetime',
        ];
    }

    // Avoid hardcoded invoice status strings across modules.
    const STATUS_UNPAID = 'UNPAID';

    const STATUS_PARTIALLY_PAID = 'PARTIALLY_PAID';

    const STATUS_OVERDUE = 'OVERDUE';

    const STATUS_PAID_SETTLED = 'PAID_SETTLED';

    const STATUS_CANCELLED = 'CANCELLED';

    const STATUS_REFUNDED = 'REFUNDED';

    const STATUS_PARTIALLY_REFUNDED = 'PARTIALLY_REFUNDED';

    public const OUTSTANDING = [self::STATUS_UNPAID, self::STATUS_PARTIALLY_PAID, self::STATUS_OVERDUE];

    public function refundDisbursementState(): ?string
    {
        if (! $this->isRefundedOrPartial()) {
            return null;
        }

        $ledger = $this->booking?->escrowLedger;

        return $ledger && $ledger->refund_transaction_ref === $this->refund_transaction_ref
            ? ($ledger->refundDisbursementState() ?? 'legacy')
            : 'legacy';
    }

    public function scopeVerifiedRefunds(Builder $query): Builder
    {
        return $query->whereNotNull('refunded_at')->whereIn('payment_status', [self::STATUS_REFUNDED, self::STATUS_PARTIALLY_REFUNDED])
            ->whereHas('booking.escrowLedger', fn (Builder $ledger) => $ledger->verifiedRefunds()
                ->whereColumn('adm_escrow_ledgers.refund_transaction_ref', 'adm_invoices.refund_transaction_ref'));
    }

    public function isRefundedOrPartial(): bool
    {
        return in_array($this->payment_status, [self::STATUS_REFUNDED, self::STATUS_PARTIALLY_REFUNDED], true);
    }

    protected static function booted(): void
    {
        static::creating(function (AdmInvoice $invoice): void {
            if (empty($invoice->user_id) && ! empty($invoice->cargo_booking_id)) {
                $invoice->user_id = OpsCargoBooking::where('id', $invoice->cargo_booking_id)->value('shipper_id');
            }
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    // Nullable to allow standalone administrative fee invoices without a booking.
    public function cargoBooking(): BelongsTo
    {
        return $this->belongsTo(OpsCargoBooking::class, 'cargo_booking_id');
    }

    public function booking(): BelongsTo
    {
        return $this->cargoBooking();
    }

    public function paymentTransactions(): HasMany
    {
        return $this->hasMany(PaymentTransaction::class, 'invoice_id');
    }
}
