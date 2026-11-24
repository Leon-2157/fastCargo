<div id="bookingWizardGeoRoot"
    data-origin-lat="{{ $originLat }}"
    data-origin-lng="{{ $originLng }}"
    data-dest-lat="{{ $destinationLat }}"
    data-dest-lng="{{ $destinationLng }}"
    data-initial-preview='@json($previewPayload)'
    class="space-y-6">

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-stretch">
        {{-- Left Column: Address Geocoding & Service Tier Selection --}}
        <div class="lg:col-span-5 flex flex-col gap-4 min-w-0">
            <div class="fc-surface-elevated p-4 space-y-4 min-w-0">
                <div>
                    <label for="originPinGeocodeInput" class="fc-label flex items-center gap-1.5">
                        <span class="inline-block h-2 w-2 rounded-full bg-emerald-glow" aria-hidden="true"></span>
                        <span>{{ __('booking.pickup_search') }}</span>
                    </label>
                    <div wire:ignore>
                        <input id="originPinGeocodeInput" type="text"
                            class="fc-input min-h-[44px]"
                            value="{{ $originAddress }}"
                            autocomplete="off"
                            placeholder="{{ __('booking.pickup_placeholder') }}">
                    </div>
                    <div id="originPinGeocodeResults" wire:ignore
                        class="d-none mt-1.5 max-h-44 overflow-y-auto rounded-lg border border-border-hairline bg-surface-0/95 divide-y divide-border-subtle [&_.fc-geocode-item]:w-full [&_.fc-geocode-item]:text-left [&_.fc-geocode-item]:px-3 [&_.fc-geocode-item]:py-2.5 [&_.fc-geocode-item]:text-xs [&_.fc-geocode-item]:text-ink-secondary [&_.fc-geocode-item-action]:cursor-pointer [&_.fc-geocode-item-action:hover]:bg-surface-2 [&_.fc-geocode-item-action:hover]:text-ink-primary [&_.fc-geocode-item.active]:bg-cyan-glow/15 [&_.fc-geocode-item.active]:text-cyan-glow"></div>
                    @error('originPortId')
                        <p role="alert" class="mt-1.5 text-xs text-crimson-glow font-medium">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="destPinGeocodeInput" class="fc-label flex items-center gap-1.5">
                        <span class="inline-block h-2 w-2 rounded-full bg-crimson-glow" aria-hidden="true"></span>
                        <span>{{ __('booking.delivery_search') }}</span>
                    </label>
                    <div wire:ignore>
                        <input id="destPinGeocodeInput" type="text"
                            class="fc-input min-h-[44px]"
                            value="{{ $destinationAddress }}"
                            autocomplete="off"
                            placeholder="{{ __('booking.delivery_placeholder') }}">
                    </div>
                    <div id="destPinGeocodeResults" wire:ignore
                        class="d-none mt-1.5 max-h-44 overflow-y-auto rounded-lg border border-border-hairline bg-surface-0/95 divide-y divide-border-subtle [&_.fc-geocode-item]:w-full [&_.fc-geocode-item]:text-left [&_.fc-geocode-item]:px-3 [&_.fc-geocode-item]:py-2.5 [&_.fc-geocode-item]:text-xs [&_.fc-geocode-item]:text-ink-secondary [&_.fc-geocode-item-action]:cursor-pointer [&_.fc-geocode-item-action:hover]:bg-surface-2 [&_.fc-geocode-item-action:hover]:text-ink-primary [&_.fc-geocode-item.active]:bg-cyan-glow/15 [&_.fc-geocode-item.active]:text-cyan-glow"></div>
                    @error('destinationPortId')
                        <p role="alert" class="mt-1.5 text-xs text-crimson-glow font-medium">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            <div class="fc-surface-elevated p-4 flex-1 flex flex-col gap-3 min-w-0">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <span class="text-xs font-semibold uppercase tracking-wider text-ink-secondary">
                        {{ __('booking.service_tier') }}
                    </span>
                    @if (!$addressesReady)
                        <span class="text-xs text-ink-muted">{{ __('booking.enter_both_addresses') }}</span>
                    @endif
                </div>

                <div x-data="{ pendingTier: $wire.entangle('serviceTier').live }" class="my-auto grid gap-3 {{ $plannedLegs === [] ? 'auto-rows-fr' : '' }}">
                    @foreach ([
                        ['value' => 'REGULAR', 'id' => 'tierRegular', 'icon' => 'ship', 'description' => 'regular_desc', 'accent' => 'text-cyan-glow', 'style' => 'hover:border-cyan-glow/50 peer-checked:border-cyan-glow peer-checked:bg-cyan-glow/12 peer-checked:shadow-glow-cyan peer-focus-visible:ring-cyan-glow'],
                        ['value' => 'EXPRESS', 'id' => 'tierExpress', 'icon' => 'plane', 'description' => 'express_desc', 'accent' => 'text-indigo-glow', 'style' => 'hover:border-indigo-glow/50 peer-checked:border-indigo-glow peer-checked:bg-indigo-glow/12 peer-checked:shadow-glow-indigo peer-focus-visible:ring-indigo-glow'],
                    ] as $tier)
                        @php
                            $expressLocked = $tier['value'] === 'EXPRESS' && $hasDangerousGoods;
                            $showDetails = $addressesReady && $serviceTier === $tier['value'] && $plannedLegs !== [];
                        @endphp
                        <div wire:key="{{ $tier['id'] }}">
                            <input type="radio" class="peer sr-only" name="serviceTier" id="{{ $tier['id'] }}"
                                value="{{ $tier['value'] }}" x-model="pendingTier"
                                wire:loading.attr="disabled" wire:target="clearRouteAddress,setOriginCoordinates,setDestinationCoordinates"
                                @disabled(!$addressesReady || $expressLocked)>
                            <label for="{{ $tier['id'] }}"
                                class="flex h-full min-w-0 flex-col justify-center gap-2 rounded-xl border border-border-subtle bg-surface-0/80 px-4 py-3 text-left cursor-pointer transition hover:bg-surface-2/80 peer-focus-visible:ring-2 peer-disabled:cursor-not-allowed peer-disabled:opacity-50 {{ $tier['style'] }}">
                                <div>
                                    <div class="flex items-center gap-2 font-display text-sm font-semibold text-ink-primary">
                                        <x-icon :name="$tier['icon']" :size="16" :class="$tier['accent']" />
                                        <span>{{ $tier['value'] }}</span>
                                    </div>
                                    <p class="mt-0.5 text-xs text-ink-secondary">{{ __('booking.'.$tier['description']) }}</p>
                                    @if ($expressLocked)
                                        <p class="mt-1 text-xs font-semibold text-crimson-glow">{{ __('booking.dg_locked') }}</p>
                                    @endif
                                </div>
                                <span x-show="pendingTier === '{{ $tier['value'] }}'" class="text-xs text-ink-secondary">
                                    <span wire:loading wire:target="serviceTier" role="status">{{ __('booking.updating_estimate') }}</span>
                                </span>
                                @if ($showDetails)
                                    <div class="border-t border-border-subtle pt-2"
                                        wire:loading.remove wire:target="serviceTier,clearRouteAddress,setOriginCoordinates,setDestinationCoordinates">
                                        <div class="flex flex-wrap justify-between gap-x-3 gap-y-1 text-xs font-semibold tabular-nums">
                                            <span class="{{ $tier['accent'] }}">{{ trans_choice('booking.tier_eta', $transitDays, ['days' => $transitDays]) }}</span>
                                            <span class="text-ink-primary">{{ __('booking.tier_estimate', ['amount' => number_format($grandTotal, 0, ',', '.')]) }}</span>
                                        </div>
                                        <p class="mt-1 text-xs text-ink-primary">{{ __('booking.total_distance', ['km' => number_format($totalDistanceKm, 2)]) }}</p>
                                        @if ($usesSampleCargo)
                                            <p class="mt-1 text-xs text-ink-secondary">{{ __('booking.tier_estimate_sample') }}</p>
                                        @endif
                                        <div class="mt-2 flex flex-wrap items-center gap-1 text-xs font-mono">
                                            @foreach ($plannedLegs as $leg)
                                                <span class="max-w-full break-words rounded bg-surface-2 px-1.5 py-0.5 {{ $tier['accent'] }}">{{ $leg['transport_mode'] }}: {{ $leg['from_hub_name'] }} &rarr; {{ $leg['to_hub_name'] }} · {{ number_format($leg['distance_km'], 2) }} km</span>
                                                @if (!$loop->last)
                                                    <span aria-hidden="true" class="text-ink-secondary">&rarr;</span>
                                                @endif
                                            @endforeach
                                        </div>
                                    </div>
                                @endif
                            </label>
                        </div>
                    @endforeach
                </div>

                @error('serviceTier')
                    <x-ui.alert type="danger" :dismissible="false">{{ $message }}</x-ui.alert>
                @enderror
            </div>
        </div>

        {{-- Right Column: Route map --}}
        <div class="lg:col-span-7 flex flex-col min-w-0">
            <div class="fc-surface-elevated flex-1 flex flex-col overflow-hidden min-w-0">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-border-subtle px-4 py-3 bg-surface-0/60">
                    <div class="flex items-center gap-2 text-xs font-semibold text-cyan-glow">
                        <x-icon name="route" :size="16" />
                        <span>
                            @if ($plannedLegs !== [])
                                {{ __('booking.route_preview') }} ({{ str_replace('_', ' ', $routeScope) }})
                            @else
                                {{ __('booking.route_preview') }}
                            @endif
                        </span>
                    </div>

                    <div class="flex flex-wrap items-center gap-2">
                        <div wire:ignore class="inline-flex rounded-xl border border-border-hairline bg-surface-0/80 p-0.5"
                            role="group" aria-label="Active map pin target">
                            <button type="button" id="wizardPinTargetOrigin" data-pin-target="origin" aria-pressed="true"
                                class="inline-flex min-h-[44px] items-center gap-1.5 rounded-lg px-3 py-1.5 text-xs font-semibold transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow aria-[pressed=true]:bg-[#0369A1] aria-[pressed=true]:text-white aria-[pressed=true]:shadow-glow-cyan aria-[pressed=false]:text-ink-secondary aria-[pressed=false]:hover:text-ink-primary">
                                <x-icon name="crosshair" :size="14" />
                                <span>{{ __('booking.pin_pickup') }}</span>
                            </button>
                            <button type="button" id="wizardPinTargetDest" data-pin-target="dest" aria-pressed="false"
                                class="inline-flex min-h-[44px] items-center gap-1.5 rounded-lg px-3 py-1.5 text-xs font-semibold transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow aria-[pressed=true]:bg-crimson-deep aria-[pressed=true]:text-white aria-[pressed=false]:text-ink-secondary aria-[pressed=false]:hover:text-ink-primary">
                                <span>{{ __('booking.pin_delivery') }}</span>
                            </button>
                        </div>

                        <span class="inline-flex items-center rounded-full border border-border-subtle bg-surface-2 px-3 py-1.5 font-mono text-xs text-ink-primary tabular-nums">
                            @if ($originPortId && $destinationPortId)
                                {{ $previewPayload['hubLabels'][$originPortId] ?? '—' }} &rarr; {{ $previewPayload['hubLabels'][$destinationPortId] ?? '—' }}
                            @else
                                {{ __('booking.select_pickup_delivery') }}
                            @endif
                        </span>
                    </div>
                </div>

                <div class="p-3 sm:p-4 flex-1 flex flex-col gap-2.5 min-w-0">
                    <div wire:ignore id="wizardRoutePreviewMap"
                        class="fc-globe-canvas min-h-[320px] sm:min-h-[380px] lg:min-h-[430px] w-full flex-1 rounded-xl border border-border-hairline overflow-hidden cursor-crosshair"></div>
                </div>
            </div>
        </div>
    </div>

    <div class="flex justify-end pt-2 border-t border-border-subtle">
        <x-ui.button type="button" variant="primary" size="md" wire:click="nextStep" wire:loading.attr="disabled" wire:target="nextStep,clearRouteAddress,setOriginCoordinates,setDestinationCoordinates,serviceTier">
            <span>{{ __('booking.continue_step_2') }}</span>
            <i class="fas fa-arrow-right text-xs" aria-hidden="true"></i>
        </x-ui.button>
    </div>
</div>
