@extends('layouts.dashboard')

@section('title', 'Operator Incident Review')

@section('content')
@php $activeStatus = request('status'); @endphp

<div class="space-y-5 min-w-0">
  <x-layout.page-header
    title="Operator Incident &amp; Escalation Review"
    subtitle="Adjudicate emergency funds, weather delays, and damage claims from terminal operators."
  />

  @if(isset($stats))
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 sm:gap-4">
      <x-ui.kpi
        label="Pending Adjudication"
        :value="number_format($stats['pending'] ?? 0)"
        icon="alert"
        tone="amber"
      />
      <x-ui.kpi
        label="Approved Escalations"
        :value="number_format($stats['approved'] ?? 0)"
        icon="check"
        tone="emerald"
      />
      <x-ui.kpi
        label="Rejected Claims"
        :value="number_format($stats['rejected'] ?? 0)"
        icon="close"
        tone="crimson"
      />
    </div>
  @endif

  <x-ui.card title="Master Field Incident Queue" icon="alert" padding="p-4 sm:p-5">
    <x-slot:actions>
      <div class="flex flex-wrap items-center gap-2">
        <form method="GET" action="{{ route('admin.incidents.index') }}" class="flex items-center gap-2">
          @if($activeStatus)
            <input type="hidden" name="status" value="{{ $activeStatus }}">
          @endif
          <label for="incidentSearchInput" class="sr-only">Search incidents</label>
          <input
            id="incidentSearchInput"
            type="text"
            name="search"
            class="fc-input min-h-[44px] w-48 sm:w-60 text-xs"
            placeholder="Ticket #, category, or resi..."
            value="{{ request('search') }}"
          >
          <x-ui.button type="submit" variant="primary" size="sm" icon="search">Filter</x-ui.button>
          @if(request('search'))
            <x-ui.button
              :href="route('admin.incidents.index', ['status' => $activeStatus])"
              variant="secondary"
              size="sm"
              icon="close"
              aria-label="Clear incident search"
            />
          @endif
        </form>

        <div class="flex flex-wrap items-center gap-1.5" role="group" aria-label="Incident status filter">
          <x-ui.button
            :href="route('admin.incidents.index', ['search' => request('search')])"
            :variant="!$activeStatus || $activeStatus === 'ALL' ? 'primary' : 'secondary'"
            size="sm"
          >All</x-ui.button>
          <x-ui.button
            :href="route('admin.incidents.index', ['status' => 'PENDING', 'search' => request('search')])"
            :variant="in_array($activeStatus, ['PENDING', 'PENDING_REVIEW'], true) ? 'amber' : 'secondary'"
            size="sm"
          >Pending</x-ui.button>
          <x-ui.button
            :href="route('admin.incidents.index', ['status' => 'APPROVED_ANY', 'search' => request('search')])"
            :variant="in_array($activeStatus, ['APPROVED_ANY', 'APPROVED_BY_ADMIN', 'APPROVED_REFUND', 'APPROVED_PARTIAL_DEMURRAGE'], true) ? 'emerald' : 'secondary'"
            size="sm"
          >Approved</x-ui.button>
          <x-ui.button
            :href="route('admin.incidents.index', ['status' => 'REJECTED', 'search' => request('search')])"
            :variant="$activeStatus === 'REJECTED' ? 'danger' : 'secondary'"
            size="sm"
          >Rejected</x-ui.button>
        </div>
      </div>
    </x-slot:actions>

    @if($incidents->isEmpty())
      <x-ui.empty-state
        icon="shield"
        title="No field incident escalations"
        description="No field incident escalations match the current filter criteria."
      />
    @else
      <x-ui.table card-mobile>
        <x-slot:head>
          <tr>
            <th>Ticket #</th>
            <th>Booking Resi</th>
            <th>Category</th>
            <th>Requested Cost</th>
            <th>Reporting Officer</th>
            <th>Notes / Rationale</th>
            <th>Status</th>
            <th class="text-right">Governance Decision</th>
          </tr>
        </x-slot:head>

        @foreach($incidents as $inc)
          @php
            $incBadge = match(true) {
              $inc->approval_status === 'APPROVED_REFUND' => ['tone' => 'cyan', 'label' => 'REFUND APPROVED'],
              $inc->approval_status === 'APPROVED_PARTIAL_DEMURRAGE' => ['tone' => 'indigo', 'label' => 'PARTIAL DEMURRAGE'],
              $inc->approval_status === 'APPROVED_BY_ADMIN' => ['tone' => 'emerald', 'label' => 'APPROVED'],
              in_array($inc->approval_status, ['PENDING', 'PENDING_REVIEW'], true) => ['tone' => 'amber', 'label' => 'PENDING REVIEW'],
              default => ['tone' => 'crimson', 'label' => 'REJECTED'],
            };
          @endphp
          <tr>
            <td>
              <a href="{{ route('admin.incidents.show', $inc->id) }}" class="inline-flex min-h-[44px] sm:min-h-0 items-center font-mono font-bold text-cyan-glow hover:underline tabular-nums">
                {{ $inc->incident_ticket_no }}
              </a>
            </td>
            <td>
              <x-ui.badge tone="slate" size="xs" class="font-mono">
                {{ $inc->cargoBooking?->tracking_number ?? '—' }}
              </x-ui.badge>
            </td>
            <td>
              <x-ui.badge tone="crimson" size="xs">{{ str_replace('_', ' ', $inc->incident_type) }}</x-ui.badge>
            </td>
            <td class="font-mono font-semibold text-ink-primary tabular-nums whitespace-nowrap">
              @if($inc->requested_amount > 0)
                IDR {{ number_format($inc->requested_amount, 0, ',', '.') }}
              @else
                <span class="text-ink-muted">—</span>
              @endif
            </td>
            <td class="text-xs text-ink-secondary">{{ $inc->reported_by_role === 'CUSTOMER' ? 'Customer' : ($inc->reporter?->user?->name ?? 'Terminal Officer') }}</td>
            <td class="text-xs text-ink-muted max-w-[240px]">{{ Str::limit($inc->admin_notes ?? 'No notes', 60) }}</td>
            <td>
              <x-ui.badge :tone="$incBadge['tone']" size="xs" dot>{{ $incBadge['label'] }}</x-ui.badge>
            </td>
            <td class="text-right">
              <div class="inline-flex flex-wrap items-center justify-end gap-1.5">
                <x-ui.button :href="route('admin.incidents.show', $inc->id)" variant="secondary" size="sm">
                  Inspect
                </x-ui.button>

                @if(in_array($inc->approval_status, ['PENDING', 'PENDING_REVIEW'], true))
                  <form method="POST" action="{{ route('admin.incidents.approve', $inc->id) }}">
                    @csrf
                    <x-ui.button type="submit" variant="emerald" size="sm" icon="check" aria-label="Approve incident {{ $inc->incident_ticket_no }}">
                      Approve
                    </x-ui.button>
                  </form>
                  <form method="POST" action="{{ route('admin.incidents.reject', $inc->id) }}">
                    @csrf
                    <x-ui.button type="submit" variant="danger" size="sm" icon="close" aria-label="Reject incident {{ $inc->incident_ticket_no }}" />
                  </form>
                @else
                  <span class="text-xs text-ink-muted">Adjudicated</span>
                @endif
              </div>
            </td>
          </tr>
        @endforeach

        @if($incidents->hasPages())
          <x-slot:pagination>
            {{ $incidents->links() }}
          </x-slot:pagination>
        @endif
      </x-ui.table>
    @endif
  </x-ui.card>
</div>
@endsection
