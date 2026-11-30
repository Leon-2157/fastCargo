@props(['label' => __('Password'), 'placeholder' => __('Enter your password')])

<div class="grid grid-cols-[minmax(0,1fr)_auto] items-end gap-2">
  <x-ui.input
    id="password"
    name="password"
    type="password"
    :label="$label"
    :placeholder="$placeholder"
    autocomplete="current-password"
    required
  />
  <x-ui.button type="button" variant="ghost" size="sm" aria-controls="password" data-password-visibility hidden>
    {{ __('Show password') }}
  </x-ui.button>
</div>

@once
  @push('scripts')
    <script>
      document.querySelectorAll('[data-password-visibility]').forEach((button) => {
        const input = document.getElementById(button.getAttribute('aria-controls'));
        if (!input) return;

        button.addEventListener('click', () => {
          const reveal = input.type === 'password';
          input.type = reveal ? 'text' : 'password';
          button.textContent = reveal ? @js(__('Hide password')) : @js(__('Show password'));
        });
        button.hidden = false;
      });
    </script>
  @endpush
@endonce
