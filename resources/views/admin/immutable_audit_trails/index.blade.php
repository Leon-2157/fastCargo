@extends('layouts.dashboard')

@section('title', 'Immutable Governance Audit Trail')

@section('content')
<div class="space-y-5 min-w-0">
  <x-layout.page-header
    title="Immutable Governance Audit Trail"
    subtitle="Cryptographically verifiable, non-repudiable audit logs across all financial, operational and security events."
    badge="Append-Only Immutability Active"
    badge-tone="emerald"
  />

  <x-ui.card title="System Transaction &amp; Action Ledger" icon="shield" padding="p-4 sm:p-5">
    <x-slot:actions>
      <form method="GET" action="{{ route('admin.audit.index') }}" class="flex flex-wrap items-center gap-2">
        <label for="auditSearchInput" class="sr-only">Search audit trail</label>
        <input
          id="auditSearchInput"
          type="text"
          name="search"
          class="fc-input min-h-[44px] w-48 sm:w-60 text-xs"
          placeholder="Actor, action, target, or IP..."
          value="{{ request('search') }}"
        >

        <label for="auditActionSelect" class="sr-only">Filter by audit action</label>
        <select
          id="auditActionSelect"
          name="action"
          class="fc-select min-h-[44px] w-auto min-w-[180px] text-xs"
          aria-label="Filter by audit action"
        >
          <option value="ALL">All Action Codes</option>
          @foreach($availableActions ?? [] as $act)
            <option value="{{ $act }}" @selected(request('action') === $act)>{{ $act }}</option>
          @endforeach
        </select>

        <x-ui.button type="submit" variant="primary" size="sm" icon="search">Filter</x-ui.button>
        @if(request('search') || (request('action') && request('action') !== 'ALL'))
          <x-ui.button :href="route('admin.audit.index')" variant="secondary" size="sm">Reset</x-ui.button>
        @endif
      </form>
    </x-slot:actions>

    @if($trails->isEmpty())
      <x-ui.empty-state
        icon="shield"
        title="No audit trail records"
        description="No audit trail records match the current filter criteria."
      />
    @else
      <x-ui.table dense card-mobile>
        <x-slot:head>
          <tr>
            <th>Log ID</th>
            <th>Actor Identity</th>
            <th>Action Code</th>
            <th>Target Resource</th>
            <th>State Diff (Before / After)</th>
            <th>Client IP Address</th>
            <th>Logged At</th>
          </tr>
        </x-slot:head>

        @foreach($trails as $log)
          <tr>
            <td class="font-mono text-xs font-semibold text-ink-muted tabular-nums">#{{ $log->id }}</td>
            <td class="min-w-0">
              <div class="font-semibold text-ink-primary">{{ $log->actor_name ?? 'System Automated' }}</div>
              <div class="text-xs text-ink-muted">{{ $log->actor_email ?? 'system.internal' }}</div>
            </td>
            <td>
              <x-ui.badge tone="cyan" size="xs" class="font-mono">{{ $log->action }}</x-ui.badge>
            </td>
            <td>
              <x-ui.badge tone="slate" size="xs" class="font-mono">
                {{ $log->target_type ?? 'GLOBAL' }}: {{ Str::limit((string) ($log->target_id ?? 'ALL'), 18) }}
              </x-ui.badge>
            </td>
            <td>
              @if(!empty($log->before) || !empty($log->after))
                <x-ui.button
                  type="button"
                  variant="secondary"
                  size="sm"
                  data-fc-toggle="collapse"
                  data-fc-target="#auditDiff{{ $log->id }}"
                  aria-expanded="false"
                  aria-controls="auditDiff{{ $log->id }}"
                >
                  Inspect Diff
                </x-ui.button>

                <div class="collapse mt-2" id="auditDiff{{ $log->id }}">
                  <div class="rounded-xl border border-border-hairline bg-surface-0/90 p-3 font-mono text-[11px] max-w-[420px] whitespace-pre-wrap break-words space-y-2">
                    @if(!empty($log->before))
                      <div>
                        <div class="font-semibold text-[#FDA4AF] mb-0.5">Before:</div>
                        <div class="text-ink-muted">{{ is_string($log->before) ? $log->before : json_encode($log->before, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</div>
                      </div>
                    @endif
                    @if(!empty($log->after))
                      <div>
                        <div class="font-semibold text-[#6EE7B7] mb-0.5">After:</div>
                        <div class="text-ink-primary">{{ is_string($log->after) ? $log->after : json_encode($log->after, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) }}</div>
                      </div>
                    @endif
                  </div>
                </div>
              @else
                <span class="text-ink-muted">—</span>
              @endif
            </td>
            <td class="font-mono text-xs text-cyan-glow tabular-nums">{{ $log->ip_address ?? '127.0.0.1' }}</td>
            <td class="font-mono text-xs text-ink-muted tabular-nums whitespace-nowrap">
              {{ \Carbon\Carbon::parse($log->created_at)->format('d M Y, H:i:s T') }}
            </td>
          </tr>
        @endforeach

        @if($trails->hasPages())
          <x-slot:pagination>
            {{ $trails->links() }}
          </x-slot:pagination>
        @endif
      </x-ui.table>
    @endif
  </x-ui.card>
</div>
@endsection
