@extends('layouts.dashboard')

@section('title', 'Earnings & Payouts — FastCargo')

@section('content')
<div class="space-y-5">
  <x-layout.page-header title="Earnings &amp; Payouts" subtitle="Track escrow allocations and completed transfers." />
  <div class="grid gap-4 sm:grid-cols-3">
    @foreach (['Pending Escrow' => $pendingEscrow, 'Ready to Pay' => $readyToPay, 'Disbursed' => $disbursed] as $label => $amount)
      <x-ui.card :title="$label">
        <p class="font-mono text-lg text-cyan-glow">IDR {{ number_format($amount, 2) }}</p>
      </x-ui.card>
    @endforeach
  </div>
  <x-ui.card title="Leg Payout Ledger" padding="p-0">
    <x-ui.table card-mobile>
      <x-slot:head><tr><th>Waybill</th><th>Leg</th><th>Amount (IDR)</th><th>Status</th><th>Transfer Reference</th></tr></x-slot:head>
      @forelse($payouts as $payout)
        <tr>
          <td>{{ $payout->cargoBooking?->tracking_number }}</td>
          <td>{{ $payout->shipmentLeg?->sequence_order }} · {{ $payout->shipmentLeg?->fromHub?->name }} → {{ $payout->shipmentLeg?->toHub?->name }}</td>
          <td class="font-mono">{{ number_format((float) $payout->payout_amount_idr, 2) }}</td>
          <td>{{ $payout->payoutState() }}</td>
          <td class="font-mono">{{ $payout->disbursement_reference ?? '—' }}</td>
        </tr>
      @empty
        <tr><td colspan="5" class="text-ink-muted">No leg payouts recorded.</td></tr>
      @endforelse
    </x-ui.table>
  </x-ui.card>
  {{ $payouts->links() }}
</div>
@endsection
