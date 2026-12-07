@php
    $step1Fx = app(\App\Modules\Shared\Services\ExchangeRateService::class);
    $step1Currency = $step1Fx->activeCurrency();
@endphp

<div id="bookingWizardGeoRoot"
    data-origin-lat="{{ $originLat }}"
    data-origin-lng="{{ $originLng }}"
    data-dest-lat="{{ $destinationLat }}"
    data-dest-lng="{{ $destinationLng }}"
    data-initial-preview='@json($previewPayload)'
    class="flex flex-1 min-h-[460px] flex-col gap-4">

    <div class="flex-1 min-h-0 grid grid-cols-1 lg:grid-cols-12 gap-5 items-stretch">
        {{-- Left Column: Address Geocoding & Service Tier Selection --}}
        <div class="lg:col-span-5 flex flex-col gap-4 min-w-0 lg:overflow-y-auto lg:pr-1">
            <div class="fc-surface-elevated rounded-xl border border-slate-200 bg-slate-50/70 p-4 space-y-3 min-w-0">
                <div>
                    <div class="flex items-center justify-between gap-2 mb-1">
                        <label for="originPinGeocodeInput" class="fc-label mb-0 flex items-center gap-2 text-sm font-semibold text-slate-800">
                            <span class="inline-block h-2.5 w-2.5 rounded-full bg-[#047857]" aria-hidden="true"></span>
                            <span>{{ __('booking.pickup_search') }}</span>
                        </label>
                        @if ($originPortId || $destinationPortId)
                            <button type="button" id="wizardSwapAddressesBtn"
                                wire:click="swapRouteAddresses"
                                wire:loading.attr="disabled"
                                wire:target="swapRouteAddresses"
                                class="inline-flex min-h-[32px] items-center gap-1 rounded-lg border border-slate-200 bg-white px-2 py-1 text-[11px] font-semibold text-slate-700 transition hover:border-blue-300 hover:bg-blue-50 hover:text-[#1D4ED8] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1D4ED8]"
                                title="{{ __('Swap pickup and delivery') }}">
                                <i class="fas fa-right-left text-[10px]" aria-hidden="true"></i>
                                <span>{{ __('Swap') }}</span>
                            </button>
                        @endif
                    </div>
                    <div wire:ignore class="flex items-center gap-1.5">
                        <input id="originPinGeocodeInput" type="text" aria-required="true" aria-describedby="originPinGeocodeError"
                            class="fc-input min-h-[44px] flex-1"
                            value="{{ $originAddress }}"
                            autocomplete="off"
                            placeholder="{{ __('booking.pickup_placeholder') }}">
                        <button type="button" id="originPinClearBtn" data-clear-route="origin"
                            aria-label="{{ __('Clear pickup address') }}"
                            title="{{ __('Clear pickup address') }}"
                            class="inline-flex min-h-[44px] min-w-[44px] shrink-0 items-center justify-center rounded-xl border border-slate-200 bg-white text-slate-500 transition hover:border-rose-300 hover:bg-rose-50 hover:text-rose-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1D4ED8]">
                            <x-icon name="close" :size="15" />
                        </button>
                    </div>
                    <div id="originPinGeocodeResults" wire:ignore
                        class="d-none mt-1.5 max-h-48 overflow-y-auto rounded-xl border border-slate-200 bg-white shadow-lg divide-y divide-slate-100 [&_.fc-geocoder-option]:flex [&_.fc-geocoder-option]:items-center [&_.fc-geocoder-option]:justify-between [&_.fc-geocoder-option]:gap-2 [&_.fc-geocoder-option]:px-3 [&_.fc-geocoder-option]:py-2.5 [&_.fc-geocoder-option]:text-xs [&_.fc-geocoder-option]:text-slate-900 [&_.fc-geocoder-option]:cursor-pointer [&_.fc-geocoder-option:hover]:bg-blue-50 [&_.fc-geocoder-option[aria-selected=true]]:bg-blue-50 [&_.fc-geocoder-option[aria-selected=true]]:text-[#1D4ED8] [&_.fc-geocoder-subtitle]:text-slate-600"></div>
                    <p id="originPinGeocodeError" data-wizard-field-error="originPinGeocodeInput"
                        @if(! $errors->has('originPortId')) hidden @endif
                        class="mt-1.5 text-xs text-rose-700 font-medium">{{ $errors->first('originPortId') }}</p>
                </div>

                <div>
                    <label for="pickupInstructions" class="fc-label">{{ __('Pickup instructions (optional)') }}</label>
                    <textarea id="pickupInstructions" @error('pickupInstructions') aria-invalid="true" aria-describedby="pickupInstructionsError" @enderror wire:model.blur="pickupInstructions" maxlength="500" rows="2" class="fc-input w-full"></textarea>
                    @error('pickupInstructions') <p id="pickupInstructionsError" class="mt-1.5 text-xs text-rose-700 font-medium">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="destPinGeocodeInput" class="fc-label flex items-center gap-2 text-sm font-semibold text-slate-800">
                        <span class="inline-block h-2.5 w-2.5 rounded-full bg-rose-600" aria-hidden="true"></span>
                        <span>{{ __('booking.delivery_search') }}</span>
                    </label>
                    <div wire:ignore class="flex items-center gap-1.5">
                        <input id="destPinGeocodeInput" type="text" aria-required="true" aria-describedby="destPinGeocodeError"
                            class="fc-input min-h-[44px] flex-1"
                            value="{{ $destinationAddress }}"
                            autocomplete="off"
                            placeholder="{{ __('booking.delivery_placeholder') }}">
                        <button type="button" id="destPinClearBtn" data-clear-route="dest"
                            aria-label="{{ __('Clear delivery address') }}"
                            title="{{ __('Clear delivery address') }}"
                            class="inline-flex min-h-[44px] min-w-[44px] shrink-0 items-center justify-center rounded-xl border border-slate-200 bg-white text-slate-500 transition hover:border-rose-300 hover:bg-rose-50 hover:text-rose-700 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1D4ED8]">
                            <x-icon name="close" :size="15" />
                        </button>
                    </div>
                    <div id="destPinGeocodeResults" wire:ignore
                        class="d-none mt-1.5 max-h-48 overflow-y-auto rounded-xl border border-slate-200 bg-white shadow-lg divide-y divide-slate-100 [&_.fc-geocoder-option]:flex [&_.fc-geocoder-option]:items-center [&_.fc-geocoder-option]:justify-between [&_.fc-geocoder-option]:gap-2 [&_.fc-geocoder-option]:px-3 [&_.fc-geocoder-option]:py-2.5 [&_.fc-geocoder-option]:text-xs [&_.fc-geocoder-option]:text-slate-900 [&_.fc-geocoder-option]:cursor-pointer [&_.fc-geocoder-option:hover]:bg-blue-50 [&_.fc-geocoder-option[aria-selected=true]]:bg-blue-50 [&_.fc-geocoder-option[aria-selected=true]]:text-[#1D4ED8] [&_.fc-geocoder-subtitle]:text-slate-600"></div>
                    <p id="destPinGeocodeError" data-wizard-field-error="destPinGeocodeInput"
                        @if(! $errors->has('destinationPortId')) hidden @endif
                        class="mt-1.5 text-xs text-rose-700 font-medium">{{ $errors->first('destinationPortId') }}</p>
                </div>
            </div>

            <div class="fc-surface-elevated rounded-xl border border-slate-200 bg-slate-50/70 p-4 flex-1 flex flex-col gap-3 min-w-0">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <span id="wizardServiceTierLabel" class="text-sm font-semibold text-slate-800">
                        {{ __('booking.service_tier') }}
                    </span>
                    @if (!$addressesReady)
                        <span class="text-xs font-medium text-slate-500">{{ __('booking.enter_both_addresses') }}</span>
                    @endif
                </div>

                <div role="radiogroup" aria-labelledby="wizardServiceTierLabel" @error('serviceTier') aria-invalid="true" aria-describedby="wizardServiceTierError" @enderror x-data="{ pendingTier: $wire.entangle('serviceTier').live }" class="grid gap-3 {{ $plannedLegs === [] ? 'auto-rows-fr' : '' }}">
                    @foreach ([
                        ['value' => 'REGULAR', 'id' => 'tierRegular', 'icon' => 'ship', 'description' => 'regular_desc', 'accent' => 'text-[#1D4ED8]', 'badge' => 'bg-blue-100 text-[#1D4ED8]', 'chip' => 'border-blue-200 bg-blue-50/70 text-[#1D4ED8]', 'style' => 'hover:border-blue-300 hover:bg-slate-50 peer-checked:border-[#1D4ED8] peer-checked:bg-blue-50/75 peer-checked:ring-1 peer-checked:ring-[#1D4ED8]/25 peer-focus-visible:ring-[#1D4ED8]'],
                        ['value' => 'EXPRESS', 'id' => 'tierExpress', 'icon' => 'plane', 'description' => 'express_desc', 'accent' => 'text-[#4338CA]', 'badge' => 'bg-indigo-100 text-[#4338CA]', 'chip' => 'border-indigo-200 bg-indigo-50/70 text-[#4338CA]', 'style' => 'hover:border-indigo-300 hover:bg-slate-50 peer-checked:border-[#4338CA] peer-checked:bg-indigo-50/75 peer-checked:ring-1 peer-checked:ring-[#4338CA]/25 peer-focus-visible:ring-[#4338CA]'],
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
                                class="flex h-full min-w-0 flex-col justify-center gap-2 rounded-xl border border-slate-200 bg-white px-4 py-3.5 text-left cursor-pointer transition peer-focus-visible:ring-2 peer-disabled:cursor-not-allowed peer-disabled:opacity-55 {{ $tier['style'] }}">
                                <div>
                                    <div class="flex items-center gap-2 font-display text-[15px] font-semibold text-slate-900">
                                        <x-icon :name="$tier['icon']" :size="16" :class="$tier['accent']" />
                                        <span>{{ __($tier['value']) }}</span>
                                    </div>
                                    <p class="mt-0.5 text-xs text-slate-600">{{ __('booking.'.$tier['description']) }}</p>
                                    @if ($expressLocked)
                                        <p class="mt-1 text-xs font-semibold text-rose-700">{{ __('booking.dg_locked') }}</p>
                                    @endif
                                </div>
                                <span x-show="pendingTier === '{{ $tier['value'] }}'" class="text-xs text-slate-600">
                                    <span wire:loading wire:target="serviceTier" role="status">{{ __('booking.updating_estimate') }}</span>
                                </span>
                                @if ($showDetails)
                                    <div class="border-t border-slate-200 pt-2.5"
                                        wire:loading.remove wire:target="serviceTier,clearRouteAddress,setOriginCoordinates,setDestinationCoordinates">
                                        <div class="flex flex-wrap items-center justify-between gap-2 text-xs font-semibold tabular-nums">
                                            <span class="inline-flex items-center rounded-md px-2 py-0.5 font-mono text-[11px] {{ $tier['badge'] }}">{{ trans_choice('booking.tier_eta', $transitDays, ['days' => $transitDays]) }}</span>
                                            @if ($step1Currency === 'IDR')
                                                <span class="font-mono text-sm font-bold text-slate-900">{{ __('booking.tier_estimate', ['amount' => number_format($grandTotal, 0, ',', '.')]) }}</span>
                                            @else
                                                <span class="font-mono text-sm font-bold text-slate-900">{{ __('Est.') }} {{ $step1Fx->convertFromIdr((float) $grandTotal, $step1Currency)['formatted'] }}</span>
                                            @endif
                                        </div>
                                        <p class="mt-1.5 text-xs font-medium text-slate-700">{{ __('booking.total_distance', ['km' => number_format($totalDistanceKm, 2)]) }}</p>
                                        @if ($usesSampleCargo)
                                            <p class="mt-1 text-xs text-slate-600">{{ __('booking.tier_estimate_sample') }}</p>
                                        @endif
                                        <div class="mt-2 flex flex-wrap items-center gap-1 text-[11px] font-mono">
                                            @foreach ($plannedLegs as $leg)
                                                @php
                                                    $legFrom = $leg['leg_type'] === 'FIRST_MILE' ? __('Pickup') : $leg['from_hub_name'];
                                                    $legTo = $leg['leg_type'] === 'LAST_MILE' ? __('Delivery') : $leg['to_hub_name'];
                                                @endphp
                                                <span class="max-w-full break-words rounded-md border px-1.5 py-0.5 {{ $tier['chip'] }}">
                                                    @if ($leg['leg_type'] === 'LAST_MILE' && (float) $leg['distance_km'] <= 0.05)
                                                        {{ __($leg['transport_mode']) }}: {{ $legFrom }} &rarr; {{ $legTo }} &middot; {{ __('Hub Handover') }}
                                                    @else
                                                        {{ __($leg['transport_mode']) }}: {{ $legFrom }} &rarr; {{ $legTo }} &middot; {{ number_format($leg['distance_km'], 2) }} km
                                                    @endif
                                                </span>
                                                @if (!$loop->last)
                                                    <span aria-hidden="true" class="text-slate-400">&rarr;</span>
                                                @endif
                                            @endforeach
                                        </div>
                                    </div>
                                @endif
                            </label>
                        </div>
                    @endforeach
                </div>

                @if (!$addressesReady)
                    <div class="mt-1 rounded-xl border border-blue-200/80 bg-blue-50/60 px-3.5 py-3 text-xs leading-relaxed text-slate-700">
                        <div class="flex items-start gap-2.5">
                            <x-icon name="info" :size="15" class="mt-0.5 shrink-0 text-[#1D4ED8]" />
                            <div class="space-y-0.5">
                                <p class="font-semibold text-slate-900">{{ __('Pin directly on the map or search any World address') }}</p>
                                <p class="text-slate-600">{{ __('Search a city or street above, or use Pin: Pickup and Delivery on the map to drop coordinates. Tier rates and transit times unlock once both locations are set.') }}</p>
                            </div>
                        </div>
                    </div>
                @endif

                @error('serviceTier')
                    <p id="wizardServiceTierError" class="mt-1.5 text-xs text-rose-700 font-medium">{{ $message }}</p>
                @enderror
            </div>
        </div>

        {{-- Right Column: Route map --}}
        <div class="lg:col-span-7 flex flex-col min-h-0 min-w-0">
            <div class="fc-surface-elevated rounded-xl border border-slate-200 bg-white flex-1 min-h-0 flex flex-col overflow-hidden min-w-0">
                <div class="shrink-0 flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 px-4 py-2.5 bg-slate-50">
                    <div class="flex items-center gap-2 text-sm font-semibold text-[#1D4ED8]">
                        <x-icon name="route" :size="16" />
                        <span>
                            @if ($plannedLegs !== [])
                                {{ __('booking.route_preview') }} ({{ __(str_replace('_', ' ', (string) $routeScope)) }})
                            @else
                                {{ __('booking.route_preview') }}
                            @endif
                        </span>
                    </div>

                    <div class="flex flex-wrap items-center gap-2">
                        <div wire:ignore class="inline-flex rounded-xl border border-slate-200 bg-white p-0.5"
                            role="group" aria-label="{{ __('Active map pin target') }}">
                            <button type="button" id="wizardPinTargetOrigin" data-pin-target="origin" aria-pressed="true"
                                class="inline-flex min-h-[44px] items-center gap-1.5 rounded-lg px-3 py-1.5 text-xs font-semibold transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1D4ED8] aria-[pressed=true]:bg-[#1D4ED8] aria-[pressed=true]:text-white aria-[pressed=false]:text-slate-600 aria-[pressed=false]:hover:text-slate-900">
                                <x-icon name="crosshair" :size="14" />
                                <span>{{ __('booking.pin_pickup') }}</span>
                            </button>
                            <button type="button" id="wizardPinTargetDest" data-pin-target="dest" aria-pressed="false"
                                class="inline-flex min-h-[44px] items-center gap-1.5 rounded-lg px-3 py-1.5 text-xs font-semibold transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1D4ED8] aria-[pressed=true]:bg-rose-600 aria-[pressed=true]:text-white aria-[pressed=false]:text-slate-600 aria-[pressed=false]:hover:text-slate-900">
                                <span>{{ __('booking.pin_delivery') }}</span>
                            </button>
                        </div>

                        <span class="inline-flex items-center rounded-full border border-slate-200 bg-white px-3 py-1.5 font-mono text-xs text-slate-700 tabular-nums">
                            @if ($originPortId && $destinationPortId)
                                {{ $previewPayload['hubLabels'][$originPortId] ?? '--' }} &rarr; {{ $previewPayload['hubLabels'][$destinationPortId] ?? '--' }}
                            @else
                                {{ __('booking.select_pickup_delivery') }}
                            @endif
                        </span>
                    </div>
                </div>

                <div class="p-3 flex-1 min-h-0 flex flex-col gap-2 min-w-0">
                    <div wire:ignore id="wizardRoutePreviewMap"
                        class="fc-globe-canvas flex-1 min-h-[340px] lg:min-h-0 w-full rounded-xl border border-slate-200 overflow-hidden cursor-crosshair"></div>
                </div>
            </div>
        </div>
    </div>

    <div class="shrink-0 flex flex-wrap items-center justify-between gap-3 pt-3 pr-14 sm:pr-16 border-t border-border-subtle">
        <div class="flex flex-wrap items-center gap-2 text-xs text-slate-600 min-w-0">
            @if ($addressesReady && $plannedLegs !== [])
                <span class="inline-flex items-center rounded-md px-2 py-1 font-mono font-semibold {{ $serviceTier === 'EXPRESS' ? 'bg-indigo-50 text-[#4338CA]' : 'bg-blue-50 text-[#1D4ED8]' }}">{{ __($serviceTier) }}</span>
                <span class="font-medium text-slate-700">{{ __('booking.total_distance', ['km' => number_format($totalDistanceKm, 2)]) }}</span>
            @elseif ($addressesReady)
                <span class="font-medium text-slate-700">{{ __('booking.service_tier') }}</span>
            @else
                <span>{{ __('booking.enter_both_addresses') }}</span>
            @endif
        </div>

        <x-ui.button type="button" variant="primary" size="md" wire:click="nextStep" wire:loading.attr="disabled" wire:target="nextStep,clearRouteAddress,setOriginCoordinates,setDestinationCoordinates,serviceTier">
            <span>{{ __('booking.continue_step_2') }}</span>
            <i class="fas fa-arrow-right text-xs" aria-hidden="true"></i>
        </x-ui.button>
    </div>
</div>
