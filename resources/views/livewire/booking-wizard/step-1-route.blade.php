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
                        <span>Pickup Address Search</span>
                    </label>
                    <div wire:ignore>
                        <input id="originPinGeocodeInput" type="text"
                            class="fc-input min-h-[44px]"
                            value="{{ $originAddress }}"
                            autocomplete="off"
                            placeholder="Type pickup city or street (e.g. Padang), then select or press Enter...">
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
                        <span>Delivery Address Search</span>
                    </label>
                    <div wire:ignore>
                        <input id="destPinGeocodeInput" type="text"
                            class="fc-input min-h-[44px]"
                            value="{{ $destinationAddress }}"
                            autocomplete="off"
                            placeholder="Type delivery city or street across ASEAN, then select or press Enter...">
                    </div>
                    <div id="destPinGeocodeResults" wire:ignore
                        class="d-none mt-1.5 max-h-44 overflow-y-auto rounded-lg border border-border-hairline bg-surface-0/95 divide-y divide-border-subtle [&_.fc-geocode-item]:w-full [&_.fc-geocode-item]:text-left [&_.fc-geocode-item]:px-3 [&_.fc-geocode-item]:py-2.5 [&_.fc-geocode-item]:text-xs [&_.fc-geocode-item]:text-ink-secondary [&_.fc-geocode-item-action]:cursor-pointer [&_.fc-geocode-item-action:hover]:bg-surface-2 [&_.fc-geocode-item-action:hover]:text-ink-primary [&_.fc-geocode-item.active]:bg-cyan-glow/15 [&_.fc-geocode-item.active]:text-cyan-glow"></div>
                    @error('destinationPortId')
                        <p role="alert" class="mt-1.5 text-xs text-crimson-glow font-medium">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            <div class="fc-surface-elevated p-4 flex-1 flex flex-col justify-between gap-3 min-w-0">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <span class="text-xs font-semibold uppercase tracking-wider text-ink-secondary">
                        Service Priority Tier
                    </span>
                    @if (!$addressesReady)
                        <span class="text-xs text-ink-muted">Enter both addresses first</span>
                    @endif
                </div>

                <div class="space-y-3">
                    <div>
                        <input type="radio" class="peer sr-only" name="serviceTier" id="tierRegular"
                            value="REGULAR" wire:model.live="serviceTier" @disabled(!$addressesReady)>
                        <label for="tierRegular"
                            class="flex flex-col gap-2 w-full cursor-pointer rounded-xl border border-border-subtle bg-surface-0/80 px-4 py-3 text-left transition hover:border-cyan-glow/50 hover:bg-surface-2/80 peer-checked:border-cyan-glow peer-checked:bg-cyan-glow/12 peer-checked:shadow-glow-cyan peer-focus-visible:ring-2 peer-focus-visible:ring-cyan-glow peer-disabled:cursor-not-allowed peer-disabled:opacity-50">
                            <div class="flex w-full items-center justify-between gap-3">
                                <div class="min-w-0">
                                    <div class="flex items-center gap-2 font-display text-sm font-semibold text-ink-primary">
                                        <x-icon name="ship" :size="16" class="text-cyan-glow" />
                                        <span>REGULAR</span>
                                    </div>
                                    <p class="mt-0.5 text-xs text-ink-muted">Land &amp; Sea Consolidation (General, Reefer &amp; DG)</p>
                                </div>
                                <div class="text-right shrink-0">
                                    <div class="font-mono tabular-nums text-xs font-semibold text-cyan-glow">
                                        {{ $regularEtaDays !== null ? 'Est. ~' . $regularEtaDays . ' ' . ($regularEtaDays === 1 ? 'Day' : 'Days') : 'Est. -- Days' }}
                                    </div>
                                    @if(!empty($tierComparisons['REGULAR']))
                                        <div class="font-mono tabular-nums text-[11px] text-ink-secondary">
                                            Est. IDR {{ number_format($tierComparisons['REGULAR']['total_idr'], 0, ',', '.') }}
                                        </div>
                                    @endif
                                </div>
                            </div>
                            @if(!empty($tierComparisons['REGULAR']['chain']))
                                <div class="flex flex-wrap items-center gap-1 pt-1 border-t border-border-subtle text-[10px] font-mono text-ink-secondary">
                                    @foreach($tierComparisons['REGULAR']['chain'] as $step)
                                        <span class="rounded bg-surface-2 px-1.5 py-0.5 text-cyan-glow">{{ $step['mode'] }}: {{ $step['hub'] }}</span>
                                        @if(!$loop->last)<span aria-hidden="true">&rarr;</span>@endif
                                    @endforeach
                                </div>
                            @endif
                        </label>
                    </div>

                    <div>
                        <input type="radio" class="peer sr-only" name="serviceTier" id="tierExpress"
                            value="EXPRESS" wire:model.live="serviceTier" @disabled(!$addressesReady || $hasDangerousGoods)>
                        <label for="tierExpress"
                            class="flex flex-col gap-2 w-full cursor-pointer rounded-xl border border-border-subtle bg-surface-0/80 px-4 py-3 text-left transition hover:border-indigo-glow/50 hover:bg-surface-2/80 peer-checked:border-indigo-glow peer-checked:bg-indigo-glow/12 peer-focus-visible:ring-2 peer-focus-visible:ring-indigo-glow peer-disabled:cursor-not-allowed peer-disabled:opacity-50">
                            <div class="flex w-full items-center justify-between gap-3">
                                <div class="min-w-0">
                                    <div class="flex items-center gap-2 font-display text-sm font-semibold text-ink-primary">
                                        <x-icon name="plane" :size="16" class="text-indigo-glow" />
                                        <span>EXPRESS</span>
                                    </div>
                                    <p class="mt-0.5 text-xs text-ink-muted">Air Priority Corridor (Max 2,000 kg, Non-DG)</p>
                                    @if ($hasDangerousGoods)
                                        <p class="mt-1 text-xs font-semibold text-crimson-glow">Locked: Dangerous Goods require REGULAR sea/land linehaul.</p>
                                    @endif
                                </div>
                                <div class="text-right shrink-0">
                                    <div class="font-mono tabular-nums text-xs font-semibold text-indigo-glow">
                                        {{ $expressEtaDays !== null ? 'Est. ~' . $expressEtaDays . ' ' . ($expressEtaDays === 1 ? 'Day' : 'Days') : 'Est. -- Days' }}
                                    </div>
                                    @if(!empty($tierComparisons['EXPRESS']))
                                        <div class="font-mono tabular-nums text-[11px] text-ink-secondary">
                                            Est. IDR {{ number_format($tierComparisons['EXPRESS']['total_idr'], 0, ',', '.') }}
                                        </div>
                                    @endif
                                </div>
                            </div>
                            @if(!empty($tierComparisons['EXPRESS']['chain']))
                                <div class="flex flex-wrap items-center gap-1 pt-1 border-t border-border-subtle text-[10px] font-mono text-ink-secondary">
                                    @foreach($tierComparisons['EXPRESS']['chain'] as $step)
                                        <span class="rounded bg-surface-2 px-1.5 py-0.5 text-indigo-glow">{{ $step['mode'] }}: {{ $step['hub'] }}</span>
                                        @if(!$loop->last)<span aria-hidden="true">&rarr;</span>@endif
                                    @endforeach
                                </div>
                            @endif
                        </label>
                    </div>
                </div>

                @error('serviceTier')
                    <x-ui.alert type="danger" :dismissible="false">{{ $message }}</x-ui.alert>
                @enderror
            </div>
        </div>

        {{-- Right Column: Interactive 3D Globe Route Flight-Planner --}}
        <div class="lg:col-span-7 flex flex-col min-w-0">
            <div class="fc-surface-elevated flex-1 flex flex-col overflow-hidden min-w-0">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-border-subtle px-4 py-3 bg-surface-0/60">
                    <div class="flex items-center gap-2 text-xs font-semibold text-cyan-glow">
                        <x-icon name="route" :size="16" />
                        <span>
                            @if ($originPortId && $destinationPortId && $serviceTier !== '')
                                Route Preview ({{ str_replace('_', ' ', $routeScope) }})
                            @else
                                Route Preview
                            @endif
                        </span>
                    </div>

                    <div class="flex flex-wrap items-center gap-2">
                        <div wire:ignore class="inline-flex rounded-xl border border-border-hairline bg-surface-0/80 p-0.5"
                            role="group" aria-label="Active map pin target">
                            <button type="button" id="wizardPinTargetOrigin" data-pin-target="origin" aria-pressed="true"
                                class="inline-flex min-h-[44px] items-center gap-1.5 rounded-lg px-3 py-1.5 text-xs font-semibold transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow aria-[pressed=true]:bg-[#0369A1] aria-[pressed=true]:text-white aria-[pressed=true]:shadow-glow-cyan aria-[pressed=false]:text-ink-secondary aria-[pressed=false]:hover:text-ink-primary">
                                <x-icon name="crosshair" :size="14" />
                                <span>Pin: Pickup</span>
                            </button>
                            <button type="button" id="wizardPinTargetDest" data-pin-target="dest" aria-pressed="false"
                                class="inline-flex min-h-[44px] items-center gap-1.5 rounded-lg px-3 py-1.5 text-xs font-semibold transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow aria-[pressed=true]:bg-crimson-deep aria-[pressed=true]:text-white aria-[pressed=false]:text-ink-secondary aria-[pressed=false]:hover:text-ink-primary">
                                <span>Delivery</span>
                            </button>
                        </div>

                        <span class="inline-flex items-center rounded-full border border-border-subtle bg-surface-2 px-3 py-1.5 font-mono text-xs text-ink-primary tabular-nums">
                            @if ($originPortId && $destinationPortId)
                                Auto Hub: {{ $originPortId }} &rarr; {{ $destinationPortId }}
                            @else
                                Select Pickup &amp; Delivery
                            @endif
                        </span>
                    </div>
                </div>

                <div class="p-3 sm:p-4 flex-1 flex flex-col gap-2.5 min-w-0">
                    <div wire:ignore id="wizardRoutePreviewMap"
                        class="fc-globe-canvas min-h-[320px] sm:min-h-[380px] lg:min-h-[430px] w-full flex-1 rounded-xl border border-border-hairline overflow-hidden cursor-crosshair"></div>
                    <p class="flex items-center gap-2 text-xs text-ink-muted">
                        <x-icon name="info" :size="14" class="text-cyan-glow shrink-0" />
                        <span>Click anywhere on the 3D globe to pin your Pickup or Delivery location, or drag pins to adjust.</span>
                    </p>
                </div>
            </div>
        </div>
    </div>

    <div class="flex justify-end pt-2 border-t border-border-subtle">
        <x-ui.button type="button" variant="primary" size="md" wire:click="nextStep" wire:loading.attr="disabled" wire:target="nextStep">
            <span>Continue to Step 2</span>
            <i class="fas fa-arrow-right text-xs" aria-hidden="true"></i>
        </x-ui.button>
    </div>
</div>
