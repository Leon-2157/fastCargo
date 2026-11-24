@props(['role'])

<x-ui.card title="Change Password" icon="shield">
  <form method="POST" action="{{ route($role . '.profile.password', [], false) }}" class="max-w-lg space-y-4">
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

    <x-ui.button type="submit" variant="primary" icon="check">Update Password</x-ui.button>
  </form>
</x-ui.card>
