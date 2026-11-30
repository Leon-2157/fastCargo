@extends('layouts.dashboard')

@section('title', __('Operator Incident Review'))
@section('admin-viewport-lock', '1')

@section('content')
@inject('fx', 'App\Modules\Shared\Services\ExchangeRateService')
@php
  $activeCurrency = $fx->activeCurrency();
  $fmt = fn (float $amount): string => $fx->convertFromIdr($amount, $activeCurrency)['formatted'];
  $activeStatus = request('status');
  $totalCount = isset($stats)
    ? (int) (($stats['pending'] ?? 0) + ($stats['approved'] ?? 0) + ($stats['rejected'] ?? 0))
    : $incidents->total();
  $isAllActive = !$activeStatus || $activeStatus === 'ALL';
  $isPendingActive = in_array($activeStatus, ['PENDING', 'PENDING_REVIEW'], true);
  $isApprovedActive = in_array($activeStatus, ['APPROVED_ANY', 'APPROVED_BY_ADMIN', 'APPROVED_REFUND', 'APPROVED_PARTIAL_DEMURRAGE'], true);
  $isRejectedActive = $activeStatus === 'REJECTED';
@endphp

<div class="w-full min-w-0 flex flex-col gap-3 lg:flex-1 lg:min-h-0">
  <span class="sr-only">{{ __('Operator Incident & Escalation Review') }}</span>

  <section class="adm-table-shell lg:flex-1 lg:min-h-0" aria-label="{{ __('Master Field Incident Queue') }}">
    <header class="shrink-0 px-3.5 sm:px-4 py-2.5 border-b border-slate-400/15 bg-[#09101E] flex flex-col xl:flex-row xl:items-center xl:justify-between gap-2.5 min-w-0">
      <div class="flex flex-wrap items-center gap-1.5 min-w-0" role="group" aria-label="{{ __('Incident status filter') }}">
        <a
          href="{{ route('admin.incidents.index', ['search' => request('search')]) }}"
          class="adm-tab-pill min-h-[44px] sm:min-h-[34px] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow {{ $isAllActive ? 'is-active' : '' }}"
          @if($isAllActive) aria-current="page" @endif
        >
          <span>{{ __('All') }}</span>
          <span class="inline-flex items-center justify-center rounded-full px-1.5 py-0.5 font-mono text-[11px] tabular-nums leading-none {{ $isAllActive ? 'bg-cyan-glow/20 text-[#F8FAFC]' : 'bg-slate-400/15 text-slate-300' }}">{{ number_format($totalCount) }}</span>
        </a>
        <a
          href="{{ route('admin.incidents.index', ['status' => 'PENDING', 'search' => request('search')]) }}"
          class="adm-tab-pill min-h-[44px] sm:min-h-[34px] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow {{ $isPendingActive ? 'is-active' : '' }}"
          @if($isPendingActive) aria-current="page" @endif
        >
          <span>{{ __('Pending') }}</span>
          <span class="inline-flex items-center justify-center rounded-full px-1.5 py-0.5 font-mono text-[11px] tabular-nums leading-none {{ $isPendingActive ? 'bg-cyan-glow/20 text-[#F8FAFC]' : 'bg-slate-400/15 text-slate-300' }}">{{ number_format($stats['pending'] ?? 0) }}</span>
        </a>
        <a
          href="{{ route('admin.incidents.index', ['status' => 'APPROVED_ANY', 'search' => request('search')]) }}"
          class="adm-tab-pill min-h-[44px] sm:min-h-[34px] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow {{ $isApprovedActive ? 'is-active' : '' }}"
          @if($isApprovedActive) aria-current="page" @endif
        >
          <span>{{ __('Approved') }}</span>
          <span class="inline-flex items-center justify-center rounded-full px-1.5 py-0.5 font-mono text-[11px] tabular-nums leading-none {{ $isApprovedActive ? 'bg-cyan-glow/20 text-[#F8FAFC]' : 'bg-slate-400/15 text-slate-300' }}">{{ number_format($stats['approved'] ?? 0) }}</span>
        </a>
        <a
          href="{{ route('admin.incidents.index', ['status' => 'REJECTED', 'search' => request('search')]) }}"
          class="adm-tab-pill min-h-[44px] sm:min-h-[34px] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow {{ $isRejectedActive ? 'is-active' : '' }}"
          @if($isRejectedActive) aria-current="page" @endif
        >
          <span>{{ __('Rejected') }}</span>
          <span class="inline-flex items-center justify-center rounded-full px-1.5 py-0.5 font-mono text-[11px] tabular-nums leading-none {{ $isRejectedActive ? 'bg-cyan-glow/20 text-[#F8FAFC]' : 'bg-slate-400/15 text-slate-300' }}">{{ number_format($stats['rejected'] ?? 0) }}</span>
        </a>
      </div>

      <form method="GET" action="{{ route('admin.incidents.index') }}" class="flex flex-wrap sm:flex-nowrap items-center gap-2 min-w-0">
        @if($activeStatus)
          <input type="hidden" name="status" value="{{ $activeStatus }}">
        @endif
        <label for="incidentSearchInput" class="sr-only">{{ __('Search incidents') }}</label>
        <input
          id="incidentSearchInput"
          type="text"
          name="search"
          class="fc-input min-h-[44px] sm:min-h-[36px] w-full sm:w-56 text-xs"
          placeholder="{{ __('Ticket #, category, or resi...') }}"
          value="{{ request('search') }}"
        >
        <x-ui.button type="submit" variant="primary" size="sm" icon="search" class="sm:min-h-[36px]">{{ __('Filter') }}</x-ui.button>
        @if(request('search'))
          <x-ui.button
            :href="route('admin.incidents.index', ['status' => $activeStatus])"
            variant="secondary"
            size="sm"
            icon="close"
            class="sm:min-h-[36px] sm:min-w-[36px]"
            :aria-label="__('Clear incident search')"
          />
        @endif
      </form>
    </header>

    @if($incidents->isEmpty())
      <div class="flex-1 min-h-0 flex items-center justify-center p-6">
        <x-ui.empty-state
          icon="shield"
          :title="__('No field incident escalations')"
          :description="__('No field incident escalations match the current filter criteria.')"
        />
      </div>
    @else
      <div class="lg:flex-1 lg:min-h-0 overflow-x-auto lg:overflow-y-auto adm-thin-scroll">
        <table class="cockpit-table-card w-full text-left text-xs text-slate-300 [&_th]:px-3 [&_td]:px-3">
          <thead class="lg:sticky lg:top-0 lg:z-10">
            <tr>
              <th>{{ __('Ticket #') }} &middot; {{ __('Waybill') }}</th>
              <th>{{ __('Category') }}</th>
              <th>{{ __('Requested Cost') }}</th>
              <th>{{ __('Reporting Officer') }}</th>
              <th>{{ __('Notes / Rationale') }}</th>
              <th>{{ __('Status') }}</th>
              <th class="text-right">{{ __('Governance Decision') }}</th>
            </tr>
          </thead>
          <tbody>
            @foreach($incidents as $inc)
              @php
                $incBadge = match(true) {
                  $inc->approval_status === 'APPROVED_REFUND' => ['tone' => 'cyan', 'label' => __('REFUND APPROVED')],
                  $inc->approval_status === 'APPROVED_PARTIAL_DEMURRAGE' => ['tone' => 'indigo', 'label' => __('PARTIAL DEMURRAGE')],
                  $inc->approval_status === 'APPROVED_BY_ADMIN' => ['tone' => 'emerald', 'label' => __('APPROVED')],
                  in_array($inc->approval_status, ['PENDING', 'PENDING_REVIEW'], true) => ['tone' => 'amber', 'label' => __('PENDING REVIEW')],
                  default => ['tone' => 'crimson', 'label' => __('REJECTED')],
                };
              @endphp
              <tr>
                <td data-label="{{ __('Ticket #') }} &middot; {{ __('Waybill') }}" class="min-w-0">
                  <span class="block sm:hidden text-[10px] font-semibold uppercase tracking-wider text-slate-400 mb-0.5">{{ __('Ticket #') }} &middot; {{ __('Waybill') }}</span>
                  <a href="{{ route('admin.incidents.show', $inc->id) }}" class="inline-flex min-h-[44px] sm:min-h-0 items-center font-mono font-bold text-cyan-glow hover:underline tabular-nums whitespace-nowrap">
                    {{ $inc->incident_ticket_no }}
                  </a>
                  <div class="mt-0.5">
                    @if($inc->cargoBooking?->tracking_number)
                      <x-ui.badge tone="slate" size="xs" class="font-mono">
                        {{ $inc->cargoBooking->tracking_number }}
                      </x-ui.badge>
                    @else
                      <span class="font-mono text-[11px] text-slate-400">-</span>
                    @endif
                  </div>
                </td>
                <td data-label="{{ __('Category') }}">
                  <span class="block sm:hidden text-[10px] font-semibold uppercase tracking-wider text-slate-400 mb-0.5">{{ __('Category') }}</span>
                  <x-ui.badge tone="crimson" size="xs">{{ __(str_replace('_', ' ', (string) $inc->incident_type)) }}</x-ui.badge>
                </td>
                <td data-label="{{ __('Requested Cost') }}" class="font-mono font-semibold text-slate-100 tabular-nums whitespace-nowrap">
                  <span class="block sm:hidden font-sans text-[10px] font-semibold uppercase tracking-wider text-slate-400 mb-0.5">{{ __('Requested Cost') }}</span>
                  @if($inc->requested_amount > 0)
                    {{ $fmt((float) $inc->requested_amount) }}
                  @else
                    <span class="text-slate-400">-</span>
                  @endif
                </td>
                <td data-label="{{ __('Reporting Officer') }}" class="text-xs text-slate-300 max-w-[130px]">
                  <span class="block sm:hidden text-[10px] font-semibold uppercase tracking-wider text-slate-400 mb-0.5">{{ __('Reporting Officer') }}</span>
                  <span class="block truncate">{{ $inc->reported_by_role === 'CUSTOMER' ? ($inc->cargoBooking?->shipper?->name ?? __('Customer')) : ($inc->reporter?->user?->name ?? __('Terminal Officer')) }}</span>
                </td>
                <td data-label="{{ __('Notes / Rationale') }}" class="text-xs text-slate-300 max-w-[180px]">
                  <span class="block sm:hidden text-[10px] font-semibold uppercase tracking-wider text-slate-400 mb-0.5">{{ __('Notes / Rationale') }}</span>
                  <span class="block truncate" title="{{ $inc->admin_notes }}">{{ $inc->admin_notes ?: __('No notes') }}</span>
                </td>
                <td data-label="{{ __('Status') }}">
                  <span class="block sm:hidden text-[10px] font-semibold uppercase tracking-wider text-slate-400 mb-0.5">{{ __('Status') }}</span>
                  <x-ui.badge :tone="$incBadge['tone']" size="xs" dot>{{ $incBadge['label'] }}</x-ui.badge>
                </td>
                <td data-label="{{ __('Governance Decision') }}" class="text-right">
                  <div class="inline-flex flex-wrap items-center justify-start sm:justify-end gap-1.5">
                    <x-ui.button :href="route('admin.incidents.show', $inc->id)" variant="secondary" size="sm" class="sm:min-h-[34px]">
                      {{ __('Inspect') }}
                    </x-ui.button>

                    @if(in_array($inc->approval_status, ['PENDING', 'PENDING_REVIEW'], true))
                      <form
                        method="POST"
                        action="{{ route('admin.incidents.approve', $inc->id) }}"
                        onsubmit="return confirm({{ json_encode(__('Approve incident :ticket?', ['ticket' => $inc->incident_ticket_no])) }});"
                      >
                        @csrf
                        <x-ui.button type="submit" variant="emerald" size="sm" icon="check" class="sm:min-h-[34px]" :aria-label="__('Approve incident :ticket', ['ticket' => $inc->incident_ticket_no])">
                          {{ __('Approve') }}
                        </x-ui.button>
                      </form>
                      <form
                        method="POST"
                        action="{{ route('admin.incidents.reject', $inc->id) }}"
                        onsubmit="return confirm({{ json_encode(__('Reject incident :ticket? Any active hold will be evaluated for release.', ['ticket' => $inc->incident_ticket_no])) }});"
                      >
                        @csrf
                        <x-ui.button type="submit" variant="danger" size="sm" icon="close" class="sm:min-h-[34px] sm:min-w-[34px]" :aria-label="__('Reject incident :ticket', ['ticket' => $inc->incident_ticket_no])" />
                      </form>
                    @else
                      <span class="text-xs text-slate-400">{{ __('Adjudicated') }}</span>
                    @endif
                  </div>
                </td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>

      @if($incidents->hasPages())
        <footer class="shrink-0 px-4 py-2.5 lg:pr-[225px] border-t border-slate-400/15 bg-[#09101E]">
          {{ $incidents->links() }}
        </footer>
      @endif
    @endif
  </section>
</div>
@endsection
