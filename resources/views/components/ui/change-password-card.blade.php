@props(['role'])

@php
  $isPasswordFormError = old('_form_scope') !== 'account_closure'
      && ! $errors->has('anonymize')
      && ! $errors->has('confirm_deletion');
@endphp

<x-ui.card :title="__('Change Password')" icon="shield" padding="p-4 flex flex-1 flex-col min-h-0 overflow-y-auto" {{ $attributes->merge(['class' => 'flex min-h-0 flex-col']) }}>
  <form method="POST" action="{{ route($role . '.profile.password', [], false) }}" class="flex w-full flex-1 flex-col gap-3">
    @csrf
    @method('PUT')
    <input type="hidden" name="_form_scope" value="password_update">

    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
      <div class="sm:col-span-2">
        <x-ui.input
          name="current_password"
          type="password"
          :label="__('Current Password')"
          autocomplete="current-password"
          :error="$isPasswordFormError ? $errors->first('current_password') : null"
          required
        />
      </div>
      <x-ui.input
        name="password"
        type="password"
        :label="__('New Password')"
        autocomplete="new-password"
        minlength="8"
        :hint="__('Use at least 8 characters.')"
        :error="$isPasswordFormError ? $errors->first('password') : null"
        required
      />
      <x-ui.input
        name="password_confirmation"
        type="password"
        :label="__('Confirm New Password')"
        autocomplete="new-password"
        minlength="8"
        required
      />
    </div>

    <div class="pt-2">
      <x-ui.button type="submit" variant="primary" size="sm" icon="check">{{ __('Update Password') }}</x-ui.button>
    </div>
  </form>
</x-ui.card>
