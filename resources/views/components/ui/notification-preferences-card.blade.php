@props([
    'role' => 'customer',
    'user' => null,
])

@php
  $safeRole = in_array($role ?? null, ['customer', 'operator', 'admin'], true) ? $role : 'customer';
  $resolvedUser = $user ?? auth($safeRole)->user();
  $prefs = is_array($resolvedUser?->notification_preferences ?? null) ? $resolvedUser->notification_preferences : [];
  $inAppOn = (bool) ($prefs['in_app'] ?? true);
  $emailOn = (bool) ($prefs['email'] ?? true);
  $waOn = (bool) ($prefs['whatsapp'] ?? true);
@endphp

<x-ui.card :title="__('notifications.preferences_title')" icon="bell" padding="p-4 flex flex-1 flex-col min-h-0 overflow-y-auto" {{ $attributes->merge(['class' => 'flex min-h-0 flex-col']) }}>
  <form method="POST" action="{{ route($safeRole . '.notifications.preferences') }}" class="flex flex-1 flex-col gap-3">
    @csrf
    @method('PUT')

    <div class="grid grid-cols-1 gap-2 sm:grid-cols-3">
      @foreach ([
        'in_app' => ['label' => __('notifications.channel_in_app'), 'checked' => $inAppOn],
        'email' => ['label' => __('notifications.channel_email'), 'checked' => $emailOn],
        'whatsapp' => ['label' => __('notifications.channel_whatsapp'), 'checked' => $waOn],
      ] as $channel => $meta)
        <label class="fc-surface-elevated flex min-h-[44px] items-center justify-between gap-2 px-3 py-2 cursor-pointer">
          <span class="text-xs font-medium leading-tight text-ink-primary">{{ $meta['label'] }}</span>
          <input
            type="checkbox"
            name="{{ $channel }}"
            value="1"
            @checked($meta['checked'])
            class="h-4 w-4 shrink-0 rounded border-border-strong bg-surface-0 text-cyan-glow focus:ring-cyan-glow"
          >
        </label>
      @endforeach
    </div>

    <p class="text-xs leading-relaxed text-ink-muted">
      @if ($safeRole === 'operator')
        {{ __('Choose how you receive dispatch, customs, incident, and operational alerts.') }}
      @elseif ($safeRole === 'admin')
        {{ __('Choose how you receive incident escalation, governance, and operational alerts.') }}
      @else
        {{ __('Choose how you receive shipment milestone, customs, and invoice alerts.') }}
      @endif
    </p>

    <div class="pt-2">
      <x-ui.button type="submit" variant="secondary" size="sm" icon="check">
        {{ __('Save Preferences') }}
      </x-ui.button>
    </div>
  </form>
</x-ui.card>
