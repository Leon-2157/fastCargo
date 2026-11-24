<x-ui.card title="Inbound Candidate Roster" icon="clipboard" padding="p-0">
  @if($invitations->isEmpty())
    <div class="p-6">
      <x-ui.empty-state
        icon="clipboard"
        title="No operator applications"
        description="No operator applications currently pending."
      />
    </div>
  @else
    <x-ui.table card-mobile>
      <x-slot:head>
        <tr>
          <th>Applicant Name</th>
          <th>Email &amp; Phone</th>
          <th>Scope &amp; Assignment</th>
          <th>Origin / Proposed By</th>
          <th>Status</th>
          <th>Token Expiration</th>
          <th class="text-right">Actions</th>
        </tr>
      </x-slot:head>

      @foreach($invitations as $inv)
        @php
          $scopeBadge = ($inv->assigned_scope_level === 'COUNTRY_OPERATOR') ? 'COUNTRY_OPERATOR (ON)' : 'HUB_OPERATOR (PJH)';
        @endphp
        <tr>
          <td class="font-semibold text-ink-primary">{{ $inv->name }}</td>
          <td class="min-w-0">
            <div class="text-xs text-ink-primary">{{ $inv->email }}</div>
            <div class="font-mono text-xs text-ink-muted tabular-nums">{{ $inv->phone }}</div>
          </td>
          <td class="min-w-0">
            <x-ui.badge tone="indigo" size="xs">{{ $scopeBadge }}</x-ui.badge>
            <div class="mt-1 text-xs text-ink-muted">
              {{ app(\App\Modules\Shared\Services\CountryDirectoryService::class)->countryName($inv->assigned_country_code) ?: '—' }} &middot; {{ $inv->assignedHub?->id ?? $inv->hub_name }} ({{ $inv->city }})
            </div>
          </td>
          <td>
            @if($inv->proposedBy)
              <x-ui.badge tone="cyan" size="xs">ON Proposal</x-ui.badge>
              <div class="mt-1 text-xs text-ink-muted">{{ $inv->proposedBy->name }}</div>
            @else
              <span class="text-xs text-ink-muted">Public / Direct</span>
            @endif
          </td>
          <td>
            @if($inv->status === 'PENDING_REVIEW')
              <x-ui.badge tone="amber" size="xs" dot>PENDING REVIEW</x-ui.badge>
            @elseif($inv->status === 'INVITATION_SENT')
              @if($inv->isExpired())
                <x-ui.badge tone="slate" size="xs">EXPIRED</x-ui.badge>
              @else
                <x-ui.badge tone="emerald" size="xs" dot>INVITATION SENT</x-ui.badge>
              @endif
            @elseif($inv->status === 'REGISTERED')
              <x-ui.badge tone="cyan" size="xs" dot>REGISTERED</x-ui.badge>
            @elseif($inv->status === 'EXPIRED')
              <x-ui.badge tone="slate" size="xs">EXPIRED</x-ui.badge>
            @else
              <x-ui.badge tone="crimson" size="xs">{{ $inv->status }}</x-ui.badge>
            @endif
          </td>
          <td>
            @if($inv->invitation_token)
              @if($inv->expires_at)
                <div class="font-mono text-xs font-semibold tabular-nums {{ $inv->isExpired() ? 'text-[#FDA4AF]' : 'text-[#6EE7B7]' }}">
                  {{ $inv->isExpired() ? 'Expired:' : 'Expires:' }} {{ $inv->expires_at->format('d M Y') }}
                </div>
              @endif
              <div class="font-mono text-[11px] text-ink-muted truncate max-w-[140px]">
                {{ $inv->invitation_token }}
              </div>
            @else
              <span class="text-ink-muted">—</span>
            @endif
          </td>
          <td class="text-right">
            <div class="inline-flex flex-wrap items-center justify-end gap-1.5">
              <x-ui.button :href="route('admin.invitations.show', $inv->id)" variant="secondary" size="sm" aria-label="Review application for {{ $inv->name }}" title="Review Application">
                Review
              </x-ui.button>

              @if($inv->status === 'PENDING_REVIEW')
                <form method="POST" action="{{ route('admin.invitations.approve', $inv->id) }}">
                  @csrf
                  <x-ui.button type="submit" variant="emerald" size="sm" icon="check">
                    Approve
                  </x-ui.button>
                </form>
                <form method="POST" action="{{ route('admin.invitations.reject', $inv->id) }}">
                  @csrf
                  <x-ui.button type="submit" variant="danger" size="sm" icon="close" aria-label="Reject application for {{ $inv->name }}" title="Reject Application" />
                </form>
              @elseif(in_array($inv->status, ['INVITATION_SENT', 'EXPIRED'], true))
                <form method="POST" action="{{ route('admin.invitations.resend', $inv->id) }}">
                  @csrf
                  <x-ui.button type="submit" variant="primary" size="sm" title="Renew Token +7 Days">
                    Renew Token
                  </x-ui.button>
                </form>
              @endif
            </div>
          </td>
        </tr>
      @endforeach

      @if($invitations->hasPages())
        <x-slot:pagination>
          {{ $invitations->links() }}
        </x-slot:pagination>
      @endif
    </x-ui.table>
  @endif
</x-ui.card>
