@extends('layouts.dashboard')

@section('title', __('Create New Voyage Manifest'))

@section('content')
@php
    $tz = app(\App\Modules\Shared\Services\UserTimezoneService::class);
    $opUser = auth('operator')->user();
    $tzName = $tz->resolve($opUser);
    $minLocalNow = now()->timezone($tzName)->format('Y-m-d\TH:i');
    $countryDir = app(\App\Modules\Shared\Services\CountryDirectoryService::class);
    $originList = $originPorts ?? $ports;
    $destList = $destinationPorts ?? $ports;
@endphp

<div class="w-full min-w-0 space-y-5">
    {{-- Compact Obsidian Sub-Header --}}
    <header class="rounded-2xl bg-[#0B0D10] border border-white/[0.07] px-5 py-4 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3 min-w-0">
        <div class="space-y-1.5 min-w-0">
            <nav aria-label="{{ __('Breadcrumb') }}" class="flex flex-wrap items-center gap-2 text-xs min-w-0">
                <a
                    href="{{ route('operator.manifests.index') }}"
                    class="inline-flex min-h-[44px] sm:min-h-[36px] items-center gap-1.5 rounded-full bg-[#13161B] border border-white/[0.10] hover:border-[#1A73FF]/60 px-3.5 py-1.5 font-semibold text-[#F3F4F6] transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF]"
                >
                    <span aria-hidden="true">&larr;</span>
                    <span>{{ __('Manifests') }}</span>
                </a>
                <span class="text-[#7C8494]" aria-hidden="true">/</span>
                <span class="font-medium text-[#A1A7B3]">{{ __('New Manifest') }}</span>
            </nav>
            <div class="min-w-0">
                <h1 class="font-display text-lg sm:text-xl font-bold tracking-tight text-[#F3F4F6]">
                    {{ __('Initiate Voyage Manifest') }}
                </h1>
                <p class="mt-0.5 text-xs sm:text-sm text-[#A1A7B3]">
                    {{ __('Define corridor haulage schedule, assign carrier/vessel name and voyage identification.') }}
                </p>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2 shrink-0">
            <x-ui.badge tone="amber" size="md" dot>
                {{ __('PREPARING') }}
            </x-ui.badge>
        </div>
    </header>

    {{-- Pattern C: 2-Column Obsidian Bento --}}
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start min-w-0">
        <div class="lg:col-span-8 min-w-0">
            <section class="rounded-2xl bg-[#0B0D10] border border-white/[0.07] p-5 sm:p-6 space-y-5 min-w-0" aria-label="{{ __('Manifest Identification & Corridor') }}">
                <div class="flex items-center gap-3 border-b border-white/[0.07] pb-4 min-w-0">
                    <span class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-xl border border-[#1A73FF]/35 bg-[#1A73FF]/12 text-[#60A5FA]">
                        <x-icon name="ship" :size="18" />
                    </span>
                    <div class="min-w-0">
                        <h2 class="font-display text-base font-semibold text-[#F3F4F6] leading-snug">
                            {{ __('Manifest Identification & Corridor') }}
                        </h2>
                        <p class="mt-0.5 text-xs text-[#A1A7B3]">
                            {{ __('Configure transport mode, segregation rule, capacity caps, and hub schedule.') }}
                        </p>
                    </div>
                </div>

                <form method="POST" action="{{ route('operator.manifests.store') }}" class="space-y-5 min-w-0">
                    @csrf
                    @include('operator.manifests.partials.schedule-fields')

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 min-w-0">
                        <x-ui.select
                            id="manifestOriginPort"
                            name="origin_port_id"
                            :label="__('Origin Hub (Assigned Country)')"
                            :error="$errors->first('origin_port_id')"
                            class="bg-[#13161B]"
                            required
                        >
                            @foreach ($originList as $port)
                                <option
                                    value="{{ $port->id }}"
                                    data-port-type="{{ strtoupper((string) $port->port_type) }}"
                                    data-country="{{ strtoupper((string) $port->country_code) }}"
                                    data-landmass="{{ $portMeta[$port->id]['landmass_group'] ?? '' }}"
                                    @selected(old('origin_port_id') === $port->id)
                                >
                                    [{{ $port->id }}] {{ $port->name }} ({{ $port->city }}, {{ $countryDir->countryName($port->country_code) }})
                                </option>
                            @endforeach
                        </x-ui.select>

                        <x-ui.select
                            id="manifestDestinationPort"
                            name="destination_port_id"
                            :label="__('Destination Hub')"
                            :error="$errors->first('destination_port_id')"
                            class="bg-[#13161B]"
                            required
                        >
                            @foreach ($destList as $port)
                                <option
                                    value="{{ $port->id }}"
                                    data-port-type="{{ strtoupper((string) $port->port_type) }}"
                                    data-country="{{ strtoupper((string) $port->country_code) }}"
                                    data-landmass="{{ $portMeta[$port->id]['landmass_group'] ?? '' }}"
                                    @selected(old('destination_port_id') === $port->id)
                                >
                                    [{{ $port->id }}] {{ $port->name }} ({{ $port->city }}, {{ $countryDir->countryName($port->country_code) }})
                                </option>
                            @endforeach
                        </x-ui.select>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-12 gap-4 min-w-0">
                        <div class="sm:col-span-8 min-w-0">
                            <x-ui.input
                                id="manifestCarrierName"
                                name="vessel_or_vehicle_name"
                                :label="__('Vessel / Aircraft / Vehicle Name')"
                                :value="old('vessel_or_vehicle_name', 'MV Nusantara Express')"
                                :placeholder="__('e.g. MV Nusantara Express, B777F, Cross-Border Trailer #08')"
                                :error="$errors->first('vessel_or_vehicle_name')"
                                class="bg-[#13161B]"
                                required
                            />
                        </div>
                        <div class="sm:col-span-4 min-w-0">
                            <x-ui.input
                                id="manifestVoyageNumber"
                                name="voyage_number"
                                :label="__('Voyage / Flight #')"
                                :value="old('voyage_number', 'VOY-' . rand(100, 999) . 'E')"
                                :placeholder="__('e.g. VOY-408E, GA-882')"
                                class="bg-[#13161B] font-mono tabular-nums"
                                :error="$errors->first('voyage_number')"
                                required
                            />
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 min-w-0">
                        <x-ui.input
                            type="datetime-local"
                            name="departure_eta"
                            :label="__('Estimated Departure (ETD) (:tz)', ['tz' => $tzName])"
                            :value="old('departure_eta', $defaultEtdLocal ?? now()->timezone($tzName)->addHours(6)->format('Y-m-d\TH:i'))"
                            min="{{ $minLocalNow }}"
                            class="bg-[#13161B] font-mono tabular-nums"
                            :error="$errors->first('departure_eta')"
                            required
                        />
                        <x-ui.input
                            type="datetime-local"
                            name="arrival_eta"
                            :label="__('Estimated Arrival (ETA) (:tz)', ['tz' => $tzName])"
                            :value="old('arrival_eta', $defaultEtaLocal ?? now()->timezone($tzName)->addDays(2)->format('Y-m-d\TH:i'))"
                            min="{{ $minLocalNow }}"
                            class="bg-[#13161B] font-mono tabular-nums"
                            :error="$errors->first('arrival_eta')"
                            required
                        />
                    </div>

                    <div class="flex flex-wrap items-center gap-3 pt-2 border-t border-white/[0.07]">
                        <button
                            type="submit"
                            class="min-h-[48px] sm:min-h-[44px] inline-flex items-center justify-center gap-2 rounded-full bg-[#1A73FF] hover:bg-[#1461DB] px-6 py-2.5 text-sm font-semibold text-white shadow-[0_4px_14px_-4px_rgba(26,115,255,0.55)] transition cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF]"
                        >
                            <x-icon name="check" :size="16" />
                            <span>{{ __('Save & Open Manifest Builder') }}</span>
                        </button>
                        <a
                            href="{{ route('operator.manifests.index') }}"
                            class="min-h-[44px] inline-flex items-center justify-center rounded-full bg-[#13161B] border border-white/[0.12] hover:border-white/[0.24] hover:bg-[#1A1E26] px-5 py-2 text-xs font-semibold text-[#F3F4F6] transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF]"
                        >
                            {{ __('Cancel') }}
                        </a>
                    </div>
                </form>
            </section>
        </div>

        <aside class="lg:col-span-4 space-y-4 min-w-0">
            <section class="rounded-2xl bg-[#0B0D10] border border-white/[0.07] p-5 space-y-4 min-w-0" aria-label="{{ __('Manifest Security Standards') }}">
                <div class="flex items-center gap-2.5 border-b border-white/[0.07] pb-3.5 min-w-0">
                    <span class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-xl border border-[#1A73FF]/35 bg-[#1A73FF]/12 text-[#60A5FA]">
                        <x-icon name="shield" :size="16" />
                    </span>
                    <h2 class="font-display text-sm sm:text-base font-semibold text-[#F3F4F6]">
                        {{ __('Manifest Security Standards') }}
                    </h2>
                </div>

                <div class="space-y-3 text-xs text-[#A1A7B3] leading-relaxed">
                    <p>
                        {{ __('A Manifest acts as the legal consolidated master bill of lading for all loaded container serials and loose freight.') }}
                    </p>
                    <ul class="space-y-2.5">
                        <li class="flex items-start gap-2.5 rounded-xl bg-[#13161B] border border-white/[0.08] p-3">
                            <span class="mt-1 h-1.5 w-1.5 shrink-0 rounded-full bg-[#F59E0B]" aria-hidden="true"></span>
                            <span>{{ __('Once locked & sealed, container serial numbers and security seals cannot be modified without an authorized Admin supervisor override.') }}</span>
                        </li>
                        <li class="flex items-start gap-2.5 rounded-xl bg-[#13161B] border border-white/[0.08] p-3">
                            <span class="mt-1 h-1.5 w-1.5 shrink-0 rounded-full bg-[#1A73FF]" aria-hidden="true"></span>
                            <span>{!! __('All allocated consignments automatically transition to :status status.', ['status' => '<code class="font-mono font-semibold text-[#60A5FA]">GATE_IN</code>']) !!}</span>
                        </li>
                        <li class="flex items-start gap-2.5 rounded-xl bg-[#13161B] border border-white/[0.08] p-3">
                            <span class="mt-1 h-1.5 w-1.5 shrink-0 rounded-full bg-[#22C55E]" aria-hidden="true"></span>
                            <span>{{ __('Real-time WebSocket AIS telemetry tracks the active carrier coordinate stream.') }}</span>
                        </li>
                    </ul>
                </div>
            </section>
        </aside>
    </div>
</div>
@endsection

@push('scripts')
<script>
  (function () {
    const modeSelect = document.getElementById('manifestTransportMode');
    const originSelect = document.getElementById('manifestOriginPort');
    const destSelect = document.getElementById('manifestDestinationPort');
    const carrierInput = document.getElementById('manifestCarrierName');
    const voyageInput = document.getElementById('manifestVoyageNumber');
    if (!modeSelect || !originSelect || !destSelect) return;

    const continentalGroups = new Set(['SG_MAIN', 'MY_PENINSULAR', 'TH_MAIN', 'VN_MAIN', 'KH_MAIN', 'MM_MAIN', 'LA_MAIN']);
    const borneoGroups = new Set(['ID_KALIMANTAN', 'MY_BORNEO', 'BN_MAIN']);

    const modeMeta = {
      SEA: {
        carrierLabel: @json(__('Vessel Name')),
        voyageLabel: @json(__('Voyage #')),
        carrierPlaceholder: 'MV Nusantara Express',
        voyagePlaceholder: 'VOY-408E',
      },
      AIR: {
        carrierLabel: @json(__('Aircraft / Airline')),
        voyageLabel: @json(__('Flight #')),
        carrierPlaceholder: 'Boeing 777F Freighter',
        voyagePlaceholder: 'GA-882',
      },
      TRUCK: {
        carrierLabel: @json(__('Truck / Fleet ID')),
        voyageLabel: @json(__('Trip #')),
        carrierPlaceholder: 'Cross-Border Trailer #08',
        voyagePlaceholder: 'TRK-204',
      },
    };

    function isLandReachable(origOpt, destOpt) {
      if (!origOpt || !destOpt) return true;
      const oCountry = origOpt.dataset.country || '';
      const dCountry = destOpt.dataset.country || '';
      const oGroup = origOpt.dataset.landmass || '';
      const dGroup = destOpt.dataset.landmass || '';
      if (oCountry === dCountry) {
        return oGroup !== '' && oGroup === dGroup;
      }
      return (continentalGroups.has(oGroup) && continentalGroups.has(dGroup))
        || (borneoGroups.has(oGroup) && borneoGroups.has(dGroup));
    }

    function filterSelectByMode() {
      const mode = (modeSelect.value || 'SEA').toUpperCase();
      const originOptions = Array.from(originSelect.options);

      originOptions.forEach((opt) => {
        const type = (opt.dataset.portType || '').toUpperCase();
        const allowed = mode === 'AIR'
          ? type === 'AIRPORT'
          : (mode === 'SEA' ? type === 'SEAPORT' : true);
        opt.hidden = !allowed;
        opt.disabled = !allowed;
      });

      if (originSelect.selectedOptions[0]?.disabled) {
        const firstValidOrigin = originOptions.find((o) => !o.disabled);
        if (firstValidOrigin) originSelect.value = firstValidOrigin.value;
      }

      const selectedOrigin = originSelect.selectedOptions[0];
      const destOptions = Array.from(destSelect.options);
      destOptions.forEach((opt) => {
        const type = (opt.dataset.portType || '').toUpperCase();
        let allowed = opt.value !== originSelect.value;
        if (allowed && mode === 'AIR') allowed = type === 'AIRPORT';
        if (allowed && mode === 'SEA') allowed = type === 'SEAPORT';
        if (allowed && mode === 'TRUCK') allowed = isLandReachable(selectedOrigin, opt);
        opt.hidden = !allowed;
        opt.disabled = !allowed;
      });

      if (destSelect.selectedOptions[0]?.disabled) {
        const firstValidDest = destOptions.find((o) => !o.disabled);
        if (firstValidDest) destSelect.value = firstValidDest.value;
      }

      const meta = modeMeta[mode] || modeMeta.SEA;
      if (carrierInput) {
        const label = carrierInput.closest('div')?.querySelector('label');
        if (label) label.textContent = meta.carrierLabel;
        carrierInput.placeholder = meta.carrierPlaceholder;
      }
      if (voyageInput) {
        const label = voyageInput.closest('div')?.querySelector('label');
        if (label) label.textContent = meta.voyageLabel;
        voyageInput.placeholder = meta.voyagePlaceholder;
      }
    }

    modeSelect.addEventListener('change', filterSelectByMode);
    originSelect.addEventListener('change', filterSelectByMode);
    filterSelectByMode();
  })();
</script>
@endpush
