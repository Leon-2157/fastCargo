@extends('layouts.dashboard')

@section('title', 'Administrator Profile')

@section('content')
<div class="space-y-5">
  <x-layout.page-header title="Administrator Profile" />

  <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-stretch min-w-0">
    <x-ui.card title="Account Details" icon="user" class="h-full lg:col-span-7 flex flex-col" padding="p-5 flex flex-col flex-1" :telemetry-code="null">
      <form method="POST" action="{{ route('admin.profile.update', [], false) }}" class="flex flex-col flex-1 gap-5">
        @csrf
        @method('PUT')

        <div class="grid gap-4 sm:grid-cols-2">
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
          <div class="flex flex-wrap gap-2">
            @foreach (['in_app', 'email', 'whatsapp'] as $channel)
              <label class="fc-surface-elevated flex min-h-[44px] cursor-pointer items-center gap-2 px-3 py-2 text-sm text-ink-primary focus-within:outline-2 focus-within:outline-cyan-glow">
                <input type="hidden" name="notification_preferences[{{ $channel }}]" value="0">
                <input
                  type="checkbox"
                  name="notification_preferences[{{ $channel }}]"
                  value="1"
                  @checked(old('notification_preferences.' . $channel, $user->notificationChannelEnabled($channel)))
                  class="size-4 accent-cyan-glow"
                >
                {{ __('notifications.channel_' . $channel) }}
              </label>
            @endforeach
          </div>
          @foreach ($errors->get('notification_preferences*') as $messages)
            @foreach ($messages as $message)
              <p role="alert" class="mt-2 text-sm text-[#FDA4AF]">{{ $message }}</p>
            @endforeach
          @endforeach
        </fieldset>

        <x-ui.button class="mt-auto self-start" type="submit" variant="primary" icon="check">Save Profile</x-ui.button>
      </form>
    </x-ui.card>

    <x-ui.change-password-card role="admin" class="h-full lg:col-span-5" />
  </div>
</div>
@endsection
