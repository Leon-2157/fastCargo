@php
  $dutyCountryCode = strtoupper((string) ($countryCode ?? $profile?->country_code ?? 'ID'));
@endphp

@if ($profile?->is_on_duty && $dutyCountryCode !== '')
  <div class="flex flex-wrap items-center justify-between gap-2.5 rounded-xl bg-[#13161B] border border-white/[0.08] p-3 min-w-0">
    <div class="flex items-center gap-2 text-xs font-medium text-[#A1A7B3] min-w-0">
      <span class="h-2 w-2 rounded-full bg-[#22C55E] shrink-0" aria-hidden="true"></span>
      <span class="truncate">{{ __('On Duty') }} &middot; <span class="font-mono text-[#F3F4F6]">{{ $dutyCountryCode }}</span></span>
    </div>
    <x-ui.button type="button" variant="secondary" size="sm" data-bs-toggle="modal" data-bs-target="#hubShiftHandoverModal" class="rounded-full min-h-[44px]">
      {{ __('Go Off Duty') }}
    </x-ui.button>
  </div>

@else
  <form method="POST" action="{{ route('operator.profile.duty') }}" class="flex flex-wrap items-center justify-between gap-2.5 rounded-xl bg-[#13161B] border border-white/[0.08] p-3 min-w-0">
    @csrf
    <input type="hidden" name="duty_target" value="{{ $profile?->is_on_duty ? 'off' : 'on' }}">
    <div class="flex items-center gap-2 text-xs font-medium text-[#A1A7B3] min-w-0">
      <span class="h-2 w-2 rounded-full shrink-0 {{ $profile?->is_on_duty ? 'bg-[#22C55E]' : 'bg-[#7C8494]' }}" aria-hidden="true"></span>
      <span class="truncate">{{ $profile?->is_on_duty ? __('On Duty') : __('Off Duty') }}</span>
    </div>
    <x-ui.button type="submit" :variant="$profile?->is_on_duty ? 'secondary' : 'primary'" size="sm" class="rounded-full min-h-[44px]">
      {{ $profile?->is_on_duty ? __('Go Off Duty') : __('Go On Duty') }}
    </x-ui.button>
  </form>
@endif
