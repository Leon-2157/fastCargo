@props(['role'])

@php
    $current = session()->getId();
    $handler = clone session()->getHandler();
    $sessions = \Illuminate\Support\Facades\DB::table('user_active_sessions')
        ->where('user_id', auth($role)->id())
        ->where('last_active_at', '>=', now()->subMinutes((int) config('session.lifetime')))
        ->orderByDesc('last_active_at')->get()
        ->filter(fn ($device) => $device->id === $current || $handler->read($device->id) !== '');
@endphp

<div class="space-y-4">
  <x-ui.card title="Active Sessions" icon="shield">
    @if (session('sessions_updated'))
      <x-ui.alert type="success">{{ session('sessions_updated') }}</x-ui.alert>
    @endif
    @if ($errors->has('password') || $errors->has('code'))
      <x-ui.alert type="danger">{{ $errors->first('password') ?: $errors->first('code') }}</x-ui.alert>
    @endif
    <x-ui.table card-mobile>
      <x-slot:head><tr><th>Device</th><th>IP Address</th><th>Last Active</th></tr></x-slot:head>
      @forelse ($sessions as $session)
        <tr>
          <td class="break-all">
            {{ $session->user_agent ?: 'Unknown device' }}
            @if ($session->id === $current)
              <x-ui.badge tone="cyan" size="xs">Current Device</x-ui.badge>
            @endif
          </td>
          <td class="font-mono">{{ $session->ip_address ?? '—' }}</td>
          <td>{{ \Illuminate\Support\Carbon::parse($session->last_active_at)->diffForHumans() }}</td>
        </tr>
      @empty
        <tr><td colspan="3" class="text-ink-muted">No active sessions recorded.</td></tr>
      @endforelse
    </x-ui.table>
    <form class="mt-4 flex flex-wrap items-end gap-3" method="POST" action="{{ route($role.'.sessions.revoke') }}">
      @csrf
      <x-ui.input id="sessions-password" name="password" label="Current Password" type="password" autocomplete="current-password" required />
      <x-ui.button type="submit" variant="secondary">Revoke Other Sessions</x-ui.button>
    </form>
  </x-ui.card>
  @if (auth($role)->user()->hasTwoFactorEnabled())
    <x-ui.card title="Two-Factor Recovery" icon="shield">
      <p class="mb-3 text-sm text-ink-secondary">Generating new recovery codes invalidates any unused codes.</p>
      <form class="flex flex-wrap items-end gap-3" method="POST" action="{{ route($role.'.2fa.recovery.regenerate') }}">
        @csrf
        <x-ui.input id="recovery-password" name="password" label="Current Password" type="password" autocomplete="current-password" required />
        <x-ui.button type="submit" variant="secondary">Regenerate Recovery Codes</x-ui.button>
      </form>
    </x-ui.card>
  @endif
</div>
