@extends('layouts.dashboard')

@section('title', 'User Identity & Governance — ' . $user->name)

@section('content')
@php
  $isSelf = (string) $user->id === (string) auth('admin')->id();
  $roleTone = match($user->user_type) {
    'ADMIN_USER' => 'crimson',
    'OPERATOR_USER' => 'amber',
    default => 'slate',
  };
@endphp

<div class="space-y-5 min-w-0">
  <x-layout.page-header
    title="User Identity &amp; Access Governance"
    :subtitle="'Inspect security posture, linked organizations, and immutable audit history for ' . $user->email . '.'"
    :badge="str_replace('_', ' ', $user->user_type)"
    :badge-tone="$roleTone"
  >
    <x-slot:breadcrumbs>
      <a href="{{ route('admin.users.index') }}" class="inline-flex min-h-[44px] sm:min-h-0 items-center hover:text-cyan-glow transition">User Directory</a>
      <span aria-hidden="true">/</span>
      <span class="text-ink-primary">{{ $user->name }}</span>
    </x-slot:breadcrumbs>

    <x-slot:actions>
      <x-ui.button :href="route('admin.users.index')" variant="secondary" size="sm">
        Back to User Directory
      </x-ui.button>
    </x-slot:actions>
  </x-layout.page-header>

  <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start min-w-0">
    <div class="lg:col-span-5 space-y-5 min-w-0">
      <x-ui.card title="Identity Profile" icon="users">
        <x-slot:actions>
          <x-ui.badge :tone="$roleTone" size="xs">{{ str_replace('_', ' ', $user->user_type) }}</x-ui.badge>
        </x-slot:actions>

        <dl class="space-y-3 text-sm">
          <div class="rounded-xl border border-border-subtle bg-surface-0/70 p-3">
            <dt class="text-xs text-ink-muted">Full Name</dt>
            <dd class="mt-0.5 flex flex-wrap items-center gap-2 font-semibold text-ink-primary">
              <span>{{ $user->name }}</span>
              @if($isSelf)
                <x-ui.badge tone="cyan" size="xs">Current Session</x-ui.badge>
              @endif
            </dd>
          </div>

          <div class="rounded-xl border border-border-subtle bg-surface-0/70 p-3">
            <dt class="text-xs text-ink-muted">Email Address</dt>
            <dd class="mt-0.5 font-medium text-ink-primary break-all">{{ $user->email }}</dd>
          </div>

          <div class="rounded-xl border border-border-subtle bg-surface-0/70 p-3">
            <dt class="text-xs text-ink-muted">Phone / WhatsApp</dt>
            <dd class="mt-0.5 font-mono text-xs text-ink-primary tabular-nums">{{ $user->phone ?: 'Not provided' }}</dd>
          </div>

          <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div class="rounded-xl border border-border-subtle bg-surface-0/70 p-3">
              <dt class="text-xs text-ink-muted">Account Status</dt>
              <dd class="mt-1">
                <x-ui.badge :status="$user->status" size="xs" dot>{{ $user->status }}</x-ui.badge>
              </dd>
            </div>
            <div class="rounded-xl border border-border-subtle bg-surface-0/70 p-3">
              <dt class="text-xs text-ink-muted">2FA Authenticator</dt>
              <dd class="mt-1">
                @if($user->hasTwoFactorEnabled())
                  <x-ui.badge tone="cyan" size="xs" dot>ENABLED</x-ui.badge>
                @else
                  <x-ui.badge tone="slate" size="xs">NOT CONFIGURED</x-ui.badge>
                @endif
              </dd>
            </div>
          </div>

          <div class="rounded-xl border border-border-subtle bg-surface-0/70 p-3">
            <dt class="text-xs text-ink-muted">Registered On</dt>
            <dd class="mt-0.5 font-mono text-xs text-ink-secondary tabular-nums">
              {{ $user->created_at?->format('d M Y, H:i') ?? '—' }}
            </dd>
          </div>
        </dl>
      </x-ui.card>

      <x-ui.card title="Security &amp; Access Controls" icon="shield">
        <div class="space-y-4">
          @if($isSelf)
            <x-ui.alert type="info" :dismissible="false">
              Self-suspension and blacklisting are disabled for your own active administrator session.
            </x-ui.alert>
          @else
            <div class="flex flex-wrap gap-2">
              @if($user->status === 'ACTIVE')
                <form
                  method="POST"
                  action="{{ route('admin.users.suspend', $user->id) }}"
                  onsubmit="return confirm('Suspend account access for {{ $user->email }}?');"
                >
                  @csrf
                  <x-ui.button type="submit" variant="amber" size="sm">
                    Suspend Account
                  </x-ui.button>
                </form>
              @else
                <form method="POST" action="{{ route('admin.users.restore', $user->id) }}">
                  @csrf
                  <x-ui.button type="submit" variant="emerald" size="sm">
                    Restore to Active
                  </x-ui.button>
                </form>
              @endif

              @if($user->status !== 'BLACKLISTED')
                <form
                  method="POST"
                  action="{{ route('admin.users.block', $user->id) }}"
                  onsubmit="return confirm('Permanently blacklist {{ $user->email }}?');"
                >
                  @csrf
                  <x-ui.button type="submit" variant="danger" size="sm">
                    Blacklist Account
                  </x-ui.button>
                </form>
              @endif
            </div>
          @endif

          @if($user->hasTwoFactorEnabled())
            <div class="pt-3 border-t border-border-subtle">
              <form
                method="POST"
                action="{{ route('admin.users.reset-2fa', $user->id) }}"
                onsubmit="return confirm('Reset Two-Factor Authentication for {{ $user->email }}?');"
              >
                @csrf
                <x-ui.button type="submit" variant="secondary" size="sm" icon="shield" class="w-full">
                  Reset 2FA Authenticator Secret
                </x-ui.button>
              </form>
            </div>
          @endif
        </div>
      </x-ui.card>
    </div>

    <div class="lg:col-span-7 space-y-5 min-w-0">
      @if($user->operatorProfile)
        <x-ui.card title="Operator Terminal Assignment" icon="ship">
          <dl class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-sm">
            <div class="rounded-xl border border-border-subtle bg-surface-0/70 p-3">
              <dt class="text-xs text-ink-muted">Employee Badge ID</dt>
              <dd class="mt-1 font-mono font-semibold text-cyan-glow tabular-nums">
                {{ $user->operatorProfile->employee_id ?? 'N/A' }}
              </dd>
            </div>
            <div class="rounded-xl border border-border-subtle bg-surface-0/70 p-3">
              <dt class="text-xs text-ink-muted">Assigned Hub</dt>
              <dd class="mt-1 font-semibold text-ink-primary">
                {{ $user->operatorProfile->hub?->name ?? $user->operatorProfile->assigned_hub_id ?? 'Unassigned' }}
              </dd>
            </div>
          </dl>
        </x-ui.card>
      @endif

      <x-ui.card title="Recent Security &amp; Governance Logs" icon="radar" padding="p-0">
        <x-slot:actions>
          <x-ui.button :href="route('admin.audit.index', ['search' => $user->email])" variant="ghost" size="sm">
            View All
          </x-ui.button>
        </x-slot:actions>

        <x-ui.table dense card-mobile>
          <x-slot:head>
            <tr>
              <th>Action</th>
              <th>Target</th>
              <th>IP Address</th>
              <th>Timestamp</th>
            </tr>
          </x-slot:head>

          @forelse($auditTrails as $log)
            <tr>
              <td>
                <x-ui.badge tone="cyan" size="xs" class="font-mono">{{ $log->action }}</x-ui.badge>
              </td>
              <td class="font-mono text-xs text-ink-secondary">
                {{ $log->target_type }}:{{ Str::limit((string) $log->target_id, 14) }}
              </td>
              <td class="font-mono text-xs text-cyan-glow tabular-nums">
                {{ $log->ip_address ?? '127.0.0.1' }}
              </td>
              <td class="font-mono text-xs text-ink-muted tabular-nums">
                {{ \Carbon\Carbon::parse($log->created_at)->format('d M Y, H:i:s') }}
              </td>
            </tr>
          @empty
            <tr>
              <td colspan="4" class="py-6">
                <x-ui.empty-state
                  icon="shield"
                  title="No audit events recorded"
                  description="No recent audit events recorded for this user."
                />
              </td>
            </tr>
          @endforelse
        </x-ui.table>
      </x-ui.card>
    </div>
  </div>
</div>
@endsection
