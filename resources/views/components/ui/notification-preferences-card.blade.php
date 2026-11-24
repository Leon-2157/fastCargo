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

<x-ui.card :title="__('notifications.preferences_title')" icon="bell" class="flex flex-col" padding="p-5 flex flex-1 flex-col" :telemetry-code="null" {{ $attributes }}>
  <form method="POST" action="{{ route($safeRole . '.notifications.preferences') }}" class="flex flex-1 flex-col gap-3">
    @csrf
    @method('PUT')

    @foreach ([
      'in_app' => ['label' => __('notifications.channel_in_app'), 'checked' => $inAppOn],
      'email' => ['label' => __('notifications.channel_email'), 'checked' => $emailOn],
      'whatsapp' => ['label' => __('notifications.channel_whatsapp'), 'checked' => $waOn],
    ] as $channel => $meta)
      <label class="fc-surface-elevated flex min-h-[44px] items-center justify-between gap-3 px-3.5 py-2.5 cursor-pointer">
        <span class="text-xs font-medium text-ink-primary">{{ $meta['label'] }}</span>
        <input
          type="checkbox"
          name="{{ $channel }}"
          value="1"
          @checked($meta['checked'])
          class="h-4 w-4 rounded border-border-strong bg-surface-0 text-cyan-glow focus:ring-cyan-glow"
        >
      </label>
    @endforeach

    <div class="mt-auto pt-1">
      <x-ui.button type="submit" variant="secondary" size="sm" icon="check">
        Save Preferences
      </x-ui.button>
    </div>
  </form>
</x-ui.card>

