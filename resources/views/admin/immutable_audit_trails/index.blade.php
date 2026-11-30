@extends('layouts.dashboard')

@section('title', __('Immutable Governance Audit Trail'))
@section('admin-viewport-lock', '1')

@section('content')
@inject('timezones', 'App\Modules\Shared\Services\UserTimezoneService')
<div class="w-full min-w-0 flex flex-col gap-3 lg:flex-1 lg:min-h-0">
  <span class="sr-only">{{ __('Immutable Governance Audit Trail') }}</span>

  <section class="adm-table-shell lg:flex-1 lg:min-h-0" aria-label="{{ __('System Transaction & Action Ledger') }}">
    <header class="shrink-0 px-3.5 sm:px-4 py-2.5 border-b border-slate-400/15 bg-[#09101E] flex flex-col xl:flex-row xl:items-center xl:justify-between gap-2.5 min-w-0">
      <div class="flex flex-wrap items-center gap-2 min-w-0">
        <span class="inline-flex items-center gap-2 rounded-full border border-emerald-glow/35 bg-emerald-glow/10 px-3 py-1.5 text-xs font-semibold text-[#6EE7B7] whitespace-nowrap">
          <span class="h-2 w-2 rounded-full bg-emerald-glow shrink-0" aria-hidden="true"></span>
          <span>{{ __('Append-Only Immutability Active') }}</span>
          <span class="inline-flex items-center justify-center rounded-full bg-emerald-glow/20 px-1.5 py-0.5 font-mono text-[11px] tabular-nums leading-none text-[#ECFDF5]">{{ number_format($trails->total()) }}</span>
        </span>
      </div>

      <form method="GET" action="{{ route('admin.audit.index') }}" class="flex flex-wrap sm:flex-nowrap items-center gap-2 min-w-0">
        <label for="auditSearchInput" class="sr-only">{{ __('Search audit trail') }}</label>
        <input
          id="auditSearchInput"
          type="text"
          name="search"
          class="fc-input min-h-[44px] sm:min-h-[36px] w-full sm:w-52 text-xs"
          placeholder="{{ __('Actor, action, target, or IP...') }}"
          value="{{ request('search') }}"
        >

        <label for="auditActionSelect" class="sr-only">{{ __('Filter by audit action') }}</label>
        <select
          id="auditActionSelect"
          name="action"
          class="fc-select min-h-[44px] sm:min-h-[36px] w-full sm:w-auto sm:min-w-[180px] text-xs"
          aria-label="{{ __('Filter by audit action') }}"
        >
          <option value="ALL">{{ __('All Action Codes') }}</option>
          @foreach($availableActions ?? [] as $act)
            <option value="{{ $act }}" @selected(request('action') === $act)>{{ $act }}</option>
          @endforeach
        </select>

        <x-ui.button type="submit" variant="primary" size="sm" icon="search" class="sm:min-h-[36px]">{{ __('Filter') }}</x-ui.button>
        @if(request('search') || (request('action') && request('action') !== 'ALL'))
          <x-ui.button :href="route('admin.audit.index')" variant="secondary" size="sm" class="sm:min-h-[36px]">{{ __('Reset') }}</x-ui.button>
        @endif
      </form>
    </header>

    @if($trails->isEmpty())
      <div class="flex-1 min-h-0 flex items-center justify-center p-6">
        <x-ui.empty-state
          icon="shield"
          :title="__('No audit trail records')"
          :description="__('No audit trail records match the current filter criteria.')"
        />
      </div>
    @else
      <div class="lg:flex-1 lg:min-h-0 overflow-x-auto lg:overflow-y-auto adm-thin-scroll">
        <table class="cockpit-table-card w-full text-left text-xs text-slate-300 [&_th]:px-3 [&_td]:px-3">
          <thead class="lg:sticky lg:top-0 lg:z-10">
            <tr>
              <th>{{ __('Log ID') }}</th>
              <th>{{ __('Actor Identity') }}</th>
              <th>{{ __('Action Code') }}</th>
              <th>{{ __('Target Resource') }}</th>
              <th>{{ __('State Diff (Before / After)') }}</th>
              <th>{{ __('Client IP Address') }}</th>
              <th>{{ __('Logged At') }}</th>
            </tr>
          </thead>
          <tbody>
            @foreach($trails as $log)
              <tr>
                <td data-label="{{ __('Log ID') }}" class="font-mono text-xs font-semibold text-slate-400 tabular-nums whitespace-nowrap">
                  <span class="block sm:hidden font-sans text-[10px] font-semibold uppercase tracking-wider text-slate-400 mb-0.5">{{ __('Log ID') }}</span>
                  #{{ $log->id }}
                </td>
                <td data-label="{{ __('Actor Identity') }}" class="min-w-0 max-w-[200px]">
                  <span class="block sm:hidden text-[10px] font-semibold uppercase tracking-wider text-slate-400 mb-0.5">{{ __('Actor Identity') }}</span>
                  <div class="font-semibold text-slate-100 truncate">{{ $log->actor_name ?? __('System Automated') }}</div>
                  <div class="text-xs text-slate-400 truncate">{{ $log->actor_email ?? 'system.internal' }}</div>
                </td>
                <td data-label="{{ __('Action Code') }}">
                  <span class="block sm:hidden text-[10px] font-semibold uppercase tracking-wider text-slate-400 mb-0.5">{{ __('Action Code') }}</span>
                  <x-ui.badge tone="cyan" size="xs" class="font-mono">{{ $log->action }}</x-ui.badge>
                </td>
                <td data-label="{{ __('Target Resource') }}">
                  <span class="block sm:hidden text-[10px] font-semibold uppercase tracking-wider text-slate-400 mb-0.5">{{ __('Target Resource') }}</span>
                  <x-ui.badge tone="slate" size="xs" class="font-mono">
                    {{ $log->target_type ?? 'GLOBAL' }}: {{ Str::limit((string) ($log->target_id ?? 'ALL'), 18) }}
                  </x-ui.badge>
                </td>
                <td data-label="{{ __('State Diff (Before / After)') }}">
                  <span class="block sm:hidden text-[10px] font-semibold uppercase tracking-wider text-slate-400 mb-0.5">{{ __('State Diff (Before / After)') }}</span>
                  @php
                    $before = is_string($log->before) ? json_decode($log->before, true) : $log->before;
                    $after = is_string($log->after) ? json_decode($log->after, true) : $log->after;
                    $jsonFlags = JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE;
                  @endphp
                  @if (filled($before) || filled($after))
                    <x-ui.button
                      type="button"
                      variant="secondary"
                      size="sm"
                      class="sm:min-h-[34px]"
                      data-audit-inspect
                      data-fc-toggle="modal"
                      data-fc-target="#auditDiffModal"
                      data-audit-action="{{ $log->action }}"
                      data-audit-actor="{{ $log->actor_name ?? __('System Automated') }} ({{ $log->actor_email ?? 'system.internal' }})"
                      data-audit-ip="{{ $log->ip_address ?? '127.0.0.1' }}"
                      data-audit-time="{{ $timezones->format($log->created_at, format: 'd M Y, H:i:s T') }}"
                      data-audit-before="{{ json_encode($before, $jsonFlags) }}"
                      data-audit-after="{{ json_encode($after, $jsonFlags) }}"
                    >
                      {{ __('Inspect Diff') }}
                    </x-ui.button>
                  @else
                    <span class="text-slate-400">-</span>
                  @endif
                </td>
                <td data-label="{{ __('Client IP Address') }}" class="font-mono text-xs text-cyan-glow tabular-nums whitespace-nowrap">
                  <span class="block sm:hidden font-sans text-[10px] font-semibold uppercase tracking-wider text-slate-400 mb-0.5">{{ __('Client IP Address') }}</span>
                  {{ $log->ip_address ?? '127.0.0.1' }}
                </td>
                <td data-label="{{ __('Logged At') }}" class="font-mono text-xs text-slate-400 tabular-nums whitespace-nowrap">
                  <span class="block sm:hidden font-sans text-[10px] font-semibold uppercase tracking-wider text-slate-400 mb-0.5">{{ __('Logged At') }}</span>
                  {{ $timezones->format($log->created_at, format: 'd M Y, H:i:s T') }}
                </td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>

      @if($trails->hasPages())
        <footer class="shrink-0 px-4 py-2.5 lg:pr-[225px] border-t border-slate-400/15 bg-[#09101E]">
          {{ $trails->links() }}
        </footer>
      @endif
    @endif
  </section>
</div>

<x-ui.modal id="auditDiffModal" :title="__('Audit State Diff Inspector')" :subtitle="__('Immutable before → after payload & source telemetry')" size="lg">
  <div class="space-y-4 text-xs">
    <div class="fc-surface-elevated p-3 grid grid-cols-1 sm:grid-cols-3 gap-2 font-mono">
      <div><span class="text-ink-muted">{{ __('Action:') }}</span> <span id="adModalAction" class="text-cyan-glow font-semibold">-</span></div>
      <div><span class="text-ink-muted">{{ __('IP:') }}</span> <span id="adModalIp" class="text-ink-primary">-</span></div>
      <div><span class="text-ink-muted">{{ __('Time:') }}</span> <span id="adModalTime" class="text-ink-secondary">-</span></div>
      <div class="sm:col-span-3"><span class="text-ink-muted">{{ __('Actor:') }}</span> <span id="adModalActor" class="text-ink-primary">-</span></div>
    </div>
    <div class="grid grid-cols-1 md:grid-cols-2 gap-3 font-mono text-[11px]">
      <div class="rounded-xl border border-crimson-glow/30 bg-surface-0/90 p-3 min-w-0">
        <div class="font-semibold text-[#FDA4AF] mb-1.5">{{ __('Before State') }}</div>
        <pre id="adModalBefore" class="max-h-[48vh] overflow-y-auto adm-thin-scroll whitespace-pre-wrap break-words text-ink-muted">-</pre>
      </div>
      <div class="rounded-xl border border-emerald-glow/30 bg-surface-0/90 p-3 min-w-0">
        <div class="font-semibold text-[#6EE7B7] mb-1.5">{{ __('After State') }}</div>
        <pre id="adModalAfter" class="max-h-[48vh] overflow-y-auto adm-thin-scroll whitespace-pre-wrap break-words text-ink-primary">-</pre>
      </div>
    </div>
  </div>
</x-ui.modal>
@endsection

@push('scripts')
<script>
  document.addEventListener('click', function (ev) {
    const btn = ev.target.closest('[data-audit-inspect]');
    if (!btn) return;
    document.getElementById('adModalAction').textContent = btn.dataset.auditAction || '-';
    document.getElementById('adModalActor').textContent = btn.dataset.auditActor || '-';
    document.getElementById('adModalIp').textContent = btn.dataset.auditIp || '-';
    document.getElementById('adModalTime').textContent = btn.dataset.auditTime || '-';
    document.getElementById('adModalBefore').textContent = btn.dataset.auditBefore || 'null';
    document.getElementById('adModalAfter').textContent = btn.dataset.auditAfter || 'null';
  });
</script>
@endpush
