@extends('layouts.dashboard')

@section('title', __('Administrator Profile'))
@section('align-dashboard-content', '1')
@section('admin-viewport-lock', '1')

@section('content')
<div class="grid min-h-0 flex-1 grid-cols-1 items-stretch gap-3 lg:grid-cols-12">
  <section class="adm-panel lg:col-span-7 flex h-full min-h-0 flex-col overflow-hidden" aria-labelledby="adminProfileDetailsHeading">
    <header class="shrink-0 flex items-center gap-2.5 border-b border-slate-400/15 bg-[#09101E] px-4 py-3">
      <span class="inline-flex h-7 w-7 shrink-0 items-center justify-center rounded-lg border border-sky-400/35 bg-sky-400/10 text-sky-300">
        <x-icon name="users" :size="15" />
      </span>
      <h2 id="adminProfileDetailsHeading" class="font-display text-sm font-semibold tracking-tight text-slate-50 m-0">{{ __('Account Details') }}</h2>
    </header>

    <form method="POST" action="{{ route('admin.profile.update', [], false) }}" class="adm-thin-scroll flex flex-1 min-h-0 flex-col gap-4 overflow-y-auto p-4">
      @csrf
      @method('PUT')

      <div class="grid gap-3 sm:grid-cols-2">
        <x-ui.input name="name" :label="__('Name')" :value="old('name', $user->name)"
          autocomplete="name" :error="$errors->first('name')" required />
        <x-ui.input type="email" name="email" :label="__('Email')" :value="old('email', $user->email)"
          autocomplete="email" :error="$errors->first('email')" required />
        <x-ui.input name="username" :label="__('Username')" :value="old('username', $user->username)"
          autocomplete="username" :error="$errors->first('username')" />
        <x-ui.input type="tel" name="phone" :label="__('Phone')" :value="old('phone', $user->phone)"
          autocomplete="tel" :error="$errors->first('phone')" />
      </div>

      <fieldset class="min-w-0">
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

      <div class="mt-auto pt-1">
        <x-ui.button type="submit" variant="primary" size="sm" icon="check">{{ __('Save Profile') }}</x-ui.button>
      </div>
    </form>
  </section>

  <x-ui.change-password-card role="admin" class="h-full min-h-0 lg:col-span-5" />
</div>
@endsection
