<x-ui.card title="Shipment Claims" icon="alert">
  @if (session('success'))
    <x-ui.alert type="success">{{ session('success') }}</x-ui.alert>
  @endif
  @if ($errors->hasAny(['category', 'description', 'photo']))
    <x-ui.alert type="danger">{{ $errors->first() }}</x-ui.alert>
  @endif

  <ul class="space-y-3 text-sm">
    @forelse ($booking->customerClaims as $claim)
      <li class="rounded-xl border border-border-hairline p-3">
        <div class="flex flex-wrap items-center gap-2">
          <span class="font-mono text-cyan-glow">{{ $claim->incident_ticket_no }}</span>
          <span>{{ ucfirst(strtolower($claim->claim_category)) }}</span>
          <x-ui.badge :status="$claim->approval_status" size="xs">
            {{ match ($claim->approval_status) {
              'APPROVED_BY_ADMIN' => 'Resolved',
              'APPROVED_REFUND' => 'Refund Approved',
              'APPROVED_PARTIAL_DEMURRAGE' => 'Partial Refund Approved',
              'REJECTED' => 'Rejected',
              default => 'Under Review',
            } }}
          </x-ui.badge>
        </div>
        <p class="mt-2 break-words text-ink-secondary">{{ $claim->claim_description }}</p>
        @if ($claim->isFinanciallyResolved() && $booking->escrowLedger?->refund_transaction_ref)
          <p class="mt-1 text-ink-muted">
            IDR {{ number_format((float) $booking->escrowLedger->refunded_amount, 2) }} · {{ $booking->escrowLedger->refund_transaction_ref }}
          </p>
        @endif
      </li>
    @empty
      <li class="text-ink-muted">No claims submitted.</li>
    @endforelse
  </ul>

  @if ($booking->canFileCustomerClaim())
    <form action="{{ route('customer.bookings.claims.store', $booking) }}" method="POST" enctype="multipart/form-data" class="mt-4 space-y-3">
      @csrf
      <x-ui.select id="claim-category" name="category" label="Issue Category" :selected="old('category')"
        :options="['DAMAGED' => 'Damage', 'MISSING' => 'Missing Cargo', 'DELAY' => 'Delay', 'BILLING' => 'Billing']" required />
      <div>
        <label for="claim-description" class="fc-label">What happened?</label>
        <textarea id="claim-description" name="description" class="fc-input w-full" rows="4" maxlength="2500" required>{{ old('description') }}</textarea>
      </div>
      <div>
        <label for="claim-photo" class="fc-label">Evidence Photo</label>
        <input id="claim-photo" name="photo" type="file" accept="image/jpeg,image/png,image/webp" class="fc-input w-full">
        <p class="mt-1 text-xs text-ink-muted">JPEG, PNG or WebP up to 2 MB.</p>
      </div>
      <x-ui.button type="submit">Report Issue / Claim</x-ui.button>
    </form>
  @endif
</x-ui.card>
