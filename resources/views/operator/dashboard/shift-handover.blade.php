@inject('timezones', 'App\Modules\Shared\Services\UserTimezoneService')
@forelse ($handoverHistory as $lastHandover)
  <article class="rounded-xl bg-[#13161B] border border-white/[0.08] p-3.5 space-y-3 min-w-0">
    <div class="flex flex-wrap items-center justify-between gap-2 min-w-0">
      <div class="flex items-center gap-2 min-w-0">
        <span class="h-2 w-2 rounded-full bg-[#3B82F6] shrink-0" aria-hidden="true"></span>
        <h3 class="text-xs font-semibold text-[#F3F4F6] truncate">{{ __('Previous Shift Handover') }}</h3>
        <span class="text-xs text-ink-secondary">{{ $lastHandover->author?->name ?? __('Former operator') }} &middot; {{ $lastHandover->hub_id }}</span>
      </div>
      <span class="font-mono tabular-nums text-[11px] text-[#A1A7B3] shrink-0">
        {{ $timezones->format($lastHandover->shift_ended_at) }}
      </span>
    </div>

    <dl class="grid grid-cols-3 gap-2 text-xs min-w-0">
      <div class="rounded-lg bg-[#0B0D10] border border-white/[0.06] px-2.5 py-2 min-w-0">
        <dt class="text-[11px] text-[#A1A7B3] truncate">{{ __('Pending legs') }}</dt>
        <dd class="mt-0.5 font-mono tabular-nums text-sm font-bold text-[#F3F4F6]">{{ $lastHandover->pending_legs_count }}</dd>
      </div>
      <div class="rounded-lg bg-[#0B0D10] border border-white/[0.06] px-2.5 py-2 min-w-0">
        <dt class="text-[11px] text-[#A1A7B3] truncate">{{ __('Open manifests') }}</dt>
        <dd class="mt-0.5 font-mono tabular-nums text-sm font-bold text-[#F3F4F6]">{{ $lastHandover->open_manifests_count }}</dd>
      </div>
      <div class="rounded-lg bg-[#0B0D10] border border-white/[0.06] px-2.5 py-2 min-w-0">
        <dt class="text-[11px] text-[#A1A7B3] truncate">{{ __('Customs holds') }}</dt>
        <dd class="mt-0.5 font-mono tabular-nums text-sm font-bold text-[#F3F4F6]">{{ $lastHandover->customs_hold_count }}</dd>
      </div>
    </dl>

    @if ($lastHandover->handover_notes)
      <p class="rounded-lg bg-[#0B0D10] border border-white/[0.06] px-3 py-2 whitespace-pre-line break-words text-xs leading-relaxed text-[#F3F4F6]">{{ $lastHandover->handover_notes }}</p>
    @endif
  </article>
@empty
  <div class="rounded-xl bg-[#13161B] border border-dashed border-white/[0.08] p-3.5 text-center">
    <p class="text-xs font-medium text-[#A1A7B3]">{{ __('No prior shift handover logged for this station.') }}</p>
  </div>
@endforelse
