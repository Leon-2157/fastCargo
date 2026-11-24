@props(['role'])

<x-ui.card title="Change Password" icon="shield" class="flex flex-col" padding="p-5 flex flex-1 flex-col" :telemetry-code="null" {{ $attributes }}>
  <form method="POST" action="{{ route($role . '.profile.password', [], false) }}" class="flex w-full flex-1 flex-col gap-4">
    @csrf
    @method('PUT')

    <x-ui.input
      name="current_password"
      type="password"
      label="Current Password"
      autocomplete="current-password"
      :error="$errors->first('current_password')"
      required
    />
    <x-ui.input
      name="password"
      type="password"
      label="New Password"
      autocomplete="new-password"
      minlength="8"
      hint="Use at least 8 characters."
      :error="$errors->first('password')"
      required
    />
    <x-ui.input
      name="password_confirmation"
      type="password"
      label="Confirm New Password"
      autocomplete="new-password"
      minlength="8"
      required
    />

    <x-ui.button class="mt-auto self-start" type="submit" variant="primary" icon="check">Update Password</x-ui.button>
  </form>
</x-ui.card>
