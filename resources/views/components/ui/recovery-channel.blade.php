<fieldset class="min-w-0">
  <legend class="fc-label">{{ __('Delivery method') }}</legend>
  <div class="grid gap-2 min-[360px]:grid-cols-2">
    @foreach (['EMAIL' => __('Email'), 'WHATSAPP' => 'WhatsApp'] as $value => $label)
      <label class="fc-surface-elevated flex min-h-[44px] cursor-pointer items-center gap-2 border border-slate-500 px-3 py-2 text-sm text-ink-primary has-checked:border-cyan-glow has-checked:bg-cyan-glow/10 focus-within:outline-2 focus-within:outline-offset-2 focus-within:outline-cyan-glow">
        <input
          type="radio"
          name="channel"
          value="{{ $value }}"
          @checked($value === (old('channel') === 'WHATSAPP' ? 'WHATSAPP' : 'EMAIL'))
          class="size-4 shrink-0 accent-cyan-glow"
          required
        >
        {{ $label }}
      </label>
    @endforeach
  </div>
  @error('channel')
    <p role="alert" class="mt-2 text-sm text-[#FDA4AF]">{{ $message }}</p>
  @enderror
</fieldset>
