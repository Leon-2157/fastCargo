@extends('layouts.dashboard')

@section('title', 'FastCargo Escrow Ledger')

@section('content')
<div class="space-y-5 min-w-0">
  <x-layout.page-header
    title="Multi-Milestone Escrow Ledger"
    subtitle="Transparent escrow governance: 30% Gate-In &bull; 40% Vessel Sailing &bull; 30% ePOD Delivery Confirmation."
  >
    <x-slot:breadcrumbs>
      <a href="{{ route('admin.finance.index') }}" class="inline-flex min-h-[44px] sm:min-h-0 items-center hover:text-cyan-glow transition">Finance Cockpit</a>
      <span aria-hidden="true">/</span>
      <span class="text-ink-primary">Escrow Ledger</span>
    </x-slot:breadcrumbs>

    <x-slot:actions>
      <x-ui.button :href="route('admin.finance.index')" variant="secondary" size="sm">
        Back to Finance Cockpit
      </x-ui.button>
    </x-slot:actions>
  </x-layout.page-header>

  @if(session('info'))
    <x-ui.alert type="info">{{ session('info') }}</x-ui.alert>
  @endif

  <x-ui.card title="Consignment Escrow Vault Entries" icon="shield" padding="p-0">
    @if($escrows->isEmpty())
      <div class="p-6">
        <x-ui.empty-state
          icon="shield"
          title="No active escrow entries"
          description="No active escrow entries found."
        />
      </div>
    @else
      <x-ui.table card-mobile>
        <x-slot:head>
          <tr>
            <th>Booking Resi</th>
            <th>Total Escrow Held</th>
            <th>Milestone 1 (30% Gate-In)</th>
            <th>Milestone 2 (40% Sailing)</th>
            <th>Milestone 3 (30% Delivery)</th>
            <th>Escrow Status</th>
            <th class="text-right">Manual Release</th>
          </tr>
        </x-slot:head>

        @foreach($escrows as $escrow)
          @php
            $escrowTone = match ($escrow->escrow_status) {
              'FULLY_SETTLED' => 'emerald',
              'REFUNDED' => 'cyan',
              'PARTIAL_REFUNDED', 'PARTIALLY_REFUNDED' => 'indigo',
              'DISPUTE_FROZEN' => 'crimson',
              default => 'amber',
            };
          @endphp
          <tr>
            <td class="min-w-0">
              <div class="font-mono font-semibold text-cyan-glow tabular-nums">
                {{ $escrow->cargoBooking?->tracking_number ?? 'Booking' }}
              </div>
              @if($escrow->legPayouts->isNotEmpty())
                <div class="mt-2 pt-2 border-t border-border-subtle space-y-1">
                  <div class="text-[11px] font-semibold text-ink-secondary">78% Operator Split Breakdown:</div>
                  @foreach($escrow->legPayouts as $payout)
                    <div class="text-xs text-ink-muted tabular-nums">
                      Leg #{{ $payout->shipmentLeg?->sequence_order ?? '?' }} ({{ $payout->shipmentLeg?->leg_type ?? 'LEG' }}):
                      <span class="font-mono font-semibold text-ink-primary">IDR {{ number_format((float) $payout->payout_amount_idr, 0, ',', '.') }}</span>
                      &rarr; {{ $payout->operatorProfile?->user?->name ?? $payout->operatorProfile?->employee_id ?? 'Station' }}
                    </div>
                  @endforeach
                </div>
              @endif
            </td>

            <td class="font-mono font-semibold text-ink-primary tabular-nums whitespace-nowrap">
              IDR {{ number_format($escrow->total_paid_amount, 0, ',', '.') }}
            </td>

            <td class="tabular-nums">
              <div class="font-mono text-xs font-semibold text-ink-primary whitespace-nowrap">
                IDR {{ number_format($escrow->milestone_1_pickup_amount, 0, ',', '.') }}
              </div>
              <div class="mt-1">
                <x-ui.badge :tone="$escrow->milestone_1_released_at ? 'emerald' : 'amber'" size="xs">
                  {{ $escrow->milestone_1_released_at ? 'Released' : 'Locked' }}
                </x-ui.badge>
              </div>
            </td>

            <td class="tabular-nums">
              <div class="font-mono text-xs font-semibold text-ink-primary whitespace-nowrap">
                IDR {{ number_format($escrow->milestone_2_sailing_amount, 0, ',', '.') }}
              </div>
              <div class="mt-1">
                <x-ui.badge :tone="$escrow->milestone_2_released_at ? 'emerald' : 'amber'" size="xs">
                  {{ $escrow->milestone_2_released_at ? 'Released' : 'Locked' }}
                </x-ui.badge>
              </div>
            </td>

            <td class="tabular-nums">
              <div class="font-mono text-xs font-semibold text-ink-primary whitespace-nowrap">
                IDR {{ number_format($escrow->milestone_3_delivered_amount, 0, ',', '.') }}
              </div>
              <div class="mt-1">
                <x-ui.badge :tone="$escrow->milestone_3_released_at ? 'emerald' : 'amber'" size="xs">
                  {{ $escrow->milestone_3_released_at ? 'Released' : 'Locked' }}
                </x-ui.badge>
              </div>
            </td>

            <td>
              <x-ui.badge :tone="$escrowTone" size="xs" dot>
                {{ str_replace('_', ' ', $escrow->escrow_status) }}
              </x-ui.badge>
              @if($escrow->refund_transaction_ref)
                <div class="mt-1.5 space-y-0.5 text-xs text-ink-muted tabular-nums">
                  <div>Ref: <code class="font-mono text-cyan-glow">{{ $escrow->refund_transaction_ref }}</code></div>
                  @if((float) ($escrow->refunded_amount ?? 0) > 0)
                    <div class="font-mono">Refund: IDR {{ number_format((float) $escrow->refunded_amount, 0, ',', '.') }}</div>
                  @endif
                  @if((float) ($escrow->demurrage_amount ?? 0) > 0)
                    <div class="font-mono">Demurrage: IDR {{ number_format((float) $escrow->demurrage_amount, 0, ',', '.') }}</div>
                  @endif
                </div>
              @endif
            </td>

            <td class="text-right">
              @if(! in_array($escrow->escrow_status, ['FULLY_SETTLED', 'DISPUTE_FROZEN', 'REFUNDED', 'PARTIAL_REFUNDED', 'PARTIALLY_REFUNDED'], true))
                <form method="POST" action="{{ route('admin.finance.escrow.release', $escrow->id) }}" class="inline-block">
                  @csrf
                  <input type="hidden" name="milestone" value="{{ $escrow->milestone_1_released_at ? ($escrow->milestone_2_released_at ? 3 : 2) : 1 }}">
                  <x-ui.button type="submit" variant="emerald" size="sm">
                    Release Next
                  </x-ui.button>
                </form>
              @elseif(in_array($escrow->escrow_status, ['REFUNDED', 'PARTIAL_REFUNDED', 'PARTIALLY_REFUNDED'], true))
                <span class="text-xs font-semibold text-[#7DD3FC]">Refund Settled</span>
              @elseif($escrow->escrow_status === 'DISPUTE_FROZEN')
                <span class="text-xs font-semibold text-[#FDA4AF]">Frozen</span>
              @else
                <span class="text-xs text-ink-muted">Settled</span>
              @endif
            </td>
          </tr>
        @endforeach

        @if($escrows->hasPages())
          <x-slot:pagination>
            {{ $escrows->links() }}
          </x-slot:pagination>
        @endif
      </x-ui.table>
    @endif
  </x-ui.card>
</div>
@endsection
