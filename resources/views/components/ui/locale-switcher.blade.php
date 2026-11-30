@php($activeLocale = app()->getLocale() === 'id' ? 'id' : 'en')

<div
  class="inline-flex items-center rounded-xl border border-border-hairline bg-surface-2/85 p-0.5 backdrop-blur-md"
  role="group"
  aria-label="{{ __('nav.language') }}"
  data-locale-switcher
>
  @foreach (['en' => 'EN', 'id' => 'ID'] as $code => $label)
    @php($isActive = $activeLocale === $code)
    <form action="{{ route('locale.switch', $code, false) }}" method="POST" class="inline">
      @csrf
      <button
        type="submit"
        data-locale-option="{{ $code }}"
        aria-pressed="{{ $isActive ? 'true' : 'false' }}"
        class="min-h-[44px] sm:min-h-[34px] min-w-[44px] sm:min-w-[38px] inline-flex items-center justify-center rounded-lg px-2.5 text-xs font-mono font-semibold tracking-wider transition cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow {{ $isActive ? 'bg-cyan-glow/20 text-cyan-glow border border-cyan-glow/50 shadow-glow-cyan' : 'text-ink-secondary hover:text-ink-primary' }}"
      >
        {{ $label }}
      </button>
    </form>
  @endforeach
</div>

