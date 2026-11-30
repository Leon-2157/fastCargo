@extends('layouts.dashboard')

@section('title', __('Country Operations Command'))
@section('operator-viewport-lock', '1')

@section('content')
  @php
    $isOnDuty = (bool) ($profile?->is_on_duty ?? true);
    $countryCode = strtoupper((string) ($countryCode ?? $profile?->country_code ?? 'ID'));
    $countryName = app(\App\Modules\Shared\Services\CountryDirectoryService::class)->countryName($countryCode);
    $legExecService = app(\App\Modules\Operator\Services\LegExecutionService::class);
    $tzService = app(\App\Modules\Shared\Services\UserTimezoneService::class);
    $heroCount = $pendingActionsCount ?? $stationLegs->count();
    $slaAlerts = ($slaAlerts ?? $stationLegs->filter(fn ($l): bool => in_array($l->sla_status ?? 'ON_TRACK', ['WARNING', 'BREACHED'], true)))->values();
    $breachedCount = $slaAlerts->where('sla_status', 'BREACHED')->count();
    $queueReadyCount = $queueReadyCount ?? $stationLegs->whereIn('status', ['PENDING', 'ASSIGNED'])->count();
    $queueTransitCount = $queueTransitCount ?? $stationLegs->where('status', 'IN_TRANSIT')->count();
    $queueArrivedCount = $queueArrivedCount ?? $stationLegs->where('status', 'ARRIVED_HUB')->count();
    $readyLegsCount = $readyDispatchCount ?? $queueReadyCount;
  @endphp

  <div class="w-full min-w-0 flex flex-col gap-3 lg:flex-1 lg:min-h-0">
    {{-- 2-Column Full-Height Split Workspace (Left: 68% Queue + 32% SLA/Shift | Right: 5-Card Strip + Full Map) --}}
    <div class="grid grid-cols-1 lg:grid-cols-[minmax(330px,28.5%)_minmax(0,1fr)] gap-3 lg:flex-1 lg:min-h-0 min-w-0">
      {{-- Left Operational Rail (Full Top-to-Bottom Height): 68% Queue + 32% SLA/Shift --}}
      <div class="order-2 lg:order-1 flex flex-col gap-3 min-w-0 lg:h-full lg:min-h-0">
        {{-- Top ~68%: Compact Leg Queue, Active Manifests & Completed Reports --}}
        <section
          class="lg:flex-[68_1_0%] min-h-[380px] lg:min-h-0 rounded-2xl bg-[#0B0D10] border border-white/[0.08] flex flex-col overflow-hidden min-w-0"
          aria-label="{{ __('Actionable queue strip') }}"
        >
          <div class="shrink-0 px-3 py-2.5 border-b border-white/[0.07] flex items-center gap-1.5 overflow-x-auto op-thin-scroll" role="tablist">
            <button
              type="button"
              role="tab"
              data-op-tab="legs"
              aria-selected="true"
              class="min-h-[34px] rounded-full border border-[#1A73FF] bg-[#1A73FF] px-3 py-1 text-xs font-semibold text-white shadow-[0_4px_14px_-4px_rgba(26,115,255,0.55)] cursor-pointer transition whitespace-nowrap focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF]"
            >
              {{ __('Legs') }} ({{ $stationLegs->count() }})
            </button>
            <button
              type="button"
              role="tab"
              data-op-tab="manifests"
              aria-selected="false"
              class="min-h-[34px] rounded-full border border-white/[0.10] bg-[#13161B] px-3 py-1 text-xs font-semibold text-[#C6CCD6] hover:text-white hover:border-white/[0.22] cursor-pointer transition whitespace-nowrap focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF]"
            >
              {{ __('Manifests') }} ({{ $recentManifests->count() }})
            </button>
            <button
              type="button"
              role="tab"
              data-op-tab="reports"
              aria-selected="false"
              class="min-h-[34px] rounded-full border border-white/[0.10] bg-[#13161B] px-3 py-1 text-xs font-semibold text-[#C6CCD6] hover:text-white hover:border-white/[0.22] cursor-pointer transition whitespace-nowrap focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF]"
            >
              {{ __('Reports') }} ({{ $completedLegReports->count() }})
            </button>
            <button
              type="button"
              role="tab"
              data-op-tab="eta"
              id="eta-check-tab"
              aria-controls="eta-check-panel"
              aria-selected="false"
              class="min-h-[34px] rounded-full border border-white/[0.10] bg-[#13161B] px-3 py-1 text-xs font-semibold text-[#C6CCD6] hover:text-white hover:border-white/[0.22] cursor-pointer transition whitespace-nowrap focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF]"
            >
              {{ __('eta_check.title') }} ({{ $etaChecks->total() }})
            </button>
          </div>

          {{-- Tab Panel 1: Compact 2-Line Leg Dispatch Cards --}}
          <div data-op-panel="legs" class="flex-1 min-h-0 flex flex-col">
            <div class="shrink-0 px-3 py-2 border-b border-white/[0.07] bg-[#0D1015] flex items-center gap-2 overflow-x-auto op-thin-scroll" role="group" aria-label="{{ __('Filter leg dispatch queue') }}">
              <input
                id="bulkSelectAllLegs"
                type="checkbox"
                aria-label="{{ __('Select all legs') }}"
                class="h-4 w-4 shrink-0 rounded border-white/25 bg-[#13161B] text-[#1A73FF] focus:ring-[#1A73FF] cursor-pointer"
              >
              <button
                type="button"
                data-leg-status-filter="all"
                aria-pressed="true"
                class="min-h-[28px] rounded-full border border-[#1A73FF] bg-[#1A73FF] px-2.5 py-0.5 text-[11px] font-semibold text-white cursor-pointer transition whitespace-nowrap focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF]"
              >
                {{ __('All') }}
              </button>
              <button
                type="button"
                data-leg-status-filter="ready"
                aria-pressed="false"
                class="min-h-[28px] rounded-full border border-white/[0.10] bg-[#13161B] px-2.5 py-0.5 text-[11px] font-semibold text-[#C6CCD6] hover:text-white hover:border-white/[0.22] cursor-pointer transition whitespace-nowrap focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF]"
              >
                {{ __('Ready') }}
              </button>
              <button
                type="button"
                data-leg-status-filter="arrived"
                aria-pressed="false"
                class="min-h-[28px] rounded-full border border-white/[0.10] bg-[#13161B] px-2.5 py-0.5 text-[11px] font-semibold text-[#C6CCD6] hover:text-white hover:border-white/[0.22] cursor-pointer transition whitespace-nowrap focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF]"
              >
                {{ __('Arrived') }}
              </button>
              <button
                type="button"
                data-leg-status-filter="transit"
                aria-pressed="false"
                class="min-h-[28px] rounded-full border border-white/[0.10] bg-[#13161B] px-2.5 py-0.5 text-[11px] font-semibold text-[#C6CCD6] hover:text-white hover:border-white/[0.22] cursor-pointer transition whitespace-nowrap focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF]"
              >
                {{ __('In Transit') }}
              </button>
            </div>

            <div class="flex-1 min-h-0 overflow-y-auto divide-y divide-white/[0.06] op-thin-scroll">
              @forelse ($stationLegs as $leg)
                @php
                  $booking = $leg->cargoBooking;
                  $isPaid = $booking?->invoices?->contains('payment_status', 'PAID_SETTLED') ?? false;
                  $isBookingBlocked = $booking === null
                      || $booking->isExecutionHalted()
                      || ($booking->escrowLedger?->isFrozenOrRefunded() ?? false)
                      || $booking->shipmentLegs->contains('status', 'FAILED');
                  $hasPriorUnfinished = $booking?->shipmentLegs
                      ->where('sequence_order', '<', $leg->sequence_order)
                      ->contains(fn ($prev): bool => ! in_array($prev->status, ['HANDED_OVER', 'COMPLETED'], true)) ?? false;
                  $canOriginDispatch = ! $isBookingBlocked && $leg->cargoBooking?->hasPickupOrLegacyProgress() && ! $hasPriorUnfinished && $profile !== null && $legExecService->canDispatchLeg($leg, $profile);
                  $canDispatchThisLeg = $isPaid && $canOriginDispatch;
                  $canHandoverThisLeg = $isPaid && ! $isBookingBlocked && $profile !== null && $legExecService->canHandoverLeg($leg, $profile);
                  $canSignEpodThisLeg = $isPaid && ! $isBookingBlocked && $profile !== null && $legExecService->canSignEpodForLeg($leg, $profile);
                  $canBulkDispatch = in_array($leg->status, ['PENDING', 'ASSIGNED'], true) && $canDispatchThisLeg;
                  $canBulkReceive = in_array($leg->status, ['IN_TRANSIT', 'ARRIVED_HUB'], true) && $canHandoverThisLeg;
                  $canBulkAssign = in_array($leg->status, ['PENDING', 'ASSIGNED'], true)
                      && $leg->manifest_id === null
                      && ! $leg->isLocalDeliveryStep()
                      && $canDispatchThisLeg;
                  $isBulkEligible = $canBulkDispatch || $canBulkReceive || $canBulkAssign;
                  $filterBucket = match (true) {
                      $canBulkDispatch => 'ready',
                      $leg->status === 'ARRIVED_HUB' => 'arrived',
                      $leg->status === 'IN_TRANSIT' => 'transit',
                      default => 'blocked',
                  };
                @endphp
                <article
                  data-leg-filter-bucket="{{ $filterBucket }}"
                  data-waybill="{{ $booking?->tracking_number }}"
                  class="px-3 py-2.5 hover:bg-white/[0.035] transition space-y-1.5 min-w-0"
                >
                  <div class="flex items-center justify-between gap-2 min-w-0">
                    <div class="flex items-center gap-2 min-w-0">
                      @if ($isBulkEligible)
                        <input
                          type="checkbox"
                          value="{{ $leg->id }}"
                          data-bulk-leg-checkbox
                          data-bulk-can-dispatch="{{ $canBulkDispatch ? '1' : '0' }}"
                          data-bulk-can-receive="{{ $canBulkReceive ? '1' : '0' }}"
                          data-bulk-can-assign="{{ $canBulkAssign ? '1' : '0' }}"
                          data-bulk-origin="{{ $leg->from_hub_id }}"
                          data-bulk-destination="{{ $leg->to_hub_id }}"
                          data-bulk-mode="{{ $leg->transport_mode }}"
                          data-bulk-cargo-type="{{ $booking?->cargo_type }}"
                          aria-label="{{ __('Select leg :tracking', ['tracking' => $booking?->tracking_number]) }}"
                          class="h-4 w-4 shrink-0 rounded border-white/25 bg-[#13161B] text-[#1A73FF] focus:ring-[#1A73FF] cursor-pointer"
                        >
                      @else
                        <span class="inline-block h-4 w-4 shrink-0" aria-hidden="true"></span>
                      @endif
                      <button
                        type="button"
                        class="font-mono text-[13px] font-bold text-[#60A5FA] hover:text-[#93C5FD] hover:underline cursor-pointer tabular-nums truncate"
                        data-cockpit-focus-map="operatorCockpitMap"
                        data-cockpit-layer="cargo"
                        data-cockpit-item-id="{{ $booking?->id }}"
                      >
                        {{ $booking?->tracking_number ?? '-' }}
                      </button>
                    </div>

                    <div class="flex items-center gap-1 shrink-0">
                      @if (($leg->sla_status ?? 'ON_TRACK') === 'BREACHED')
                        <span class="h-2 w-2 rounded-full bg-[#EF4444]" title="{{ __('SLA BREACHED') }}" aria-label="{{ __('SLA BREACHED') }}"></span>
                      @elseif (($leg->sla_status ?? 'ON_TRACK') === 'WARNING')
                        <span class="h-2 w-2 rounded-full bg-[#F59E0B]" title="{{ __('SLA WARNING') }}" aria-label="{{ __('SLA WARNING') }}"></span>
                      @endif
                      <x-ui.badge :status="$leg->status" size="xs">{{ __(str_replace('_', ' ', (string) $leg->status)) }}</x-ui.badge>
                    </div>
                  </div>

                  <div class="flex items-center justify-between gap-2 pl-6 min-w-0">
                    <div class="min-w-0">
                      <div class="flex items-center gap-2 min-w-0">
                        <span class="font-mono text-xs font-semibold text-[#E5E7EB] truncate">
                          {{ $leg->from_hub_id ?? 'PIN' }} &rarr; {{ $leg->to_hub_id ?? 'PIN' }}
                        </span>
                        @if ($booking)
                          <a
                            href="{{ route('operator.bookings.show', $booking->id) }}"
                            class="text-[11px] font-medium text-[#93C5FD] hover:text-white underline-offset-2 hover:underline shrink-0"
                          >
                            {{ __('Inspect') }}
                          </a>
                        @endif
                      </div>
                      <div class="text-[11px] text-[#A1A7B3] truncate">
                        {{ __('Leg #:seq', ['seq' => $leg->sequence_order]) }} &middot; {{ __($leg->transport_mode) }}
                        @if ($isPaid)
                          &middot; <span class="text-[#4ADE80] font-semibold">{{ __('PAID') }}</span>
                        @endif
                      </div>
                    </div>

                    <div class="flex items-center gap-1.5 shrink-0">
                      @if ($leg->status === 'IN_TRANSIT')
                        <button
                          type="button"
                          class="h-8 px-2.5 inline-flex items-center gap-1 rounded-full border border-white/[0.14] bg-[#13161B] text-[11px] font-semibold text-[#E5E7EB] hover:border-[#1A73FF]/60 hover:bg-[#1A1E26] transition cursor-pointer"
                          data-gps-push-url="{{ route('operator.legs.gps-push', $leg->id, false) }}"
                          aria-pressed="false"
                          title="{{ __('Broadcast My GPS') }}"
                        >
                          <span data-gps-live-indicator class="hidden h-1.5 w-1.5 rounded-full bg-[#22C55E] ais-live-dot" aria-hidden="true"></span>
                          <x-icon name="crosshair" :size="12" class="text-[#60A5FA]" />
                          <span data-gps-btn-label>GPS</span>
                        </button>
                      @endif

                      @if (in_array($leg->status, ['PENDING', 'ASSIGNED'], true) && $canOriginDispatch)
                        @if ($isPaid)
                          <form method="POST" action="{{ route('operator.legs.dispatch', $leg->id) }}" class="inline-block">
                            @csrf
                            <button
                              type="submit"
                              class="h-8 inline-flex items-center gap-1.5 rounded-full bg-[#1A73FF] hover:bg-[#1461DB] px-3 text-xs font-semibold text-white shadow-[0_4px_12px_-4px_rgba(26,115,255,0.6)] transition cursor-pointer whitespace-nowrap focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF]"
                            >
                              <x-icon name="send" :size="12" />
                              <span>{{ __('Dispatch') }}</span>
                            </button>
                          </form>
                        @else
                          <x-ui.badge tone="amber" size="xs">{{ __('Awaiting Payment') }}</x-ui.badge>
                        @endif
                      @elseif (in_array($leg->status, ['PENDING', 'ASSIGNED'], true) && $hasPriorUnfinished)
                        <span class="text-[11px] font-medium text-[#A1A7B3] whitespace-nowrap">{{ __('Awaiting prior leg') }}</span>
                      @elseif (in_array($leg->status, ['IN_TRANSIT', 'ARRIVED_HUB'], true) && $canSignEpodThisLeg)
                        <a
                          href="{{ route('operator.epod.form', $leg->cargo_booking_id) }}"
                          class="h-8 inline-flex items-center gap-1.5 rounded-full bg-[#22C55E] hover:bg-[#34D399] px-3 text-xs font-bold text-[#041E0F] transition whitespace-nowrap focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#22C55E]"
                        >
                          <x-icon name="check" :size="12" />
                          <span>{{ __('Sign ePOD') }}</span>
                        </a>
                      @elseif (in_array($leg->status, ['IN_TRANSIT', 'ARRIVED_HUB'], true) && $canHandoverThisLeg)
                        <form method="POST" action="{{ route('operator.legs.handover', $leg->id) }}" class="inline-block">
                          @csrf
                          <button
                            type="submit"
                            class="h-8 inline-flex items-center gap-1.5 rounded-full bg-[#22C55E] hover:bg-[#34D399] px-3 text-xs font-bold text-[#041E0F] transition cursor-pointer whitespace-nowrap focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#22C55E]"
                          >
                            <x-icon name="check" :size="12" />
                            <span>{{ __('Confirm Handover') }}</span>
                          </button>
                        </form>
                      @endif
                    </div>
                  </div>
                </article>
              @empty
                <div class="p-4">
                  <x-ui.empty-state
                    icon="route"
                    :title="__('No pending multi-leg dispatches')"
                    :description="__('Station leg dispatch and handover tasks appear here once paid consignments enter your hub.')"
                  />
                </div>
              @endforelse

              @if ($stationLegs->isNotEmpty())
                <div id="legFilterEmptyRow" class="hidden p-4">
                  <x-ui.empty-state
                    icon="route"
                    :title="__('No legs match this status filter')"
                    :description="__('Select another status pill above to inspect remaining station legs.')"
                  />
                </div>
              @endif
            </div>
          </div>

          <div id="eta-check-panel" data-op-panel="eta" role="tabpanel" aria-labelledby="eta-check-tab" class="hidden flex-1 min-h-0 flex flex-col">
            <div class="flex-1 min-h-0 overflow-y-auto divide-y divide-white/[0.06] op-thin-scroll">
              @forelse ($etaChecks as $etaBooking)
                <article class="p-3 space-y-1.5" data-eta-check-shipment="{{ $etaBooking->id }}">
                  <a href="{{ route('operator.bookings.eta.edit', $etaBooking->id) }}" class="inline-flex min-h-[44px] items-center text-sm font-semibold text-[#60A5FA] underline">
                    {{ $etaBooking->tracking_number }}
                  </a>
                  <p class="text-xs text-[#C6CCD6]">
                    {{ __('eta_check.scheduled_arrival') }}
                    {{ $tzService->format($etaBooking->departureSummary()['scheduled_linehaul_arrival_at'], $user, 'd M H:i T') }}
                  </p>
                </article>
              @empty
                <p class="p-4 text-sm text-[#C6CCD6]">{{ __('eta_check.empty') }}</p>
              @endforelse
            </div>
            @if ($etaChecks->hasPages())
              <div class="shrink-0 p-3 border-t border-white/[0.07]">{{ $etaChecks->onEachSide(0)->links() }}</div>
            @endif
          </div>

          {{-- Tab Panel 2: Compact Active Manifests --}}
          <div data-op-panel="manifests" class="hidden flex-1 min-h-0 flex flex-col">
            <div class="flex-1 min-h-0 overflow-y-auto divide-y divide-white/[0.06] op-thin-scroll">
              @forelse ($recentManifests as $m)
                <article class="px-3 py-2.5 hover:bg-white/[0.035] transition space-y-1.5 min-w-0">
                  <div class="flex items-center justify-between gap-2 min-w-0">
                    <button
                      type="button"
                      class="font-mono text-[13px] font-bold text-[#60A5FA] hover:text-[#93C5FD] hover:underline cursor-pointer tabular-nums truncate"
                      data-cockpit-focus-map="operatorCockpitMap"
                      data-cockpit-layer="manifest"
                      data-cockpit-item-id="{{ $m->id }}"
                    >
                      {{ $m->manifest_number }}
                    </button>
                    <x-ui.badge :status="$m->status" size="xs" dot>{{ __(str_replace('_', ' ', (string) $m->status)) }}</x-ui.badge>
                  </div>
                  <div class="flex items-center justify-between gap-2 min-w-0">
                    <div class="min-w-0">
                      <div class="font-mono text-xs font-semibold text-[#E5E7EB] truncate">
                        {{ $m->originPort->id ?? '-' }} &rarr; {{ $m->destinationPort->id ?? '-' }}
                        <span class="text-[#A1A7B3] font-normal">({{ $m->departure_eta ? $tzService->format($m->departure_eta, $user, 'd M H:i') : __('TBD') }})</span>
                      </div>
                      <div class="text-[11px] text-[#A1A7B3] truncate">{{ $m->vessel_or_vehicle_name }} &middot; {{ $m->voyage_number }}</div>
                    </div>
                    <a
                      href="{{ route('operator.manifests.show', $m->id, false) }}"
                      class="h-8 shrink-0 inline-flex items-center rounded-full border border-white/[0.14] bg-[#13161B] hover:border-[#1A73FF]/60 hover:bg-[#1A1E26] px-3 text-xs font-semibold text-[#F3F4F6] transition"
                    >
                      {{ __('Manage') }}
                    </a>
                  </div>
                </article>
              @empty
                <div class="p-4">
                  <x-ui.empty-state
                    icon="ship"
                    :title="__('No active voyage manifests')"
                    :description="__('Create a new voyage manifest to prepare station departure.')"
                  />
                </div>
              @endforelse
            </div>
            <div class="shrink-0 px-3 py-2 border-t border-white/[0.07] bg-[#0D1015] flex justify-end">
              <a
                href="{{ route('operator.manifests.index') }}"
                class="text-xs font-semibold text-[#60A5FA] hover:text-[#93C5FD] hover:underline"
              >
                {{ __('All Manifests') }} &rarr;
              </a>
            </div>
          </div>

          {{-- Tab Panel 3: Compact Automated Leg Completion Reports --}}
          <div data-op-panel="reports" class="hidden flex-1 min-h-0 flex flex-col">
            <div class="shrink-0 px-3 py-2 border-b border-white/[0.07] bg-[#0D1015]">
              <h3 class="text-xs font-semibold text-[#F3F4F6]">
                {{ __('Automated Leg Completion Reports (:count)', ['count' => $completedLegReports->count()]) }}
              </h3>
            </div>
            <div class="flex-1 min-h-0 overflow-y-auto divide-y divide-white/[0.06] op-thin-scroll">
              @forelse ($completedLegReports as $reportLeg)
                @php $reportBooking = $reportLeg->cargoBooking; @endphp
                <article class="px-3 py-2.5 hover:bg-white/[0.035] transition space-y-1 min-w-0">
                  <div class="flex items-center justify-between gap-2 min-w-0">
                    @if ($reportBooking)
                      <a
                        href="{{ route('operator.bookings.show', $reportBooking->id) }}"
                        class="font-mono text-[13px] font-bold text-[#60A5FA] hover:text-[#93C5FD] hover:underline tabular-nums truncate"
                      >
                        {{ $reportBooking->tracking_number }}
                      </a>
                    @else
                      <span class="font-mono text-[13px] font-semibold text-[#A1A7B3]">-</span>
                    @endif
                    <x-ui.badge tone="cyan" size="xs">{{ __($reportLeg->transport_mode) }}</x-ui.badge>
                  </div>
                  <div class="flex items-center justify-between gap-2 text-xs min-w-0">
                    <span class="font-mono text-[#E5E7EB] truncate">
                      #{{ $reportLeg->sequence_order }} &middot; {{ $reportLeg->from_hub_id ?? 'PIN' }} &rarr; {{ $reportLeg->to_hub_id ?? 'PIN' }}
                    </span>
                    <span class="font-mono text-[11px] text-[#A1A7B3] tabular-nums shrink-0">
                      {{ $reportLeg->handed_over_at ? $tzService->format($reportLeg->handed_over_at, $user, 'd M H:i') : '-' }}
                    </span>
                  </div>
                </article>
              @empty
                <div class="p-4">
                  <x-ui.empty-state
                    icon="clipboard"
                    :title="__('No completed route reports yet')"
                    :description="__('Leg handover completions will appear here automatically.')"
                  />
                </div>
              @endforelse
            </div>
          </div>
        </section>

        {{-- Bottom ~32%: Lengthened Dense SLA & Alerts + Shift Handover Watchlist (Flush with Map Bottom) --}}
        <aside
          class="lg:flex-[32_1_0%] min-h-[210px] lg:min-h-0 rounded-2xl bg-[#0B0D10] border border-white/[0.08] flex flex-col overflow-hidden min-w-0"
          aria-label="{{ __('Station watchlist and shift handover') }}"
        >
          <div class="shrink-0 px-3 py-2 border-b border-white/[0.07] flex items-center gap-1.5 overflow-x-auto op-thin-scroll" role="tablist">
            <button
              type="button"
              role="tab"
              data-op-watch-tab="sla"
              aria-selected="true"
              class="min-h-[30px] rounded-full border border-[#1A73FF] bg-[#1A73FF] px-3 py-0.5 text-xs font-semibold text-white shadow-[0_4px_14px_-4px_rgba(26,115,255,0.55)] cursor-pointer transition whitespace-nowrap focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF]"
            >
              {{ __('SLA & Alerts (:count)', ['count' => $slaAlerts->count()]) }}
            </button>
            <button
              type="button"
              role="tab"
              data-op-watch-tab="departures"
              aria-selected="false"
              class="min-h-[30px] rounded-full border border-white/[0.10] bg-[#13161B] px-3 py-0.5 text-xs font-semibold text-[#C6CCD6] hover:text-white hover:border-white/[0.22] cursor-pointer transition whitespace-nowrap focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF]"
            >
              {{ __('Shift Handover') }}
            </button>
            <button
              type="button"
              role="tab"
              data-op-watch-tab="quality"
              aria-selected="false"
              class="min-h-[30px] rounded-full border border-white/[0.10] bg-[#13161B] px-3 py-0.5 text-xs font-semibold text-[#C6CCD6] hover:text-white hover:border-white/[0.22] cursor-pointer transition whitespace-nowrap focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF]"
            >
              {{ __('Hub Quality') }}
            </button>
          </div>

          <div data-op-watch-panel="sla" class="flex-1 min-h-0 overflow-y-auto p-2.5 2xl:p-3 op-thin-scroll">
            @if ($slaAlerts->isNotEmpty())
              <div class="space-y-2">
                @foreach ($slaAlerts as $alertLeg)
                  @php
                    $alertBooking = $alertLeg->cargoBooking;
                    $isBreached = ($alertLeg->sla_status ?? 'ON_TRACK') === 'BREACHED';
                  @endphp
                  <div class="rounded-xl bg-[#13161B] border {{ $isBreached ? 'border-[#EF4444]/40' : 'border-[#F59E0B]/35' }} px-3 py-2 flex items-center justify-between gap-2 min-w-0">
                    <div class="flex items-center gap-2 min-w-0">
                      <span class="h-2 w-2 rounded-full shrink-0 {{ $isBreached ? 'bg-[#EF4444]' : 'bg-[#F59E0B]' }}" aria-hidden="true"></span>
                      <div class="min-w-0">
                        <button
                          type="button"
                          class="font-mono text-xs font-bold text-[#F3F4F6] hover:text-[#60A5FA] hover:underline cursor-pointer tabular-nums truncate block max-w-full"
                          data-cockpit-focus-map="operatorCockpitMap"
                          data-cockpit-layer="cargo"
                          data-cockpit-item-id="{{ $alertBooking?->id }}"
                        >
                          {{ $alertBooking?->tracking_number ?? '-' }}
                        </button>
                        <p class="font-mono text-[11px] text-[#A1A7B3] truncate">
                          {{ $alertLeg->from_hub_id ?? 'PIN' }} &rarr; {{ $alertLeg->to_hub_id ?? 'PIN' }}
                        </p>
                      </div>
                    </div>
                    <x-ui.badge :tone="$isBreached ? 'crimson' : 'amber'" size="xs">
                      {{ $isBreached ? __('SLA BREACHED') : __('SLA WARNING') }}
                    </x-ui.badge>
                  </div>
                @endforeach

                @if ($openIncidentsCount > 0)
                  <a
                    href="{{ route('operator.incidents.index') }}"
                    class="rounded-xl border border-[#EF4444]/40 bg-[#EF4444]/14 hover:bg-[#EF4444]/24 px-3 py-2 flex items-center justify-between gap-2 transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#EF4444]"
                  >
                    <span class="inline-flex items-center gap-2 text-xs font-semibold text-[#FCA5A5] min-w-0">
                      <x-icon name="alert" :size="14" class="shrink-0 text-[#F87171]" />
                      <span class="truncate">{{ __('Open Incidents') }}</span>
                    </span>
                    <span class="shrink-0 inline-flex items-center gap-1.5 font-mono tabular-nums text-xs font-bold text-white">
                      <span class="rounded-full bg-[#EF4444]/30 border border-[#EF4444]/50 px-2 py-0.5 leading-none">{{ $openIncidentsCount }}</span>
                      <span aria-hidden="true">&rarr;</span>
                    </span>
                  </a>
                @endif
              </div>
            @else
              <div class="min-h-full flex flex-col justify-between gap-1.5 2xl:gap-2.5">
                <div class="rounded-xl bg-[#13161B] border border-[#22C55E]/25 px-2.5 py-1.5 min-[1400px]:px-3 min-[1400px]:py-2 2xl:py-3 space-y-0.5 2xl:space-y-1">
                  <div class="flex items-center justify-between gap-1.5 min-w-0">
                    <div class="flex items-center gap-1.5 min-w-0">
                      <span class="h-2 w-2 2xl:h-2.5 2xl:w-2.5 rounded-full bg-[#22C55E] shrink-0" aria-hidden="true"></span>
                      <p class="text-xs 2xl:text-[15px] font-bold text-[#F3F4F6] leading-tight truncate">{{ __('All station legs within SLA') }}</p>
                    </div>
                    <span class="shrink-0 inline-flex items-center rounded-full border border-[#22C55E]/35 bg-[#22C55E]/14 px-1.5 py-0.5 font-mono text-[10px] font-semibold text-[#4ADE80] whitespace-nowrap">
                      {{ __('ON TRACK') }}
                    </span>
                  </div>
                  <p class="text-[11px] 2xl:text-xs text-[#A1A7B3] leading-snug line-clamp-1 [@media(min-height:820px)]:line-clamp-none">
                    {{ __('No SLA warnings or breaches detected in the current station queue.') }}
                  </p>
                </div>

                <dl class="grid grid-cols-3 gap-1.5 2xl:gap-2 min-w-0">
                  <div class="rounded-xl bg-[#13161B] border border-white/[0.07] px-2.5 py-1.5 2xl:py-2.5 min-w-0">
                    <dt class="text-[11px] font-semibold text-[#A1A7B3] truncate">{{ __('Ready') }}</dt>
                    <dd class="mt-0.5 font-mono tabular-nums text-base min-[1400px]:text-lg 2xl:text-2xl font-bold text-[#60A5FA] leading-none">{{ $queueReadyCount }}</dd>
                  </div>
                  <div class="rounded-xl bg-[#13161B] border border-white/[0.07] px-2.5 py-1.5 2xl:py-2.5 min-w-0">
                    <dt class="text-[11px] font-semibold text-[#A1A7B3] truncate">{{ __('Transit') }}</dt>
                    <dd class="mt-0.5 font-mono tabular-nums text-base min-[1400px]:text-lg 2xl:text-2xl font-bold text-[#FBBF24] leading-none">{{ $queueTransitCount }}</dd>
                  </div>
                  <div class="rounded-xl bg-[#13161B] border border-white/[0.07] px-2.5 py-1.5 2xl:py-2.5 min-w-0">
                    <dt class="text-[11px] font-semibold text-[#A1A7B3] truncate">{{ __('Arrived') }}</dt>
                    <dd class="mt-0.5 font-mono tabular-nums text-base min-[1400px]:text-lg 2xl:text-2xl font-bold text-[#4ADE80] leading-none">{{ $queueArrivedCount }}</dd>
                  </div>
                </dl>

                <a
                  href="{{ route('operator.incidents.index') }}"
                  class="rounded-xl border {{ $openIncidentsCount > 0 ? 'border-[#EF4444]/40 bg-[#EF4444]/14 hover:bg-[#EF4444]/24 focus-visible:ring-[#EF4444]' : 'border-white/[0.08] bg-[#13161B] hover:border-white/[0.18] focus-visible:ring-[#1A73FF]' }} px-2.5 py-1.5 min-[1400px]:px-3 min-[1400px]:py-2 2xl:py-2.5 flex items-center justify-between gap-2 transition focus-visible:outline-none focus-visible:ring-2"
                >
                  <span class="inline-flex items-center gap-2 text-xs 2xl:text-[13px] font-semibold {{ $openIncidentsCount > 0 ? 'text-[#FCA5A5]' : 'text-[#C6CCD6]' }} min-w-0">
                    <x-icon name="alert" :size="14" class="shrink-0 {{ $openIncidentsCount > 0 ? 'text-[#F87171]' : 'text-[#8E96A5]' }}" />
                    <span class="truncate">{{ __('Open Incidents') }}</span>
                  </span>
                  <span class="shrink-0 inline-flex items-center gap-1.5 font-mono tabular-nums text-xs 2xl:text-sm font-bold text-white">
                    <span class="rounded-full {{ $openIncidentsCount > 0 ? 'bg-[#EF4444]/30 border border-[#EF4444]/50' : 'bg-white/[0.06] border border-white/[0.12] text-[#C6CCD6]' }} px-2 py-0.5 leading-none">{{ $openIncidentsCount }}</span>
                    <span aria-hidden="true">&rarr;</span>
                  </span>
                </a>
              </div>
            @endif
          </div>

          <div data-op-watch-panel="departures" class="hidden flex-1 min-h-0 overflow-y-auto p-3 space-y-2.5 op-thin-scroll">
            @include('operator.dashboard.shift-handover')
            <x-warehouse.departures :departures="$upcomingDepartures" />
          </div>

          <div data-op-watch-panel="quality" class="hidden flex-1 min-h-0 overflow-y-auto p-3 op-thin-scroll">
            @php
              $hubScorecard = $scorecard ?? app(\App\Modules\Shared\Services\HubQualityScorecard::class)->summarize($countryCode);
            @endphp
            <x-shipment.hub-quality :scorecard="$hubScorecard" />
          </div>
        </aside>
      </div>

      {{-- Right 71.5%: 5-Card Compact Command Strip (2:1:1:1:1) Directly Above Full-Bleed Glassmorphism Map --}}
      <div class="order-1 lg:order-2 flex flex-col gap-3 min-w-0 lg:h-full lg:min-h-0">
        <section
          class="grid grid-cols-2 sm:grid-cols-3 xl:grid-cols-6 gap-2.5 shrink-0 items-stretch min-w-0"
          aria-label="{{ __('Country command overview and pending actions') }}"
        >
          {{-- Card #1 (2 cols): Compact National Operations Command + Pending Actions --}}
          <header class="col-span-2 sm:col-span-3 xl:col-span-2 op-hero-mesh rounded-2xl border border-white/[0.08] px-2.5 py-2 min-[1400px]:px-3 2xl:px-4 2xl:py-2.5 flex items-center justify-between gap-2 min-w-0">
            <h1 class="sr-only">{{ __('National Operations Command (:country)', ['country' => $countryName]) }}</h1>
            <div class="min-w-0 flex-1 flex flex-col justify-between gap-1.5">
              <p class="font-display text-xs min-[1400px]:text-[13px] 2xl:text-[15px] font-bold tracking-tight text-[#F3F4F6] leading-tight whitespace-nowrap">
                {{ __('Ops Command (:code)', ['code' => $countryCode]) }}
              </p>
              <div class="flex flex-wrap items-center gap-1.5 min-w-0">
                <x-ui.badge :tone="$isOnDuty ? 'emerald' : 'slate'" size="xs" dot>
                  {{ $isOnDuty ? __('ON DUTY') : __('OFF DUTY') }}
                </x-ui.badge>
                <span class="font-mono text-[10px] 2xl:text-[11px] font-semibold text-[#9BA3B2] whitespace-nowrap">
                  {{ $profile->employee_id ?? 'ON-'.$countryCode.'-001' }}
                </span>
              </div>
            </div>

            <div class="shrink-0 pl-2.5 border-l border-white/[0.10] flex flex-col items-end justify-between gap-1 text-right">
              <span class="font-mono tabular-nums text-2xl 2xl:text-[32px] font-bold tracking-tight text-[#F3F4F6] leading-none">
                {{ $heroCount }}
              </span>
              <div class="flex flex-col items-end gap-0.5">
                <span class="text-[10px] font-semibold text-[#A1A7B3] leading-none whitespace-nowrap">{{ __('Pending Actions') }}</span>
                @if ($slaAlerts->isNotEmpty())
                  <span class="inline-flex items-center rounded-full border px-1.5 py-0.5 font-mono text-[10px] font-semibold tabular-nums whitespace-nowrap {{ $breachedCount > 0 ? 'bg-[#EF4444]/16 text-[#F87171] border-[#EF4444]/40' : 'bg-[#F59E0B]/16 text-[#FBBF24] border-[#F59E0B]/40' }}">
                    {{ __(':count SLA alerts', ['count' => $slaAlerts->count()]) }}
                  </span>
                @else
                  <span class="inline-flex items-center rounded-full border border-[#22C55E]/40 bg-[#22C55E]/16 px-1.5 py-0.5 font-mono text-[10px] font-semibold tabular-nums text-[#4ADE80] whitespace-nowrap">
                    {{ __(':count ready', ['count' => $readyLegsCount]) }}
                  </span>
                @endif
              </div>
            </div>
          </header>

          {{-- Card #2: Active Hubs --}}
          <a
            href="{{ route('operator.maps.hubs') }}"
            class="rounded-2xl bg-[#0B0D10] border border-[#1A73FF]/40 hover:border-[#1A73FF]/75 hover:bg-[#11151C] px-2.5 py-2 2xl:px-3.5 2xl:py-2.5 flex flex-col justify-between gap-1.5 min-w-0 transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF]"
          >
            <div class="flex items-start justify-between gap-1.5 min-w-0">
              <span class="text-[11px] 2xl:text-[13px] font-semibold text-[#D5DBE4] leading-tight break-words">{{ __('Active Hubs') }}</span>
              <span class="inline-flex h-6 w-6 2xl:h-8 2xl:w-8 shrink-0 items-center justify-center rounded-lg 2xl:rounded-xl border border-[#1A73FF]/35 bg-[#1A73FF]/14 text-[#60A5FA]">
                <x-icon name="globe" :size="14" />
              </span>
            </div>
            <div class="flex flex-wrap items-baseline justify-between gap-1 min-w-0">
              <div class="flex items-baseline gap-1 min-w-0">
                <span class="font-mono tabular-nums text-2xl 2xl:text-[32px] font-bold tracking-tight text-[#F3F4F6] leading-none">{{ $activeHubsCount ?? 0 }}</span>
                <span class="font-mono text-[11px] 2xl:text-xs font-semibold text-[#8E96A5]">{{ $countryCode }}</span>
              </div>
              @if (($pendingHubsCount ?? 0) > 0)
                <span class="inline-flex items-center rounded-full border border-[#F59E0B]/40 bg-[#F59E0B]/14 px-1.5 py-0.5 font-mono text-[10px] font-semibold text-[#FBBF24] whitespace-nowrap">
                  {{ __(':count proposals', ['count' => $pendingHubsCount]) }}
                </span>
              @endif
            </div>
          </a>

          {{-- Card #3: Pending Bookings --}}
          <a
            href="{{ route('operator.bookings.index', ['status' => 'DRAFT']) }}"
            class="rounded-2xl bg-[#0B0D10] border border-[#F59E0B]/35 hover:border-[#F59E0B]/70 hover:bg-[#11151C] px-2.5 py-2 2xl:px-3.5 2xl:py-2.5 flex flex-col justify-between gap-1.5 min-w-0 transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF]"
          >
            <div class="flex items-start justify-between gap-1.5 min-w-0">
              <span class="text-[11px] 2xl:text-[13px] font-semibold text-[#D5DBE4] leading-tight break-words">{{ __('Pending Bookings') }}</span>
              <span class="inline-flex h-6 w-6 2xl:h-8 2xl:w-8 shrink-0 items-center justify-center rounded-lg 2xl:rounded-xl border border-[#F59E0B]/35 bg-[#F59E0B]/14 text-[#FBBF24]">
                <x-icon name="box" :size="14" />
              </span>
            </div>
            <span class="font-mono tabular-nums text-2xl 2xl:text-[32px] font-bold tracking-tight text-[#F3F4F6] leading-none">{{ $pendingApprovalsCount }}</span>
          </a>

          {{-- Card #4: Active Manifests --}}
          <a
            href="{{ route('operator.manifests.index') }}"
            class="rounded-2xl bg-[#0B0D10] border border-[#1A73FF]/35 hover:border-[#1A73FF]/70 hover:bg-[#11151C] px-2.5 py-2 2xl:px-3.5 2xl:py-2.5 flex flex-col justify-between gap-1.5 min-w-0 transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF]"
          >
            <div class="flex items-start justify-between gap-1.5 min-w-0">
              <span class="text-[11px] 2xl:text-[13px] font-semibold text-[#D5DBE4] leading-tight break-words">{{ __('Active Manifests') }}</span>
              <span class="inline-flex h-6 w-6 2xl:h-8 2xl:w-8 shrink-0 items-center justify-center rounded-lg 2xl:rounded-xl border border-[#1A73FF]/35 bg-[#1A73FF]/14 text-[#60A5FA]">
                <x-icon name="clipboard" :size="14" />
              </span>
            </div>
            <span class="font-mono tabular-nums text-2xl 2xl:text-[32px] font-bold tracking-tight text-[#F3F4F6] leading-none">{{ $activeManifestsCount }}</span>
          </a>

          {{-- Card #5: Open Incidents --}}
          <a
            href="{{ route('operator.incidents.index') }}"
            class="rounded-2xl bg-[#0B0D10] border {{ $openIncidentsCount > 0 ? 'border-[#EF4444]/40 hover:border-[#EF4444]/75' : 'border-white/[0.10] hover:border-white/[0.22]' }} hover:bg-[#11151C] px-2.5 py-2 2xl:px-3.5 2xl:py-2.5 flex flex-col justify-between gap-1.5 min-w-0 transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF]"
          >
            <div class="flex items-start justify-between gap-1.5 min-w-0">
              <span class="text-[11px] 2xl:text-[13px] font-semibold text-[#D5DBE4] leading-tight break-words">{{ __('Open Incidents') }}</span>
              <span class="inline-flex h-6 w-6 2xl:h-8 2xl:w-8 shrink-0 items-center justify-center rounded-lg 2xl:rounded-xl border {{ $openIncidentsCount > 0 ? 'border-[#EF4444]/35 bg-[#EF4444]/14 text-[#F87171]' : 'border-white/[0.10] bg-white/[0.04] text-[#A1A7B3]' }}">
                <x-icon name="alert" :size="14" />
              </span>
            </div>
            <span class="font-mono tabular-nums text-2xl 2xl:text-[32px] font-bold tracking-tight text-[#F3F4F6] leading-none">{{ $openIncidentsCount }}</span>
          </a>
        </section>

        {{-- Full-Height Unobstructed Map with Glassmorphism Floating Controls --}}
        <div class="min-w-0 h-[440px] sm:h-[520px] lg:flex-1 lg:min-h-0">
          <x-cockpit-map
            map-id="operatorCockpitMap"
            :overlay-controls="true"
            :title="__(':country Corridors & Manifests Map', ['country' => $countryName])"
            :payload="$mapPayload"
            :refresh-url="route('operator.dashboard.map', [], false)"
            height-class="h-full"
            class="rounded-2xl bg-[#0B0D10] border border-white/[0.08] h-full"
          />
        </div>
      </div>
    </div>

    {{-- Obsidian Floating Bulk Leg Action Bar --}}
    <div id="bulkLegActionBar" class="hidden fixed bottom-4 left-1/2 -translate-x-1/2 z-40 w-[min(94vw,780px)] rounded-2xl bg-[#0B0D10]/95 border border-[#1A73FF]/50 px-4 py-3 shadow-2xl backdrop-blur-xl">
      <form id="bulkLegActionForm" method="POST" action="{{ route('operator.legs.bulk-action', [], false) }}" class="flex flex-wrap items-center justify-between gap-2.5">
        @csrf
        <input type="hidden" name="action" id="bulkActionInput" value="mark_received">
        <div id="bulkLegHiddenInputs"></div>

        <div id="bulkActionInlineAlert" role="alert" class="hidden w-full rounded-lg border border-[#EF4444]/45 bg-[#EF4444]/15 px-3 py-1.5 text-xs font-medium text-[#FCA5A5]"></div>

        <div class="flex items-center gap-2 text-xs font-semibold text-[#F3F4F6]">
          <span class="fc-badge fc-badge-cyan font-mono tabular-nums"><span id="bulkSelectedCount">0</span> {{ __('selected') }}</span>
        </div>

        <div class="flex flex-wrap items-center gap-2">
          <select id="bulkManifestSelect" name="manifest_id" aria-label="{{ __('Target preparing manifest') }}" class="fc-select min-h-[44px] w-full sm:w-48 text-xs">
            <option value="">{{ __('-- Manifest --') }}</option>
            @foreach ($preparingManifests ?? [] as $pm)
              <option value="{{ $pm->id }}" data-origin="{{ $pm->origin_port_id }}" data-destination="{{ $pm->destination_port_id }}" data-mode="{{ $pm->transport_mode }}" data-segregation="{{ $pm->segregation_type }}">{{ $pm->manifest_number }} ({{ $pm->origin_port_id }}&rarr;{{ $pm->destination_port_id }})</option>
            @endforeach
          </select>
          <x-ui.button type="button" variant="secondary" size="sm" data-bulk-submit-action="assign_manifest">{{ __('Assign Manifest') }}</x-ui.button>
          <x-ui.button type="button" variant="emerald" size="sm" data-bulk-submit-action="mark_received">{{ __('Mark Received') }}</x-ui.button>
          <x-ui.button type="button" variant="primary" size="sm" data-bulk-submit-action="dispatch_batch">{{ __('Dispatch Batch') }}</x-ui.button>
        </div>
      </form>
    </div>
  </div>
@endsection

@push('scripts')
<script>
  (function () {
    const activeTabClass = 'min-h-[34px] rounded-full border border-[#1A73FF] bg-[#1A73FF] px-3 py-1 text-xs font-semibold text-white shadow-[0_4px_14px_-4px_rgba(26,115,255,0.55)] cursor-pointer transition whitespace-nowrap focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF]';
    const inactiveTabClass = 'min-h-[34px] rounded-full border border-white/[0.10] bg-[#13161B] px-3 py-1 text-xs font-semibold text-[#C6CCD6] hover:text-white hover:border-white/[0.22] cursor-pointer transition whitespace-nowrap focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF]';

    const activeWatchClass = 'min-h-[30px] rounded-full border border-[#1A73FF] bg-[#1A73FF] px-3 py-0.5 text-xs font-semibold text-white shadow-[0_4px_14px_-4px_rgba(26,115,255,0.55)] cursor-pointer transition whitespace-nowrap focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF]';
    const inactiveWatchClass = 'min-h-[30px] rounded-full border border-white/[0.10] bg-[#13161B] px-3 py-0.5 text-xs font-semibold text-[#C6CCD6] hover:text-white hover:border-white/[0.22] cursor-pointer transition whitespace-nowrap focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF]';

    const bindTabGroup = (tabSelector, panelSelector, tabAttr, panelAttr, onClass, offClass) => {
      const tabs = document.querySelectorAll(tabSelector);
      const panels = document.querySelectorAll(panelSelector);
      tabs.forEach((tab) => {
        tab.addEventListener('click', () => {
          const key = tab.getAttribute(tabAttr);
          tabs.forEach((t) => {
            const on = t.getAttribute(tabAttr) === key;
            t.setAttribute('aria-selected', String(on));
            t.className = on ? onClass : offClass;
          });
          panels.forEach((p) => {
            p.classList.toggle('hidden', p.getAttribute(panelAttr) !== key);
          });
          if (tabAttr === 'data-op-tab') {
            const bulkBar = document.getElementById('bulkLegActionBar');
            if (key !== 'legs') {
              bulkBar?.classList.add('hidden');
            } else {
              document.dispatchEvent(new CustomEvent('fastcargo:bulk-legs-sync'));
            }
          }
        });
      });
    };

    bindTabGroup('[data-op-tab]', '[data-op-panel]', 'data-op-tab', 'data-op-panel', activeTabClass, inactiveTabClass);
    @if (request()->has('eta_page'))
      document.getElementById('eta-check-tab')?.click();
    @endif
    bindTabGroup('[data-op-watch-tab]', '[data-op-watch-panel]', 'data-op-watch-tab', 'data-op-watch-panel', activeWatchClass, inactiveWatchClass);

    const activeFilterClass = 'min-h-[28px] rounded-full border border-[#1A73FF] bg-[#1A73FF] px-2.5 py-0.5 text-[11px] font-semibold text-white cursor-pointer transition whitespace-nowrap focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF]';
    const inactiveFilterClass = 'min-h-[28px] rounded-full border border-white/[0.10] bg-[#13161B] px-2.5 py-0.5 text-[11px] font-semibold text-[#C6CCD6] hover:text-white hover:border-white/[0.22] cursor-pointer transition whitespace-nowrap focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF]';

    const filterBtns = document.querySelectorAll('[data-leg-status-filter]');
    const legItems = document.querySelectorAll('[data-leg-filter-bucket]');
    const emptyFilterRow = document.getElementById('legFilterEmptyRow');

    filterBtns.forEach((btn) => {
      btn.addEventListener('click', () => {
        const filter = btn.getAttribute('data-leg-status-filter');
        filterBtns.forEach((b) => {
          const on = b.getAttribute('data-leg-status-filter') === filter;
          b.setAttribute('aria-pressed', String(on));
          b.className = on ? activeFilterClass : inactiveFilterClass;
        });

        let visibleCount = 0;
        legItems.forEach((row) => {
          const show = filter === 'all' || row.getAttribute('data-leg-filter-bucket') === filter;
          row.classList.toggle('hidden', !show);
          if (!show) {
            row.querySelectorAll('[data-bulk-leg-checkbox]').forEach((cb) => {
              cb.checked = false;
            });
          } else {
            visibleCount += 1;
          }
        });

        if (emptyFilterRow) {
          emptyFilterRow.classList.toggle('hidden', visibleCount > 0 || legItems.length === 0);
        }
        document.dispatchEvent(new CustomEvent('fastcargo:bulk-legs-sync'));
      });
    });
  })();
</script>
@endpush
