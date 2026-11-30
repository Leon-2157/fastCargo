@php
  $hubDirCountryName = app(\App\Modules\Shared\Services\CountryDirectoryService::class)->countryName($countryCode);
@endphp

<div
  id="hub-directory-panel"
  class="flex-1 min-h-0 overflow-y-auto divide-y divide-white/[0.06] op-thin-scroll"
>
  @forelse($hubs as $hub)
    <article data-hub-id="{{ $hub->id }}" class="px-3.5 py-2.5 hover:bg-white/[0.035] transition space-y-1.5 min-w-0">
      <div class="flex items-start justify-between gap-2 min-w-0">
        <div class="min-w-0">
          <div class="flex flex-wrap items-center gap-1.5 min-w-0">
            <button type="button" data-cockpit-focus-map="countryHubsMap" data-cockpit-layer="hubs"
                data-cockpit-item-id="{{ $hub->id }}" class="font-mono text-sm font-bold text-[#60A5FA] underline underline-offset-4">
                {{ $hub->id }}
            </button>
            <span class="text-xs font-semibold text-[#F3F4F6] truncate">{{ $hub->name }}</span>
          </div>
          <p class="text-[11px] text-[#A1A7B3] truncate">
            {{ $hub->city }} &middot; {{ number_format((float) $hub->service_radius_km, 0) }} km
            @if($hub->parentHub)
              &middot; {{ __('Parent: :id', ['id' => $hub->parentHub->id]) }}
            @endif
          </p>
        </div>

        <x-ui.badge tone="indigo" size="xs" class="shrink-0">{{ __(str_replace('_', ' ', (string) $hub->hub_tier)) }}</x-ui.badge>
      </div>

      <div class="flex items-center justify-between gap-2 min-w-0">
        <div class="flex flex-wrap items-center gap-1.5 min-w-0">
          <x-ui.badge :status="$hub->approval_status" size="xs" />
          <x-ui.badge :tone="$hub->is_active ? 'cyan' : 'slate'" size="xs" dot>
            {{ $hub->is_active ? __('ACTIVE') : __('INACTIVE') }}
          </x-ui.badge>
        </div>

        <div class="shrink-0">
          @if($hub->approval_status === 'APPROVED')
            <form method="POST" action="{{ route('operator.hubs.toggle', $hub->id) }}" class="inline-block"
                @if ($hub->is_active) onsubmit="return confirm(@js(__('Deactivate this hub?')))" @endif>
              @csrf
              <button
                type="submit"
                class="h-8 inline-flex items-center justify-center rounded-full px-3 text-xs font-semibold transition cursor-pointer whitespace-nowrap focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF] {{ $hub->is_active ? 'bg-[#13161B] border border-white/[0.14] text-[#F3F4F6] hover:border-[#EF4444]/50 hover:text-[#FCA5A5] hover:bg-[#1A1E26]' : 'bg-[#22C55E] border border-[#22C55E] text-[#041E0F] hover:bg-[#34D399]' }}"
              >
                {{ $hub->is_active ? __('Deactivate') : __('Activate') }}
              </button>
            </form>
          @elseif ($hub->approval_status === 'PENDING')
            <span class="text-[11px] text-[#A1A7B3]">{{ __('Awaiting Admin Approval') }}</span>
          @endif
        </div>
      </div>
    </article>
  @empty
    <div class="p-4">
      <x-ui.empty-state
        icon="globe"
        :title="__('No hubs registered')"
        :description="__('No hubs registered for :country yet.', ['country' => $hubDirCountryName])"
      />
    </div>
  @endforelse
</div>
