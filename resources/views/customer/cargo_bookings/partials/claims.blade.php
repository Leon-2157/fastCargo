@php
  $fx = app(\App\Modules\Shared\Services\ExchangeRateService::class);
  $activeCurrency = $fx->activeCurrency();
@endphp

<x-ui.card id="claims" :title="__('Shipment Claims')" icon="alert">
  @if ($errors->hasAny(['category', 'description', 'photo']))
    <x-ui.alert type="danger">{{ $errors->first() }}</x-ui.alert>
  @endif

  <ul class="space-y-3 text-sm">
    @forelse ($booking->customerClaims as $claim)
      <li class="rounded-xl border border-slate-200 bg-slate-50/70 p-3">
        <div class="flex flex-wrap items-center gap-2">
          <span class="font-mono font-semibold text-blue-700">{{ $claim->incident_ticket_no }}</span>
          <span>{{ __(ucfirst(strtolower($claim->claim_category))) }}</span>
          <x-ui.badge :status="$claim->approval_status" size="xs">
            {{ match ($claim->approval_status) {
              'APPROVED_BY_ADMIN' => __('Resolved'),
              'APPROVED_REFUND' => __('Refund Approved'),
              'APPROVED_PARTIAL_DEMURRAGE' => __('Partial Refund Approved'),
              'REJECTED' => __('Rejected'),
              default => __('Under Review'),
            } }}
          </x-ui.badge>
        </div>
        <p class="mt-2 break-words text-ink-secondary">{{ $claim->claim_description }}</p>
        @if ($claim->isFinanciallyResolved() && $booking->escrowLedger?->refund_transaction_ref)
          <p class="mt-1 font-mono text-xs text-ink-muted tabular-nums">
            {{ __('refund.status.' . ($booking->escrowLedger->refundDisbursementState() ?? 'legacy')) }} &middot;
            {{ $fx->convertFromIdr((float) ($booking->escrowLedger->approved_refund_amount ?? $booking->escrowLedger->refunded_amount), $activeCurrency)['formatted'] }} &middot;
            {{ $booking->escrowLedger->refund_transaction_ref }}
          </p>
        @endif
      </li>
    @empty
      <li class="text-ink-muted">{{ __('No claims submitted.') }}</li>
    @endforelse
  </ul>

  @if ($booking->canFileCustomerClaim())
    <form
      action="{{ route('customer.bookings.claims.store', $booking) }}"
      method="POST"
      enctype="multipart/form-data"
      class="mt-4 space-y-3"
      onsubmit="const btn = this.querySelector('button[type=submit]'); if (btn) { if (btn.disabled) return false; btn.disabled = true; btn.setAttribute('aria-disabled', 'true'); btn.textContent = {{ json_encode(__('Submitting...')) }}; }"
    >
      @csrf
      <x-ui.select id="claim-category" name="category" :label="__('Issue Category')" :selected="old('category')"
        :options="['DAMAGED' => __('Damage'), 'MISSING' => __('Missing Cargo'), 'DELAY' => __('Delay'), 'BILLING' => __('Billing')]" :error="$errors->first('category')" required />
      <div>
        <label for="claim-description" class="fc-label">{{ __('What happened?') }}</label>
        <textarea id="claim-description" name="description" class="fc-input w-full @error('description') is-invalid @enderror" rows="4" maxlength="2500" required>{{ old('description') }}</textarea>
        @error('description')<p class="mt-1 text-xs text-crimson-glow">{{ $message }}</p>@enderror
      </div>
      <div>
        <label for="claim-photo" class="fc-label">{{ __('Evidence Photo') }}</label>
        <input id="claim-photo" name="photo" type="file" accept="image/jpeg,image/png,image/webp" class="fc-input w-full @error('photo') is-invalid @enderror">
        <p class="mt-1 text-xs text-ink-muted">{{ __('JPEG, PNG or WebP up to 2 MB.') }}</p>
        @error('photo')<p class="mt-1 text-xs text-crimson-glow">{{ $message }}</p>@enderror
      </div>
      <x-ui.button type="submit">{{ __('Report Issue / Claim') }}</x-ui.button>
    </form>
  @endif
</x-ui.card>
