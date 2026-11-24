@props(['role'])

<x-ui.card title="Change Password" icon="shield" padding="p-4 flex flex-1 flex-col min-h-0 overflow-y-auto" {{ $attributes->merge(['class' => 'flex min-h-0 flex-col']) }}>
  <form method="POST" action="{{ route($role . '.profile.password', [], false) }}" class="flex w-full flex-1 flex-col gap-3">
    @csrf
    @method('PUT')

    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
      <div class="sm:col-span-2">
        <x-ui.input
          name="current_password"
          type="password"
          label="Current Password"
          autocomplete="current-password"
          :error="$errors->first('current_password')"
          required
        />
      </div>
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
    </div>

    <x-ui.button class="mt-auto self-start" type="submit" variant="primary" size="sm" icon="check">Update Password</x-ui.button>
  </form>
</x-ui.card>
