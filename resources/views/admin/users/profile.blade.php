@extends('layouts.dashboard')

@section('title', 'Administrator Profile')
@section('align-dashboard-content', '1')
@section('cockpit-viewport', 'lg:h-dvh lg:overflow-hidden')

@section('content')
<div class="grid min-h-0 flex-1 grid-cols-1 items-stretch gap-3 lg:grid-cols-12">
  <x-ui.card title="Account Details" icon="users" class="flex h-full min-h-0 flex-col lg:col-span-7" padding="p-4 flex flex-1 flex-col min-h-0 overflow-y-auto">
    <form method="POST" action="{{ route('admin.profile.update', [], false) }}" class="flex flex-1 flex-col gap-4">
      @csrf
      @method('PUT')

      <div class="grid gap-3 sm:grid-cols-2">
        <x-ui.input name="name" label="Name" :value="old('name', $user->name)"
          autocomplete="name" :error="$errors->first('name')" required />
        <x-ui.input type="email" name="email" label="Email" :value="old('email', $user->email)"
          autocomplete="email" :error="$errors->first('email')" required />
        <x-ui.input name="username" label="Username" :value="old('username', $user->username)"
          autocomplete="username" :error="$errors->first('username')" />
        <x-ui.input type="tel" name="phone" label="Phone" :value="old('phone', $user->phone)"
          autocomplete="tel" :error="$errors->first('phone')" />
      </div>

      <fieldset>
        <legend class="fc-label">{{ __('notifications.preferences_title') }}</legend>
        <div class="grid grid-cols-1 gap-2 sm:grid-cols-3">
          @foreach (['in_app', 'email', 'whatsapp'] as $channel)
            <label class="fc-surface-elevated flex min-h-[44px] cursor-pointer items-center justify-between gap-2 px-3 py-2 text-xs font-medium text-ink-primary focus-within:outline-2 focus-within:outline-cyan-glow">
              <input type="hidden" name="notification_preferences[{{ $channel }}]" value="0">
              <span>{{ __('notifications.channel_' . $channel) }}</span>
              <input
                type="checkbox"
                name="notification_preferences[{{ $channel }}]"
                value="1"
                @checked(old('notification_preferences.' . $channel, $user->notificationChannelEnabled($channel)))
                class="size-4 shrink-0 accent-cyan-glow"
              >
            </label>
          @endforeach
        </div>
        @foreach ($errors->get('notification_preferences*') as $messages)
          @foreach ($messages as $message)
            <p role="alert" class="mt-2 text-sm text-[#FDA4AF]">{{ $message }}</p>
          @endforeach
        @endforeach
      </fieldset>

      <x-ui.button class="mt-auto self-start" type="submit" variant="primary" size="sm" icon="check">Save Profile</x-ui.button>
    </form>
  </x-ui.card>

  <x-ui.change-password-card role="admin" class="h-full min-h-0 lg:col-span-5" />
</div>
@endsection
