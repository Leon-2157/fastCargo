<div class="space-y-6">
    @if ($hasDangerousGoods)
        <x-ui.alert type="info" :title="__('booking.dg_policy_title')" :dismissible="false">
            {{ __('booking.dg_policy_desc') }}
        </x-ui.alert>
    @endif

    @foreach ($customsScreening as $finding)
        <x-ui.alert :type="$finding->action === 'BLOCK' ? 'error' : 'warning'" :dismissible="false">
            {{ $finding->reason }}
        </x-ui.alert>
    @endforeach

    @if ($expressConflictReason)
        <x-ui.alert type="warning" title="Tier Restriction" :dismissible="false">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <span>{{ $expressConflictReason }}</span>
                <x-ui.button type="button" variant="primary" size="sm" wire:click="switchToRegularTier">
                    Switch to REGULAR
                </x-ui.button>
            </div>
        </x-ui.alert>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">
        {{-- Left Column: Cargo Classification --}}
        <div class="lg:col-span-7 fc-surface-elevated p-4 sm:p-5 space-y-4 min-w-0">
            <div class="flex items-center gap-2 border-b border-border-subtle pb-3">
                <x-icon name="clipboard" :size="18" class="text-cyan-glow" />
                <h3 class="font-display text-base font-semibold text-ink-primary">{{ __('booking.cargo_classification') }}</h3>
            </div>

            <div>
                <label for="wizardHsCode" class="fc-label">Commodity HS Code</label>
                <select id="wizardHsCode" wire:model.live="hsCode"
                    class="fc-select min-h-[44px] @error('hsCode') is-invalid @enderror">
                    <option value="">-- Select Commodity HS Code --</option>
                    @foreach ($hsCodes as $code)
                        <option value="{{ $code->code }}">{{ $code->code }} - {{ $code->description }}</option>
                    @endforeach
                </select>
                @error('hsCode')
                    <p role="alert" class="mt-1.5 text-xs text-crimson-glow font-medium">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="wizardCargoCategory" class="fc-label">Cargo Category</label>
                <select id="wizardCargoCategory" wire:model.live="cargoType"
                    class="fc-select min-h-[44px] @error('cargoType') is-invalid @enderror @error('serviceTier') is-invalid @enderror">
                    <option value="">-- Select Cargo Category --</option>
                    <option value="GENERAL_CARGO">General Cargo (Dry &amp; Ambient)</option>
                    <option value="DANGEROUS_GOODS">Dangerous Goods (IMO Class / MSDS Required)</option>
                    <option value="REEFER_PERISHABLE">Perishable &amp; Reefer Cargo (Cold Chain -18°C)</option>
                </select>
                @error('cargoType')
                    <p role="alert" class="mt-1.5 text-xs text-crimson-glow font-medium">{{ $message }}</p>
                @enderror
                @error('serviceTier')
                    <p role="alert" class="mt-1.5 text-xs text-crimson-glow font-medium">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="wizardDeclaredValue" class="fc-label">Declared Cargo Value (IDR)</label>
                <div class="flex items-stretch">
                    <span class="inline-flex items-center rounded-l-lg border border-r-0 border-border-subtle bg-surface-2 px-3 font-mono text-xs font-semibold text-ink-secondary">
                        IDR
                    </span>
                    <input id="wizardDeclaredValue" type="number" step="100000"
                        wire:model.live="declaredValue" placeholder="e.g. 15000000"
                        class="fc-input min-h-[44px] rounded-l-none font-mono tabular-nums @error('declaredValue') is-invalid @enderror">
                </div>
                @error('declaredValue')
                    <p role="alert" class="mt-1.5 text-xs text-crimson-glow font-medium">{{ $message }}</p>
                @enderror
            </div>
        </div>

        {{-- Right Column: Sticky Cost Estimate Telemetry Card --}}
        <div class="lg:col-span-5 lg:sticky lg:top-6 min-w-0">
            <div class="rounded-2xl border border-cyan-glow/40 bg-surface-0/90 shadow-glow-cyan overflow-hidden">
                <div class="flex items-center justify-between gap-2 bg-cyan-glow/12 border-b border-cyan-glow/25 px-4 py-3">
                    <div class="flex items-center gap-2">
                        <i class="fas fa-calculator text-cyan-glow text-sm" aria-hidden="true"></i>
                        <h3 class="font-display text-sm font-semibold text-ink-primary">{{ __('booking.cost_estimate') }}</h3>
                    </div>
                    <x-ui.badge tone="cyan" size="xs" class="font-mono">IDR</x-ui.badge>
                </div>

                <div class="p-4 sm:p-5 space-y-4">
                    <dl class="space-y-2.5 text-xs sm:text-sm">
                        <div class="flex items-center justify-between gap-2">
                            <dt class="text-ink-muted">Multi-Leg Freight</dt>
                            <dd class="font-mono tabular-nums font-medium text-ink-primary">
                                IDR {{ number_format($estimatedFreight, 0, ',', '.') }}
                            </dd>
                        </div>
                        <div class="flex items-center justify-between gap-2">
                            <dt class="text-ink-muted">Marine Insurance (0.5%)</dt>
                            <dd class="font-mono tabular-nums font-medium text-ink-primary">
                                IDR {{ number_format($estimatedInsurance, 0, ',', '.') }}
                            </dd>
                        </div>
                        <div class="flex items-center justify-between gap-2">
                            <dt class="text-ink-muted">{{ $routeScope === 'SAME_HUB' ? __('Sorting fee') : __('Terminal and customs dues') }}</dt>
                            <dd class="font-mono tabular-nums font-medium text-ink-primary">
                                IDR {{ number_format($handlingFee, 0, ',', '.') }}
                            </dd>
                        </div>
                        @if ($outOfRadiusSurcharge > 0)
                            <div class="flex justify-between gap-2">
                                <dt>{{ __('booking.distance_surcharge') }}</dt>
                                <dd>IDR {{ number_format($outOfRadiusSurcharge, 0) }}</dd>
                            </div>
                        @endif
                        @if ($plannedLegs !== [])
                            <div class="text-xs text-ink-primary">
                                <dt>{{ __('booking.total_distance', ['km' => number_format($totalDistanceKm, 2)]) }}</dt>
                                <dd>{{ collect($plannedLegs)->map(fn ($leg) => number_format($leg['distance_km'], 2).' km')->implode(' · ') }}</dd>
                            </div>
                        @endif
                        <div class="flex items-center justify-between gap-2 border-t border-border-hairline pt-3">
                            <dt class="font-display text-sm font-semibold text-ink-primary">Total Estimated</dt>
                            @php
                                $wizardFx = app(\App\Modules\Shared\Services\ExchangeRateService::class);
                                $wizardCurrency = $wizardFx->activeCurrency();
                                $wizardConverted = $wizardCurrency !== 'IDR' ? $wizardFx->convertFromIdr((float) $grandTotal, $wizardCurrency) : null;
                            @endphp
                            <dd class="text-right">
                                <div class="font-mono tabular-nums text-lg font-bold text-cyan-glow">
                                    IDR {{ number_format($grandTotal, 0, ',', '.') }}
                                </div>
                                @if ($wizardConverted)
                                    <div class="font-mono tabular-nums text-xs text-ink-secondary">
                                        &approx; {{ $wizardConverted['formatted'] }}
                                    </div>
                                @endif
                            </dd>
                        </div>
                    </dl>

                    <div class="flex flex-wrap gap-2 pt-1">
                        <x-ui.badge tone="slate" size="xs" class="font-mono tabular-nums">
                            {{ number_format($totalWeight, 2) }} kg
                        </x-ui.badge>
                        <x-ui.badge tone="slate" size="xs" class="font-mono tabular-nums">
                            {{ number_format($totalVolume, 4) }} cbm
                        </x-ui.badge>
                        <x-ui.badge tone="cyan" size="xs" class="font-mono">
                            {{ $previewPayload['hubLabels'][$originPortId] ?? $originPortId }} &rarr; {{ $previewPayload['hubLabels'][$destinationPortId] ?? $destinationPortId }} ({{ $serviceTier }})
                        </x-ui.badge>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Packing Items Grid --}}
    <div class="fc-surface-elevated p-4 sm:p-5 space-y-4 min-w-0">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-border-subtle pb-3">
            <div class="flex items-center gap-2">
                <x-icon name="box" :size="18" class="text-cyan-glow" />
                <h3 class="font-display text-base font-semibold text-ink-primary">{{ __('booking.packing_items') }}</h3>
            </div>
            <x-ui.button type="button" variant="secondary" size="sm" icon="plus" wire:click="addItem">
                {{ __('booking.add_item') }}
            </x-ui.button>
        </div>

        @error('totalWeightKg')
            <x-ui.alert type="danger" :dismissible="false">{{ $message }}</x-ui.alert>
        @enderror
        @error('originPortId')
            <x-ui.alert type="danger" :dismissible="false">{{ $message }}</x-ui.alert>
        @enderror
        @error('destinationPortId')
            <x-ui.alert type="danger" :dismissible="false">{{ $message }}</x-ui.alert>
        @enderror

        <div class="space-y-3">
            @foreach ($items as $index => $item)
                <div wire:key="wizard-item-{{ $item['uid'] ?? $index }}"
                    class="rounded-xl border border-border-hairline bg-surface-0/85 p-4 space-y-3 min-w-0">
                    <div class="flex items-center justify-between gap-2">
                        <x-ui.badge tone="slate" size="xs" class="font-mono">Item #{{ $index + 1 }}</x-ui.badge>
                        @if (count($items) > 1)
                            <button type="button" wire:click="removeItem({{ $index }})"
                                class="inline-flex min-h-[44px] items-center gap-1.5 rounded-lg px-2.5 text-xs font-semibold text-crimson-glow transition hover:bg-crimson-glow/12 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-crimson-glow">
                                <i class="fas fa-trash-alt" aria-hidden="true"></i>
                                <span>Remove</span>
                            </button>
                        @endif
                    </div>

                    <div class="grid grid-cols-1 lg:grid-cols-12 gap-4 items-center">
                        <div class="lg:col-span-5 space-y-3 min-w-0">
                            <div>
                                <label for="itemName{{ $index }}" class="fc-label">Commodity Description</label>
                                <input id="itemName{{ $index }}" type="text"
                                    wire:model.live.debounce.400ms="items.{{ $index }}.item_name"
                                    class="fc-input min-h-[44px] @error('items.' . $index . '.item_name') is-invalid @enderror"
                                    placeholder="e.g. Server Racks, Textiles, Coffee Bags">
                                @error('items.' . $index . '.item_name')
                                    <p role="alert" class="mt-1 text-xs text-crimson-glow">{{ $message }}</p>
                                @enderror
                            </div>

                            <div class="grid grid-cols-1 sm:grid-cols-12 gap-2.5">
                                <div class="sm:col-span-7 min-w-0">
                                    <label for="itemUnit{{ $index }}" class="fc-label">Package Unit</label>
                                    <select id="itemUnit{{ $index }}"
                                        wire:model="items.{{ $index }}.package_type"
                                        class="fc-select min-h-[44px] @error('items.' . $index . '.package_type') is-invalid @enderror">
                                        <option value="">-- Select Unit --</option>
                                        <option value="CARTON">Carton Box</option>
                                        <option value="PALLET">Wooden Pallet</option>
                                        <option value="WOODEN_CRATE">Crate</option>
                                        <option value="DRUM">Drum</option>
                                        <option value="BUNDLE">Bundle</option>
                                    </select>
                                    @error('items.' . $index . '.package_type')
                                        <p role="alert" class="mt-1 text-xs text-crimson-glow">{{ $message }}</p>
                                    @enderror
                                </div>
                                <div class="sm:col-span-5 min-w-0">
                                    <label for="itemQty{{ $index }}" class="fc-label">Quantity</label>
                                    <input id="itemQty{{ $index }}" type="number" min="1"
                                        wire:model.live="items.{{ $index }}.quantity" placeholder="e.g. 1"
                                        class="fc-input min-h-[44px] font-mono tabular-nums @error('items.' . $index . '.quantity') is-invalid @enderror">
                                    @error('items.' . $index . '.quantity')
                                        <p role="alert" class="mt-1 text-xs text-crimson-glow">{{ $message }}</p>
                                    @enderror
                                </div>
                            </div>
                        </div>

                        <div class="lg:col-span-5 grid grid-cols-2 gap-2.5 min-w-0">
                            <div>
                                <label for="itemWeight{{ $index }}" class="fc-label">Weight per Unit (kg)</label>
                                <input id="itemWeight{{ $index }}" type="number" step="0.5"
                                    wire:model.live="items.{{ $index }}.weight_kg" placeholder="e.g. 10"
                                    class="fc-input min-h-[44px] font-mono tabular-nums @error('items.' . $index . '.weight_kg') is-invalid @enderror">
                                @error('items.' . $index . '.weight_kg')
                                    <p role="alert" class="mt-1 text-xs text-crimson-glow">{{ $message }}</p>
                                @enderror
                            </div>
                            <div>
                                <label for="itemLength{{ $index }}" class="fc-label">Length (cm)</label>
                                <input id="itemLength{{ $index }}" type="number"
                                    wire:model.live="items.{{ $index }}.length_cm" placeholder="cm"
                                    class="fc-input min-h-[44px] font-mono tabular-nums">
                            </div>
                            <div>
                                <label for="itemWidth{{ $index }}" class="fc-label">Width (cm)</label>
                                <input id="itemWidth{{ $index }}" type="number"
                                    wire:model.live="items.{{ $index }}.width_cm" placeholder="cm"
                                    class="fc-input min-h-[44px] font-mono tabular-nums">
                            </div>
                            <div>
                                <label for="itemHeight{{ $index }}" class="fc-label">Height (cm)</label>
                                <input id="itemHeight{{ $index }}" type="number"
                                    wire:model.live="items.{{ $index }}.height_cm" placeholder="cm"
                                    class="fc-input min-h-[44px] font-mono tabular-nums">
                            </div>
                        </div>

                        <div class="lg:col-span-2 flex items-center min-w-0">
                            <label for="dgCheck{{ $index }}"
                                class="inline-flex min-h-[44px] w-full cursor-pointer items-center gap-2.5 rounded-xl border border-crimson-glow/30 bg-crimson-glow/8 px-3 py-2 text-xs font-semibold text-[#FDA4AF] transition hover:bg-crimson-glow/15">
                                <input id="dgCheck{{ $index }}" type="checkbox"
                                    wire:model.live="items.{{ $index }}.is_dangerous_good"
                                    class="h-4 w-4 rounded border-crimson-glow/50 bg-surface-0 text-crimson-glow focus:ring-crimson-glow">
                                <span>Hazardous / DG</span>
                            </label>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
    </div>

    <div class="flex flex-wrap items-center justify-between gap-3 pt-2 border-t border-border-subtle">
        <x-ui.button type="button" variant="secondary" size="md" wire:click="prevStep">
            <i class="fas fa-arrow-left text-xs" aria-hidden="true"></i>
            <span>{{ __('booking.previous_step') }}</span>
        </x-ui.button>
        <x-ui.button type="button" variant="primary" size="md" wire:click="openCustomsReview" wire:loading.attr="disabled" wire:target="openCustomsReview">
            <span>Review customs</span>
            <i class="fas fa-arrow-right text-xs" aria-hidden="true"></i>
        </x-ui.button>
    </div>
</div>
