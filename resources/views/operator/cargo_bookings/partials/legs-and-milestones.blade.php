@if ($booking->shipmentLegs && $booking->shipmentLegs->isNotEmpty())
    @php
        $sortedHubLegs = $booking->shipmentLegs->sortBy('sequence_order')->values();
        $hubDir = app(\App\Modules\Shared\Services\CountryDirectoryService::class);
        $legExecService = app(\App\Modules\Operator\Services\LegExecutionService::class);
    @endphp
    <div id="operatorLegChainCard" data-live-refresh-section="operatorLegChainCard" class="min-w-0">
        <section class="rounded-2xl bg-[#0B0D10] border border-white/[0.07] overflow-hidden min-w-0">
            <header class="px-4 py-3.5 sm:px-5 border-b border-white/[0.07] flex flex-wrap items-center justify-between gap-2 min-w-0">
                <div class="flex items-center gap-2.5 min-w-0">
                    <span class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-xl bg-[#1A73FF]/14 border border-[#1A73FF]/35 text-[#60A5FA]">
                        <x-icon name="route" :size="16" />
                    </span>
                    <h2 class="font-display text-sm sm:text-base font-semibold text-[#F3F4F6] truncate">
                        {{ __('Multi-Leg Execution Chain') }}
                    </h2>
                </div>

                <div class="flex flex-wrap items-center gap-1.5 shrink-0">
                    @if ($hubPayStatus === 'REFUNDED')
                        <x-ui.badge tone="cyan" size="xs">{{ __('REFUNDED') }}</x-ui.badge>
                    @elseif ($hubPayStatus === 'PARTIALLY_REFUNDED')
                        <x-ui.badge tone="indigo" size="xs">{{ __('PARTIALLY REFUNDED') }}</x-ui.badge>
                    @elseif ($hubPayStatus === 'CANCELLED')
                        <x-ui.badge tone="crimson" size="xs">{{ __('CANCELLED') }}</x-ui.badge>
                    @elseif ($hubPayStatus !== 'PAID_SETTLED')
                        <x-ui.badge tone="amber" size="xs">{{ __('Awaiting Settlement') }}</x-ui.badge>
                    @endif

                    <span class="inline-flex items-center rounded-full bg-[#13161B] border border-white/[0.10] px-2.5 py-0.5 font-mono text-[11px] font-semibold tabular-nums text-[#A1A7B3]">
                        {{ __(':count Legs', ['count' => $sortedHubLegs->count()]) }}
                    </span>
                </div>
            </header>

            <div class="p-3.5 sm:p-4 space-y-3 min-w-0">
                @foreach ($sortedHubLegs as $leg)
                    @php
                        $hasPriorUnfinished = $sortedHubLegs
                            ->where('sequence_order', '<', $leg->sequence_order)
                            ->contains(fn ($prev) => ! in_array($prev->status, ['HANDED_OVER', 'COMPLETED'], true));
                        $nextLeg = $sortedHubLegs->first(fn ($item) => $item->sequence_order === ($leg->sequence_order + 1));
                        $canOperateBase = $isPaidShipment && ! $hubOperationalHalted && ! $booking->isExecutionHalted() && isset($profile);
                        $canDispatchLeg = $canOperateBase && $booking->hasPickupOrLegacyProgress() && ! $hasPriorUnfinished
                            && in_array($leg->status, ['PENDING', 'ASSIGNED'], true)
                            && $legExecService->canDispatchLeg($leg, $profile);
                        $isActiveOrArrived = in_array($leg->status, ['IN_TRANSIT', 'ARRIVED_HUB'], true);
                        $canSignEpod = $canOperateBase && $isActiveOrArrived && $legExecService->canSignEpodForLeg($leg, $profile);
                        $canHandoverLeg = $canOperateBase && $isActiveOrArrived && $legExecService->canHandoverLeg($leg, $profile);
                        $canHandoverAndDispatch = $canHandoverLeg && $nextLeg !== null && $legExecService->canDispatchLeg($nextLeg, $profile);
                        $segFrom = $leg->leg_type === 'FIRST_MILE' ? __('Pickup') : ($hubDir->formatHubLabel($leg->fromHub) ?: __('Pickup'));
                        $segTo = $leg->leg_type === 'LAST_MILE' ? __('Delivery') : ($hubDir->formatHubLabel($leg->toHub) ?: __('Delivery'));
                        $deskCountry = $leg->fromHub?->country_code ?? $leg->toHub?->country_code ?? __('Partner');
                        $canBroadcastGps = $canOperateBase && $leg->status === 'IN_TRANSIT' && ($canHandoverLeg || $canSignEpod || $legExecService->canDispatchLeg($leg, $profile));
                        $isActionable = $canBroadcastGps || $canDispatchLeg || $canSignEpod || $canHandoverAndDispatch || $canHandoverLeg;
                        $highlightTone = $canSignEpod ? 'emerald' : 'accent';
                    @endphp

                    <x-operator.leg-card
                        :leg="$leg"
                        :from-label="$segFrom"
                        :to-label="$segTo"
                        :actionable="$isActionable"
                        :highlight-tone="$highlightTone"
                    >
                        @if ($isActionable)
                            <x-slot:actions>
                                @if ($canBroadcastGps)
                                    <div class="w-full sm:w-auto flex items-center gap-2">
                                        <span data-gps-live-indicator class="hidden h-2.5 w-2.5 shrink-0 rounded-full bg-[#22C55E] ais-live-dot" aria-hidden="true"></span>
                                        <x-ui.button type="button" variant="secondary" size="sm" icon="crosshair" class="w-full sm:w-auto min-h-[44px]" data-gps-push-url="{{ route('operator.legs.gps-push', $leg->id, false) }}" aria-pressed="false">
                                            <span data-gps-btn-label>{{ __('Broadcast My GPS') }}</span>
                                        </x-ui.button>
                                    </div>
                                @endif
                                @if ($canDispatchLeg)
                                    <form method="POST" action="{{ route('operator.legs.dispatch', $leg->id) }}">
                                        @csrf
                                        <x-ui.button type="submit" variant="primary" size="sm" icon="send" class="w-full min-h-[44px]">
                                            {{ __('Dispatch Leg #:seq', ['seq' => $leg->sequence_order]) }}
                                        </x-ui.button>
                                    </form>
                                @elseif ($canSignEpod)
                                    <x-ui.button :href="route('operator.epod.form', $booking->id)" variant="emerald" size="sm" icon="check" class="w-full min-h-[44px]">
                                        {{ __('Sign ePOD') }}
                                    </x-ui.button>
                                @elseif ($canHandoverAndDispatch)
                                    <form method="POST" action="{{ route('operator.legs.handover-dispatch', $leg->id) }}">
                                        @csrf
                                        <x-ui.button type="submit" variant="primary" size="sm" icon="send" class="w-full min-h-[44px]">
                                            {{ __('Confirm & Dispatch Leg #:seq', ['seq' => $nextLeg->sequence_order]) }}
                                        </x-ui.button>
                                    </form>
                                    <form method="POST" action="{{ route('operator.legs.handover', $leg->id) }}">
                                        @csrf
                                        <x-ui.button type="submit" variant="secondary" size="sm" icon="check" class="w-full min-h-[44px]">
                                            {{ __('Handover Only') }}
                                        </x-ui.button>
                                    </form>
                                @elseif ($canHandoverLeg)
                                    <form method="POST" action="{{ route('operator.legs.handover', $leg->id) }}">
                                        @csrf
                                        <x-ui.button type="submit" variant="emerald" size="sm" icon="check" class="w-full min-h-[44px]">
                                            {{ __('Confirm Handover') }}
                                        </x-ui.button>
                                    </form>
                                @endif
                            </x-slot:actions>
                        @else
                            @if ($leg->status === 'FAILED')
                                <span class="font-semibold text-[#F87171]">{{ __('Exception Halted') }}</span>
                            @elseif ($leg->status === 'COMPLETED')
                                <span class="font-semibold text-[#4ADE80]">{{ __('Completed') }}</span>
                            @elseif ($hasPriorUnfinished && in_array($leg->status, ['PENDING', 'ASSIGNED'], true))
                                <span>{{ __('Awaiting prior leg') }}</span>
                            @elseif ($booking->isExecutionHalted() || $booking->shipmentLegs->contains('status', 'FAILED'))
                                <span>{{ __(str_replace('_', ' ', (string) $leg->status)) }}</span>
                            @else
                                <span>{{ __('Handled by :country Desk', ['country' => $deskCountry]) }}</span>
                            @endif
                        @endif
                    </x-operator.leg-card>
                @endforeach
            </div>
        </section>
    </div>
@endif

{{-- Corridor Milestone Feed (Live WebSocket/Polling Target) --}}
<x-ui.card :title="__('Corridor Milestone Feed')" icon="clipboard" padding="p-4">
    <div class="max-h-[340px] overflow-y-auto space-y-2.5 pr-1" data-milestone-feed="operator">
        @forelse ($booking->trackingEvents as $ev)
            <div class="rounded-xl border border-white/[0.08] bg-[#13161B] p-3 space-y-1.5">
                <div class="flex items-center justify-between gap-2">
                    <x-ui.badge :status="$ev->current_status" size="xs">{{ __(str_replace('_', ' ', (string) $ev->current_status)) }}</x-ui.badge>
                    <span class="font-mono text-[11px] tabular-nums text-[#7C8494]">
                        {{ app(\App\Modules\Shared\Services\UserTimezoneService::class)->format($ev->effectiveTimestamp(), format: 'd M, H:i T') }}
                    </span>
                </div>
                <div class="text-xs font-semibold text-[#F3F4F6] break-words">{{ $ev->event_name }}</div>
                @if ($metadata = $ev->displayMetadata(staff: true))
                    <p class="text-[11px] text-[#A1A7B3]">{{ $metadata }}</p>
                @endif
            </div>
        @empty
            <x-ui.empty-state
                icon="clipboard"
                :title="__('No events logged yet')"
                :description="__('No tracking events logged yet for this consignment.')"
            />
        @endforelse
    </div>
</x-ui.card>

{{-- Upload Receive / Condition Photo Proof --}}
@if ($isPaidShipment && !$hubOperationalHalted)
<x-ui.card :title="__('Upload Receive / Condition Photo Proof')" icon="radar" padding="p-4 sm:p-5">
    <form method="POST" action="{{ route('operator.bookings.photos.store', $booking->id) }}" enctype="multipart/form-data" class="space-y-3">
        @csrf
        <input type="hidden" name="stage" value="RECEIVE_HUB">
        <div class="space-y-1.5">
            <label for="receiveHubPhotoInput" class="fc-label text-xs">{{ __('Inspection Photo (JPEG/PNG/WebP, max 2MB)') }}</label>
            <input id="receiveHubPhotoInput" type="file" name="photo" accept="image/jpeg,image/png,image/webp" class="fc-input min-h-[44px] w-full text-xs" required>
            @error('photo')<p role="alert" class="text-xs text-crimson-glow">{{ $message }}</p>@enderror
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-12 gap-3 items-end">
            <div class="sm:col-span-8">
                <x-ui.input name="caption" :label="__('Condition Note (optional)')" :placeholder="__('e.g. Container seal intact at receiving bay')" />
            </div>
            <div class="sm:col-span-4">
                <x-ui.button type="submit" variant="secondary" size="sm" class="w-full min-h-[44px]">{{ __('Upload') }}</x-ui.button>
            </div>
        </div>
    </form>
</x-ui.card>
@endif

<x-ui.photo-gallery :photos="$booking->inspectionPhotos" role="operator" :can-delete="$isPaidShipment && !$hubOperationalHalted" />

{{-- Append Milestone Event --}}
<x-ui.card :title="__('Append Milestone Event')" icon="plus" padding="p-4 sm:p-5">
    @if ($hubOperationalHalted)
        <x-ui.alert type="info" :dismissible="false">
            {!! __('Milestone logging is locked while consignment status is :status (:payment).', ['status' => '<strong>' . e(__(str_replace('_', ' ', (string) $booking->cargo_status))) . '</strong>', 'payment' => e(__(str_replace('_', ' ', (string) $hubPayStatus)))]) !!}
        </x-ui.alert>
    @else
        <form method="POST" action="{{ route('operator.tracking.event', $booking->id) }}" class="space-y-3.5">
            @csrf
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <x-ui.input
                    name="event_name"
                    :label="__('Event Milestone Description')"
                    :placeholder="__('e.g. Cleared Customs Inspection at Gate 03')"
                    required
                />

                <x-ui.input :label="__('Milestone Status')"
                    :value="__(str_replace('_', ' ', $booking->cargo_status))" readonly />
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <x-ui.input
                    type="number"
                    step="0.0000001"
                    name="latitude"
                    :label="__('GPS Latitude')"
                    :value="$opShowOrigHub?->latitude ?? -6.1050"
                    class="font-mono tabular-nums"
                    required
                />
                <x-ui.input
                    type="number"
                    step="0.0000001"
                    name="longitude"
                    :label="__('GPS Longitude')"
                    :value="$opShowOrigHub?->longitude ?? 106.8847"
                    class="font-mono tabular-nums"
                    required
                />
            </div>

            <x-ui.button type="submit" variant="primary" size="sm" icon="plus" class="w-full min-h-[44px]">
                {{ __('Log Milestone & Broadcast Telemetry') }}
            </x-ui.button>
        </form>
    @endif
</x-ui.card>
