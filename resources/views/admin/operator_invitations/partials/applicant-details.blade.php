<x-ui.card title="Applicant Details" icon="users">
  <x-slot:actions>
    <x-ui.badge :tone="$statusBadge['tone']" size="sm" dot>{{ $statusBadge['label'] }}</x-ui.badge>
  </x-slot:actions>

  <dl class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-sm">
    <div class="rounded-xl border border-border-subtle bg-surface-0/70 p-3">
      <dt class="text-xs text-ink-muted">Applicant Name</dt>
      <dd class="mt-0.5 font-semibold text-ink-primary">{{ $invitation->name }}</dd>
    </div>

    <div class="rounded-xl border border-border-subtle bg-surface-0/70 p-3">
      <dt class="text-xs text-ink-muted">Work Email</dt>
      <dd class="mt-0.5 font-medium text-ink-primary break-all">{{ $invitation->email }}</dd>
    </div>

    <div class="rounded-xl border border-border-subtle bg-surface-0/70 p-3">
      <dt class="text-xs text-ink-muted">WhatsApp Number</dt>
      <dd class="mt-0.5 font-mono text-xs text-ink-primary tabular-nums">{{ $invitation->phone }}</dd>
    </div>

    <div class="rounded-xl border border-border-subtle bg-surface-0/70 p-3">
      <dt class="text-xs text-ink-muted">Proposed Hub / Station</dt>
      <dd class="mt-0.5 text-ink-primary">{{ $invitation->hub_name ?: '—' }}</dd>
    </div>

    <div class="rounded-xl border border-border-subtle bg-surface-0/70 p-3">
      <dt class="text-xs text-ink-muted">City</dt>
      <dd class="mt-0.5 text-ink-primary">{{ $invitation->city ?: '—' }}</dd>
    </div>

    <div class="rounded-xl border border-border-subtle bg-surface-0/70 p-3">
      <dt class="text-xs text-ink-muted">Scope &amp; Country</dt>
      <dd class="mt-1 flex flex-wrap items-center gap-1.5">
        <x-ui.badge tone="indigo" size="xs">{{ $invitation->assigned_scope_level ?: 'HUB_OPERATOR' }}</x-ui.badge>
        <x-ui.badge tone="slate" size="xs" class="font-mono">
          {{ app(\App\Modules\Shared\Services\CountryDirectoryService::class)->countryName($invitation->assigned_country_code ?: $invitation->assignedHub?->country_code) ?: '—' }}
        </x-ui.badge>
      </dd>
    </div>

    <div class="rounded-xl border border-border-subtle bg-surface-0/70 p-3 sm:col-span-2">
      <dt class="text-xs text-ink-muted">Assigned Hub</dt>
      <dd class="mt-0.5 text-ink-primary">
        @if($invitation->assigned_scope_level === 'COUNTRY_OPERATOR')
          <span class="text-ink-muted">Country-wide authority (no single hub lock)</span>
        @elseif($invitation->assignedHub)
          <span class="font-mono text-cyan-glow">{{ $invitation->assignedHub->id }}</span> — {{ $invitation->assignedHub->name }} ({{ app(\App\Modules\Shared\Services\CountryDirectoryService::class)->countryName($invitation->assignedHub->country_code) }})
        @elseif($invitation->assigned_hub_id)
          <span class="font-mono text-cyan-glow">{{ $invitation->assigned_hub_id }}</span>
        @else
          <span class="text-ink-muted">Default hub (IDJKT) unless assigned in Governance Decision</span>
        @endif
      </dd>
    </div>

    <div class="rounded-xl border border-border-subtle bg-surface-0/70 p-3">
      <dt class="text-xs text-ink-muted">Proposed By</dt>
      <dd class="mt-0.5 text-xs text-ink-primary">
        @if($invitation->proposedBy)
          {{ $invitation->proposedBy->name }} ({{ $invitation->proposedBy->email }})
        @else
          <span class="text-ink-muted">Direct Admin / Public Applicant</span>
        @endif
      </dd>
    </div>

    <div class="rounded-xl border border-border-subtle bg-surface-0/70 p-3">
      <dt class="text-xs text-ink-muted">Assigned Role Tier</dt>
      <dd class="mt-1">
        <x-ui.badge tone="cyan" size="xs">{{ $invitation->assigned_role_tier ?: 'OPERATOR_DOMESTIC' }}</x-ui.badge>
      </dd>
    </div>

    <div class="rounded-xl border border-border-subtle bg-surface-0/70 p-3">
      <dt class="text-xs text-ink-muted">Submitted At</dt>
      <dd class="mt-0.5 font-mono text-xs text-ink-secondary tabular-nums">
        {{ $invitation->created_at?->format('d M Y H:i') ?? '—' }}
      </dd>
    </div>

    <div class="rounded-xl border border-border-subtle bg-surface-0/70 p-3">
      <dt class="text-xs text-ink-muted">Last Reviewed By</dt>
      <dd class="mt-0.5 text-xs text-ink-primary">{{ $invitation->invitedByAdmin?->name ?? '—' }}</dd>
    </div>
  </dl>

  @if($invitation->rejection_reason)
    <div class="mt-4">
      <x-ui.alert type="danger" title="Rejection Reason" :dismissible="false">
        {{ $invitation->rejection_reason }}
      </x-ui.alert>
    </div>
  @endif

  @if($registrationLink)
    <div class="mt-5 pt-4 border-t border-border-subtle space-y-2">
      <h4 class="font-display text-sm font-semibold text-ink-primary">Active Onboarding Credential</h4>
      <div class="rounded-xl border border-border-hairline bg-surface-0/80 p-3.5 space-y-2">
        <div class="font-mono text-xs font-semibold tabular-nums {{ $invitation->isExpired() ? 'text-[#FDA4AF]' : 'text-[#6EE7B7]' }}">
          {{ $invitation->isExpired() ? 'Expired at:' : 'Expires at:' }}
          {{ $invitation->expires_at?->format('d M Y H:i') ?? 'No expiry recorded' }}
        </div>
        <x-ui.button id="onboarding-link-preview" :href="$registrationLink" variant="secondary" size="sm">
          Open Registration Link
        </x-ui.button>
      </div>
    </div>
  @endif
</x-ui.card>
