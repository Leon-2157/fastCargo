@extends('layouts.dashboard')

@section('title', __('Administrative Governance Cockpit'))
@section('admin-viewport-lock', '1')

@section('content')
  @inject('fx', 'App\Modules\Shared\Services\ExchangeRateService')
  @php
    $pendingInvitations = $pendingInvitations ?? collect();
    $pendingHubs = $pendingHubs ?? collect();
    $openIncidents = $openIncidents ?? collect();
    $appsTotalCount = $pendingOperatorApplications ?? $pendingInvitations->count();
    $hubsTotalCount = $pendingHubsCount ?? $pendingHubs->count();
    $incidentsTotalCount = $openIncidentsCount ?? $openIncidents->count();
    $queueTotalCount = $appsTotalCount + $hubsTotalCount + $incidentsTotalCount;
    $pendingActionsTotal = $queueTotalCount;
    $pendingActionsRoute = match (true) {
        $appsTotalCount > 0 => route('admin.invitations.index'),
        $incidentsTotalCount > 0 => route('admin.incidents.index'),
        $hubsTotalCount > 0 => route('admin.maps.network', ['tab' => 'pending']),
        default => route('admin.invitations.index'),
    };
    $countryDir = app(\App\Modules\Shared\Services\CountryDirectoryService::class);
    $escrowConverted = $fx->convertFromIdr((float) $totalEscrowLocked);
    $revenueConverted = $fx->convertFromIdr((float) $totalRevenueInvoiced);
  @endphp

  <div class="w-full min-w-0 flex flex-col gap-3 lg:flex-1 lg:min-h-0">
    <span class="sr-only">{{ __('Executive Governance Cockpit') }}</span>

    <div class="grid grid-cols-1 lg:grid-cols-[minmax(330px,31%)_minmax(0,1fr)] gap-3 lg:flex-1 lg:min-h-0 min-w-0">
      {{-- Left Rail: Top 64% World Shipments + Bottom 36% Governance Queue --}}
      <div class="order-2 lg:order-1 flex flex-col gap-3 min-w-0 lg:h-full lg:min-h-0">
        <section
          class="lg:flex-[64_1_0%] min-h-[340px] lg:min-h-0 adm-panel flex flex-col overflow-hidden min-w-0"
          aria-label="{{ __('World shipments list') }}"
        >
          <div class="shrink-0 px-3.5 py-2.5 border-b border-slate-400/15 bg-[#09101E] flex flex-wrap items-center gap-x-3 gap-y-1 min-w-0">
            <div class="flex items-center gap-2 min-w-0">
              <h2 class="font-display text-[13px] font-semibold text-slate-100 truncate">{{ __('World Shipments') }}</h2>
              <span data-admin-shipment-count class="inline-flex items-center justify-center rounded-full border border-sky-400/35 bg-sky-400/15 px-2 py-0.5 font-mono text-[11px] font-semibold tabular-nums text-sky-300">
                {{ count($mapPayload['layers']['cargo']['rows']) }}
              </span>
            </div>

            <a class="ml-auto text-xs font-semibold text-sky-400 hover:underline whitespace-nowrap" href="{{ route('admin.maps.routes') }}">{{ __('All Routes') }}</a>
            <a
              href="{{ route('admin.shipments.index') }}"
              class="min-h-[36px] lg:min-h-[28px] inline-flex items-center gap-1 rounded-lg px-2 py-1 text-xs font-semibold text-sky-400 hover:text-sky-300 hover:underline whitespace-nowrap focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-400"
            >
              <span>{{ __('Shipment report') }}</span>
              <span aria-hidden="true">&rarr;</span>
            </a>
          </div>

          <div
            data-admin-map-shipments
            class="flex-1 min-h-0 overflow-y-auto divide-y divide-slate-400/10 adm-thin-scroll"
            data-position-missing="{{ __('Position unavailable') }}"
            data-action-needed="{{ __('Needs Admin Action') }}"
            data-list-empty="{{ __('No shipments in this filter') }}"
          >
            @foreach ($mapPayload['layers']['cargo']['rows'] as $row)
              <article data-waybill="{{ $row['id'] }}" class="px-3.5 py-2.5 min-w-0">
                <a class="font-mono text-sm font-semibold text-sky-300 hover:underline" href="{{ $row['detail_url'] }}">{{ $row['title'] }}</a>
              </article>
            @endforeach
          </div>
          <template data-admin-shipment-row>
            <article class="px-3.5 py-2.5 space-y-1 min-w-0">
              <div class="flex items-center justify-between gap-2 min-w-0">
                <a data-waybill-link class="font-mono text-[13px] font-bold text-sky-300 hover:underline tabular-nums truncate rounded focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-400"></a>
                <span data-waybill-status class="text-xs font-semibold text-slate-200"></span>
              </div>
              <div class="flex items-center justify-between gap-2 min-w-0">
                <div class="min-w-0 text-xs text-slate-300">
                  <div data-waybill-route class="truncate"></div>
                  <div data-waybill-action class="text-amber-300" hidden></div>
                  <div data-waybill-location class="text-slate-400" hidden></div>
                </div>
                <button type="button" data-cockpit-focus-map="adminCockpitMap" data-waybill-track-pin aria-pressed="false"
                  class="min-h-[44px] px-3 shrink-0 rounded-full border border-slate-400/30 bg-[#111B33] text-xs font-semibold text-slate-200 hover:border-sky-400 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-400">
                  {{ __('Track') }}
                </button>
                <a data-waybill-track-detail
                  class="min-h-[44px] inline-flex items-center px-3 shrink-0 rounded-full border border-slate-400/30 bg-[#111B33] text-xs font-semibold text-slate-200 hover:border-sky-400 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-400">
                  {{ __('Track') }}
                </a>
              </div>
            </article>
          </template>
        </section>

        <aside
          class="lg:flex-[36_1_0%] min-h-[220px] lg:min-h-0 adm-panel flex flex-col overflow-hidden min-w-0"
          aria-label="{{ __('Actionable governance queue') }}"
        >
          <div class="shrink-0 px-3 py-2 border-b border-slate-400/15 bg-[#09101E] flex items-center justify-between gap-2 min-w-0">
            <h2 class="font-display text-[13px] font-semibold text-slate-100 truncate">{{ __('Governance Queue') }}</h2>

            <div class="flex items-center gap-1 overflow-x-auto adm-thin-scroll shrink-0" role="tablist" aria-label="{{ __('Governance Queue') }}">
              <button
                type="button"
                role="tab"
                data-adm-queue-tab="all"
                aria-selected="true"
                class="adm-tab-pill is-active min-h-[40px] lg:min-h-[28px] px-2.5 py-1 lg:py-0.5 text-[11px]"
              >
                <span>{{ __('All') }}</span>
                <span class="font-mono tabular-nums">{{ $queueTotalCount }}</span>
              </button>
              <button
                type="button"
                role="tab"
                data-adm-queue-tab="apps"
                aria-selected="false"
                class="adm-tab-pill min-h-[40px] lg:min-h-[28px] px-2.5 py-1 lg:py-0.5 text-[11px]"
              >
                <span>{{ __('Apps') }}</span>
                <span class="font-mono tabular-nums">{{ $appsTotalCount }}</span>
              </button>
              <button
                type="button"
                role="tab"
                data-adm-queue-tab="hubs"
                aria-selected="false"
                class="adm-tab-pill min-h-[40px] lg:min-h-[28px] px-2.5 py-1 lg:py-0.5 text-[11px]"
              >
                <span>{{ __('Hubs') }}</span>
                <span class="font-mono tabular-nums">{{ $hubsTotalCount }}</span>
              </button>
              <button
                type="button"
                role="tab"
                data-adm-queue-tab="incidents"
                aria-selected="false"
                class="adm-tab-pill min-h-[40px] lg:min-h-[28px] px-2.5 py-1 lg:py-0.5 text-[11px]"
              >
                <span>{{ __('Incidents') }}</span>
                <span class="font-mono tabular-nums">{{ $incidentsTotalCount }}</span>
              </button>
            </div>
          </div>

          <div class="flex-1 min-h-0 overflow-y-auto p-2.5 space-y-2 adm-thin-scroll">
            @foreach ($pendingInvitations as $inv)
              <article
                data-adm-queue-item="apps"
                class="rounded-xl border border-slate-400/15 bg-[#111B33]/85 px-3 py-2 flex items-center justify-between gap-2 min-w-0"
              >
                <div class="min-w-0">
                  <div class="text-xs font-semibold text-slate-100 truncate">{{ $inv->name ?? $inv->email }}</div>
                  <div class="text-[11px] text-slate-400 truncate">
                    {{ __('Operator Application') }} &middot; {{ $countryDir->countryName($inv->assigned_country_code) ?: __('World') }}
                  </div>
                </div>
                <a
                  href="{{ route('admin.invitations.show', $inv->id) }}"
                  class="shrink-0 min-h-[40px] lg:min-h-[30px] inline-flex items-center rounded-full border border-sky-400/35 bg-sky-400/12 px-3 text-[11px] font-semibold text-sky-300 hover:bg-sky-400/20 hover:text-white transition whitespace-nowrap focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-400"
                >
                  {{ __('Review') }}
                </a>
              </article>
            @endforeach
            @if ($appsTotalCount > $pendingInvitations->count())
              <a
                href="{{ route('admin.invitations.index') }}"
                data-adm-queue-item="apps"
                class="min-h-[36px] rounded-xl border border-slate-400/15 bg-[#0B1222] hover:border-sky-400/45 px-3 py-1.5 flex items-center justify-between gap-2 text-[11px] font-semibold text-sky-300 hover:text-white transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-400"
              >
                <span class="truncate">{{ __('Operator Applications') }} ({{ $appsTotalCount }})</span>
                <span aria-hidden="true">&rarr;</span>
              </a>
            @endif

            @foreach ($pendingHubs as $hub)
              <article
                data-adm-queue-item="hubs"
                class="rounded-xl border border-amber-400/30 bg-amber-500/[0.08] px-3 py-2 flex items-center justify-between gap-2 min-w-0"
              >
                <div class="min-w-0">
                  <div class="text-xs font-semibold text-slate-100 truncate">
                    <span class="font-mono text-amber-300">[{{ $hub->id }}]</span> {{ $hub->name }}
                  </div>
                  <div class="text-[11px] text-slate-400 truncate">
                    {{ __('Hub Proposal') }} &middot; {{ $hub->city }} &middot; {{ $countryDir->countryName($hub->country_code) ?: $hub->country_code }}
                  </div>
                </div>
                <a
                  href="{{ route('admin.maps.network', ['country' => $hub->country_code, 'tab' => 'pending']) }}"
                  class="shrink-0 min-h-[40px] lg:min-h-[30px] inline-flex items-center rounded-full border border-amber-400/40 bg-amber-500/18 px-3 text-[11px] font-semibold text-amber-200 hover:bg-amber-500/30 hover:text-white transition whitespace-nowrap focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-amber-400"
                >
                  {{ __('Review') }}
                </a>
              </article>
            @endforeach
            @if ($hubsTotalCount > $pendingHubs->count())
              <a
                href="{{ route('admin.maps.network', ['tab' => 'pending']) }}"
                data-adm-queue-item="hubs"
                class="min-h-[36px] rounded-xl border border-amber-400/25 bg-[#0B1222] hover:border-amber-400/55 px-3 py-1.5 flex items-center justify-between gap-2 text-[11px] font-semibold text-amber-200 hover:text-white transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-amber-400"
              >
                <span class="truncate">{{ __('Network & Hub Approvals') }} ({{ $hubsTotalCount }})</span>
                <span aria-hidden="true">&rarr;</span>
              </a>
            @endif

            @foreach ($openIncidents as $inc)
              <article
                data-adm-queue-item="incidents"
                class="rounded-xl border border-rose-500/30 bg-rose-500/[0.08] px-3 py-2 flex items-center justify-between gap-2 min-w-0"
              >
                <div class="min-w-0">
                  <div class="font-mono text-xs font-semibold text-rose-300 truncate">{{ $inc->cargoBooking?->tracking_number ?? '-' }}</div>
                  <div class="text-[11px] text-slate-300 truncate">{{ __(str_replace('_', ' ', (string) $inc->incident_type)) }}</div>
                </div>
                <a
                  href="{{ route('admin.incidents.show', $inc->id) }}"
                  class="shrink-0 min-h-[40px] lg:min-h-[30px] inline-flex items-center rounded-full border border-rose-400/40 bg-rose-500/18 px-3 text-[11px] font-semibold text-rose-200 hover:bg-rose-500/30 hover:text-white transition whitespace-nowrap focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-rose-400"
                >
                  {{ __('Adjudicate') }}
                </a>
              </article>
            @endforeach
            @if ($incidentsTotalCount > $openIncidents->count())
              <a
                href="{{ route('admin.incidents.index') }}"
                data-adm-queue-item="incidents"
                class="min-h-[36px] rounded-xl border border-rose-400/25 bg-[#0B1222] hover:border-rose-400/55 px-3 py-1.5 flex items-center justify-between gap-2 text-[11px] font-semibold text-rose-200 hover:text-white transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-rose-400"
              >
                <span class="truncate">{{ __('Incident Queue') }} ({{ $incidentsTotalCount }})</span>
                <span aria-hidden="true">&rarr;</span>
              </a>
            @endif

            <div data-adm-queue-empty="all" class="{{ $queueTotalCount === 0 ? '' : 'hidden' }} space-y-2">
              <div class="rounded-xl border border-emerald-500/35 bg-emerald-500/12 px-3 py-2 flex items-start justify-between gap-2">
                <div class="min-w-0">
                  <div class="text-xs font-semibold text-emerald-300">{{ __('All governance queues are clear') }}</div>
                  <p class="mt-0.5 text-[11px] text-slate-300 leading-snug">
                    {{ __('No pending escalations, hub proposals, or operator applications awaiting Admin action.') }}
                  </p>
                </div>
                <span class="shrink-0 rounded-full border border-emerald-400/45 bg-emerald-500/20 px-2 py-0.5 font-mono text-[10px] font-bold tracking-wider text-emerald-300">
                  {{ __('NOMINAL') }}
                </span>
              </div>

              <dl class="grid grid-cols-3 gap-1.5 min-w-0">
                <div class="rounded-xl bg-[#111B33] border border-slate-400/15 px-2.5 py-1.5 min-w-0">
                  <dt class="text-[10px] font-semibold text-slate-400 truncate">{{ __('Operator Apps') }}</dt>
                  <dd class="mt-0.5 font-mono tabular-nums text-sm font-bold text-sky-300 leading-none">{{ $appsTotalCount }}</dd>
                </div>
                <div class="rounded-xl bg-[#111B33] border border-slate-400/15 px-2.5 py-1.5 min-w-0">
                  <dt class="text-[10px] font-semibold text-slate-400 truncate">{{ __('Pending Hubs') }}</dt>
                  <dd class="mt-0.5 font-mono tabular-nums text-sm font-bold text-amber-300 leading-none">{{ $hubsTotalCount }}</dd>
                </div>
                <div class="rounded-xl bg-[#111B33] border border-slate-400/15 px-2.5 py-1.5 min-w-0">
                  <dt class="text-[10px] font-semibold text-slate-400 truncate">{{ __('Open Incidents') }}</dt>
                  <dd class="mt-0.5 font-mono tabular-nums text-sm font-bold text-rose-300 leading-none">{{ $incidentsTotalCount }}</dd>
                </div>
              </dl>

              <a
                href="{{ route('admin.maps.network') }}"
                class="min-h-[40px] lg:min-h-[34px] rounded-xl border border-slate-400/15 bg-[#111B33] hover:border-sky-400/45 px-3 py-1.5 flex items-center justify-between gap-2 text-xs font-semibold text-slate-200 hover:text-sky-300 transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-400"
              >
                <span class="truncate">{{ __('Network & Hub Approvals') }}</span>
                <span aria-hidden="true">&rarr;</span>
              </a>
            </div>

            <div data-adm-queue-empty="apps" class="hidden space-y-2">
              <div class="rounded-xl border border-emerald-500/30 bg-emerald-500/10 px-3 py-2 flex items-center justify-between gap-2">
                <span class="text-xs text-slate-200">{{ __('No operator applications pending review.') }}</span>
                <span class="shrink-0 rounded-full border border-emerald-400/40 bg-emerald-500/20 px-2 py-0.5 font-mono text-[10px] font-bold text-emerald-300">
                  {{ __('NOMINAL') }}
                </span>
              </div>
              <a
                href="{{ route('admin.invitations.index') }}"
                class="min-h-[40px] lg:min-h-[34px] rounded-xl border border-slate-400/15 bg-[#111B33] hover:border-sky-400/45 px-3 py-1.5 flex items-center justify-between gap-2 text-xs font-semibold text-slate-200 hover:text-sky-300 transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-400"
              >
                <span class="truncate">{{ __('Operator Applications') }}</span>
                <span aria-hidden="true">&rarr;</span>
              </a>
            </div>

            <div data-adm-queue-empty="hubs" class="hidden space-y-2">
              <div class="rounded-xl border border-emerald-500/30 bg-emerald-500/10 px-3 py-2 flex items-center justify-between gap-2">
                <span class="text-xs text-slate-200">{{ __('No pending hub proposals awaiting Admin approval.') }}</span>
                <span class="shrink-0 rounded-full border border-emerald-400/40 bg-emerald-500/20 px-2 py-0.5 font-mono text-[10px] font-bold text-emerald-300">
                  {{ __('NOMINAL') }}
                </span>
              </div>
              <a
                href="{{ route('admin.maps.network', ['tab' => 'pending']) }}"
                class="min-h-[40px] lg:min-h-[34px] rounded-xl border border-slate-400/15 bg-[#111B33] hover:border-sky-400/45 px-3 py-1.5 flex items-center justify-between gap-2 text-xs font-semibold text-slate-200 hover:text-sky-300 transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-400"
              >
                <span class="truncate">{{ __('Network & Hub Approvals') }}</span>
                <span aria-hidden="true">&rarr;</span>
              </a>
            </div>

            <div data-adm-queue-empty="incidents" class="hidden space-y-2">
              <div class="rounded-xl border border-emerald-500/30 bg-emerald-500/10 px-3 py-2 flex items-center justify-between gap-2">
                <span class="text-xs text-slate-200">{{ __('No open incidents awaiting adjudication.') }}</span>
                <span class="shrink-0 rounded-full border border-emerald-400/40 bg-emerald-500/20 px-2 py-0.5 font-mono text-[10px] font-bold text-emerald-300">
                  {{ __('NOMINAL') }}
                </span>
              </div>
              <a
                href="{{ route('admin.incidents.index') }}"
                class="min-h-[40px] lg:min-h-[34px] rounded-xl border border-slate-400/15 bg-[#111B33] hover:border-sky-400/45 px-3 py-1.5 flex items-center justify-between gap-2 text-xs font-semibold text-slate-200 hover:text-sky-300 transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-400"
              >
                <span class="truncate">{{ __('Incident Queue') }}</span>
                <span aria-hidden="true">&rarr;</span>
              </a>
            </div>
          </div>
        </aside>
      </div>

      {{-- Right Column: 4 Crisp KPI Cards Above Full-Height Glassmorphism Map --}}
      <div class="order-1 lg:order-2 flex flex-col gap-3 min-w-0 lg:h-full lg:min-h-0">
        <section
          class="grid grid-cols-2 sm:grid-cols-4 gap-2.5 shrink-0 items-stretch min-w-0"
          aria-label="{{ __('Executive KPI overview') }}"
        >
          <a
            href="{{ route('admin.maps.routes') }}"
            class="adm-panel border-sky-400/35 hover:border-sky-400/70 hover:bg-[#111B33] px-3 py-2.5 2xl:px-4 2xl:py-3 flex flex-col justify-between gap-2 min-w-0 transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-400"
          >
            <div class="flex items-start justify-between gap-2 min-w-0">
              <span class="text-[11px] 2xl:text-xs font-semibold text-slate-300 leading-tight truncate">{{ __('Active Shipments') }}</span>
              <span class="inline-flex h-7 w-7 2xl:h-8 2xl:w-8 shrink-0 items-center justify-center rounded-lg border border-sky-400/35 bg-sky-400/14 text-sky-400">
                <x-icon name="route" :size="14" />
              </span>
            </div>
            <span class="font-mono tabular-nums text-base min-[1400px]:text-lg 2xl:text-2xl font-bold tracking-tight text-slate-50 leading-none">
              {{ $activeShipmentsCount ?? 0 }}
            </span>
          </a>

          <a
            href="{{ $pendingActionsRoute }}"
            class="adm-panel {{ $pendingActionsTotal > 0 ? 'border-amber-400/40 hover:border-amber-400/75' : 'border-slate-400/20 hover:border-slate-400/45' }} hover:bg-[#111B33] px-3 py-2.5 2xl:px-4 2xl:py-3 flex flex-col justify-between gap-2 min-w-0 transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-400"
          >
            <div class="flex items-start justify-between gap-2 min-w-0">
              <span class="text-[11px] 2xl:text-xs font-semibold text-slate-300 leading-tight truncate">{{ __('Pending Actions') }}</span>
              <span class="inline-flex h-7 w-7 2xl:h-8 2xl:w-8 shrink-0 items-center justify-center rounded-lg border {{ $pendingActionsTotal > 0 ? 'border-amber-400/40 bg-amber-400/14 text-amber-400' : 'border-slate-400/20 bg-slate-400/10 text-slate-300' }}">
                <x-icon name="shield" :size="14" />
              </span>
            </div>
            <span class="font-mono tabular-nums text-base min-[1400px]:text-lg 2xl:text-2xl font-bold tracking-tight text-slate-50 leading-none">
              <span data-admin-pending-total>{{ $pendingActionsTotal }}</span>
            </span>
          </a>

          <a
            href="{{ route('admin.finance.escrow') }}"
            class="adm-panel border-indigo-400/35 hover:border-indigo-400/70 hover:bg-[#111B33] px-3 py-2.5 2xl:px-4 2xl:py-3 flex flex-col justify-between gap-2 min-w-0 transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-400"
          >
            <div class="flex items-start justify-between gap-2 min-w-0">
              <span class="text-[11px] 2xl:text-xs font-semibold text-slate-300 leading-tight truncate">{{ __('Locked Escrow') }}</span>
              <span class="inline-flex h-7 w-7 2xl:h-8 2xl:w-8 shrink-0 items-center justify-center rounded-lg border border-indigo-400/35 bg-indigo-400/14 text-indigo-300">
                <x-icon name="clipboard" :size="14" />
              </span>
            </div>
            <span class="font-mono tabular-nums text-base min-[1400px]:text-lg 2xl:text-2xl font-bold tracking-tight text-slate-50 leading-tight break-words">
              <span class="text-[10px] min-[1400px]:text-[11px] font-semibold text-slate-400 mr-1">{{ $escrowConverted['currency'] }}</span>{{ $escrowConverted['currency'] === 'IDR' ? number_format($escrowConverted['amount'], 0, ',', '.') : number_format($escrowConverted['amount'], 2, '.', ',') }}
            </span>
          </a>

          <a
            href="{{ route('admin.finance.index') }}"
            class="adm-panel border-emerald-400/35 hover:border-emerald-400/70 hover:bg-[#111B33] px-3 py-2.5 2xl:px-4 2xl:py-3 flex flex-col justify-between gap-2 min-w-0 transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-400"
          >
            <div class="flex items-start justify-between gap-2 min-w-0">
              <span class="text-[11px] 2xl:text-xs font-semibold text-slate-300 leading-tight truncate">{{ __('Settled Revenue') }}</span>
              <span class="inline-flex h-7 w-7 2xl:h-8 2xl:w-8 shrink-0 items-center justify-center rounded-lg border border-emerald-400/35 bg-emerald-400/14 text-emerald-400">
                <x-icon name="check" :size="14" />
              </span>
            </div>
            <span class="font-mono tabular-nums text-base min-[1400px]:text-lg 2xl:text-2xl font-bold tracking-tight text-slate-50 leading-tight break-words">
              <span class="text-[10px] min-[1400px]:text-[11px] font-semibold text-slate-400 mr-1">{{ $revenueConverted['currency'] }}</span>{{ $revenueConverted['currency'] === 'IDR' ? number_format($revenueConverted['amount'], 0, ',', '.') : number_format($revenueConverted['amount'], 2, '.', ',') }}
            </span>
          </a>
        </section>

        <div class="min-w-0 h-[488px] sm:h-[500px] lg:flex-1 lg:min-h-0">
          <x-cockpit-map
            map-id="adminCockpitMap"
            :title="__('Network Spatial Operations Map')"
            :payload="$mapPayload"
            :refresh-url="route('admin.dashboard.map', [], false)"
            height-class="h-full"
            class="adm-panel h-full"
          />
        </div>
      </div>
    </div>
  </div>
@endsection

@push('scripts')
<script>
  (() => {
    const tabs = Array.from(document.querySelectorAll('[data-adm-queue-tab]'));
    if (!tabs.length) return;
    const items = Array.from(document.querySelectorAll('[data-adm-queue-item]'));
    const emptyStates = Array.from(document.querySelectorAll('[data-adm-queue-empty]'));

    const activate = (target) => {
      tabs.forEach((btn) => {
        const active = btn.dataset.admQueueTab === target;
        btn.classList.toggle('is-active', active);
        btn.setAttribute('aria-selected', active ? 'true' : 'false');
      });

      let visibleCount = 0;
      items.forEach((el) => {
        const show = target === 'all' || el.dataset.admQueueItem === target;
        el.classList.toggle('hidden', !show);
        if (show) visibleCount += 1;
      });

      emptyStates.forEach((el) => {
        const match = el.dataset.admQueueEmpty === target;
        el.classList.toggle('hidden', !(match && visibleCount === 0));
      });
    };

    tabs.forEach((btn, idx) => {
      btn.addEventListener('click', () => activate(btn.dataset.admQueueTab));
      btn.addEventListener('keydown', (event) => {
        if (event.key !== 'ArrowRight' && event.key !== 'ArrowLeft') return;
        event.preventDefault();
        const nextIdx = event.key === 'ArrowRight'
          ? (idx + 1) % tabs.length
          : (idx - 1 + tabs.length) % tabs.length;
        tabs[nextIdx].focus();
        activate(tabs[nextIdx].dataset.admQueueTab);
      });
    });
  })();
</script>
@endpush
