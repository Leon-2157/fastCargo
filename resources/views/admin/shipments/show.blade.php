@extends('layouts.dashboard')

@section('title', __('Shipment Dossier: :tracking', ['tracking' => $booking->tracking_number]))

@php
  $directory = app(\App\Modules\Shared\Services\CountryDirectoryService::class);
  $fx = app(\App\Modules\Shared\Services\ExchangeRateService::class);
  $activeCurrency = $fx->activeCurrency();
  $tzService = app(\App\Modules\Shared\Services\UserTimezoneService::class);
  $originHub = $booking->originHub ?? $booking->route?->originPort;
  $destHub = $booking->destinationHub ?? $booking->route?->destinationPort;
  $originLabel = $directory->formatHubLabel($originHub) ?: ($originHub?->name ?? __('Origin'));
  $destLabel = $directory->formatHubLabel($destHub) ?: ($destHub?->name ?? __('Destination'));
  $carrierName = $booking->carrier?->name;
  $showHud = in_array($booking->cargo_status, ['SAILING', 'IN_TRANSIT', 'OUT_FOR_DELIVERY'], true) || ! empty($liveSnapshot['live']);
  $escrow = $booking->escrowLedger;
  $releasedEscrow = $escrow ? $escrow->releasedAmount() : 0.0;
  $lockedEscrow = $escrow ? $escrow->heldAmount() : 0.0;
  $channelRaw = strtoupper((string) ($booking->customs_channel ?: 'GREEN_CHANNEL'));
  $channelTone = match (true) {
    str_contains($channelRaw, 'RED') => 'crimson',
    str_contains($channelRaw, 'YELLOW') || str_contains($channelRaw, 'AMBER') => 'amber',
    default => 'emerald',
  };
  $declaredFormatted = strtoupper((string) ($booking->currency ?: 'IDR')) === 'IDR'
    ? $fx->convertFromIdr((float) $booking->declared_goods_value, $activeCurrency)['formatted']
    : ($booking->currency . ' ' . number_format((float) $booking->declared_goods_value, 2, '.', ','));
@endphp

@section('content')
  @include('components.shipment.arrival-estimate')
<div class="space-y-4 min-w-0">
  <header class="adm-panel px-4 py-3 sm:px-5 flex flex-wrap items-center justify-between gap-3 min-w-0">
    <nav aria-label="{{ __('Breadcrumb') }}" class="flex flex-wrap items-center gap-2 text-xs min-w-0">
      <a
        href="{{ route('admin.maps.routes') }}"
        class="inline-flex min-h-[44px] sm:min-h-0 items-center gap-1.5 font-semibold text-cyan-glow hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow rounded"
      >
        <span aria-hidden="true">&larr;</span>
        <span>{{ __('Routes & Cargo Map') }}</span>
      </a>
      <span class="text-slate-500" aria-hidden="true">/</span>
      <a
        href="{{ route('admin.dashboard') }}"
        class="inline-flex min-h-[44px] sm:min-h-0 items-center text-slate-400 hover:text-slate-100 hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow rounded"
      >
        {{ __('nav.governance_cockpit') }}
      </a>
      <span class="text-slate-500" aria-hidden="true">/</span>
      <span class="font-mono font-bold text-[#38BDF8] tabular-nums truncate">{{ $booking->tracking_number }}</span>
    </nav>

    <div class="flex flex-wrap items-center gap-2 shrink-0">
      @if ($booking->total_distance_km !== null)
        <x-ui.badge tone="slate" size="sm" class="font-mono tabular-nums">
          {{ number_format((float) $booking->total_distance_km, 2) }} km
        </x-ui.badge>
      @endif
      <x-ui.badge :tone="$booking->service_tier === 'EXPRESS' ? 'indigo' : 'cyan'" size="sm">
        {{ __($booking->service_tier ?: 'REGULAR') }}
      </x-ui.badge>
      <x-ui.badge :status="$booking->cargo_status" size="sm" dot>
        {{ __(str_replace('_', ' ', (string) $booking->cargo_status)) }}
      </x-ui.badge>
    </div>
  </header>

  <div class="grid grid-cols-1 lg:grid-cols-12 gap-4 items-start min-w-0">
    <div class="lg:col-span-8 space-y-4 min-w-0">
      <x-maps.corridor-map
        map-id="adminShipmentMap"
        :title="__('Live Corridor Position')"
        height-class="min-h-[360px] sm:min-h-[430px]"
        :show-hud="$showHud"
        :initial-status="$booking->cargo_status"
        class="adm-panel"
      />

      <section class="adm-panel p-4 sm:p-5 min-w-0" aria-label="{{ __('Consignment Overview') }}">
        <header class="flex flex-wrap items-center justify-between gap-2 pb-3 mb-3.5 border-b border-slate-400/15">
          <div class="flex items-center gap-2.5 min-w-0">
            <span class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-xl border border-cyan-glow/30 bg-cyan-glow/10 text-cyan-glow">
              <x-icon name="map" :size="16" />
            </span>
            <h2 class="font-display text-sm font-semibold text-slate-100 truncate">{{ __('Consignment Overview') }}</h2>
          </div>

          @if ($booking->shipper)
            <a
              href="{{ route('admin.users.show', $booking->shipper->id) }}"
              class="inline-flex min-h-[40px] sm:min-h-[32px] items-center gap-1.5 rounded-full border border-sky-400/35 bg-sky-400/12 px-3 text-xs font-semibold text-sky-300 hover:bg-sky-400/20 hover:text-white transition whitespace-nowrap focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-400"
            >
              <span>{{ __('View Shipper Profile') }}</span>
              <span aria-hidden="true">&rarr;</span>
            </a>
          @endif
        </header>

        <div class="grid grid-cols-1 md:grid-cols-3 gap-3 text-xs">
          <div class="adm-panel-elevated p-3 space-y-1 min-w-0">
            <div class="text-[11px] font-semibold uppercase tracking-wider text-emerald-400">{{ __('Origin Pickup') }}</div>
            <div class="font-semibold text-slate-100 break-words">{{ $booking->origin_address ?: ($originHub?->name ?? $originLabel) }}</div>
            <p class="text-slate-400 truncate">{{ __('Origin Hub') }} &middot; {{ $originLabel }}</p>
            @if ($booking->shipper)
              <p class="pt-1 text-slate-300 truncate">{{ $booking->shipper->name }} &middot; {{ $booking->shipper->email }}</p>
            @endif
          </div>

          <div class="adm-panel-elevated p-3 space-y-1 min-w-0">
            <div class="text-[11px] font-semibold uppercase tracking-wider text-rose-400">{{ __('Destination Delivery') }}</div>
            <div class="font-semibold text-slate-100 break-words">{{ $booking->destination_address ?: ($destHub?->name ?? $destLabel) }}</div>
            <p class="text-slate-400 truncate">{{ __('Destination Hub') }} &middot; {{ $destLabel }}</p>
            @if ($booking->recipient_email || $booking->recipient_phone)
              <p class="pt-1 text-slate-300 truncate">{{ __('Recipient') }}: {{ $booking->recipient_email ?: $booking->recipient_phone }}</p>
            @endif
          </div>

          <dl class="adm-panel-elevated p-3 space-y-1.5 min-w-0">
            <div class="flex items-center justify-between gap-2">
              <dt class="text-slate-400">{{ __('Booking Type') }}</dt>
              <dd class="font-mono font-semibold text-slate-100">{{ __(str_replace('_', ' ', (string) $booking->booking_type)) }}</dd>
            </div>
            <div class="flex items-center justify-between gap-2">
              <dt class="text-slate-400">{{ __('Load') }}</dt>
              <dd class="font-mono tabular-nums font-semibold text-slate-100">
                {{ number_format((float) $booking->total_weight_kg, 1) }} kg &middot; {{ number_format((float) $booking->total_volume_cbm, 3) }} cbm
              </dd>
            </div>
            <div class="flex items-center justify-between gap-2">
              <dt class="text-slate-400">{{ __('Declared Value') }}</dt>
              <dd class="font-mono tabular-nums font-semibold text-slate-100">
                {{ $declaredFormatted }}
              </dd>
            </div>
            <div class="flex items-center justify-between gap-2">
              <dt class="text-slate-400">{{ __('Customs Channel') }}</dt>
              <dd>
                <x-ui.badge :tone="$channelTone" :status="$channelRaw" size="xs">
                  {{ __(str_replace('_', ' ', $channelRaw)) }}
                </x-ui.badge>
              </dd>
            </div>
            <div class="flex items-center justify-between gap-2">
              <dt class="text-slate-400">{{ __('Carrier') }}</dt>
              <dd class="font-semibold text-slate-100 truncate">{{ $carrierName ?: __('Carrier not assigned') }}</dd>
            </div>
          </dl>
        </div>
      </section>

      <section class="adm-table-shell min-w-0" aria-label="{{ __('Multi-Leg Chain') }}">
        <header class="shrink-0 px-4 py-3 border-b border-slate-400/15 bg-[#09101E] flex items-center justify-between gap-2">
          <div class="flex items-center gap-2 min-w-0">
            <x-icon name="route" :size="16" class="text-cyan-glow shrink-0" />
            <h2 class="font-display text-sm font-semibold text-slate-100 truncate">{{ __('Multi-Leg Chain') }}</h2>
          </div>
          <x-ui.badge tone="indigo" size="xs" class="font-mono tabular-nums shrink-0">{{ $booking->shipmentLegs->count() }} {{ __('Legs') }}</x-ui.badge>
        </header>

        @if ($booking->shipmentLegs->isNotEmpty())
          <div class="overflow-x-auto adm-thin-scroll">
            <table class="cockpit-table-card w-full text-left text-xs text-slate-300">
              <thead>
                <tr>
                  <th>#</th>
                  <th>{{ __('Stage') }}</th>
                  <th>{{ __('Corridor') }}</th>
                  <th>{{ __('Mode') }}</th>
                  <th class="text-right">{{ __('Distance') }}</th>
                  <th>{{ __('Customs') }}</th>
                  <th>{{ __('SLA') }}</th>
                  <th>{{ __('Status') }}</th>
                </tr>
              </thead>
              <tbody>
                @foreach ($booking->shipmentLegs as $leg)
                  @php
                    $legFromLabel = $leg->leg_type === 'FIRST_MILE' ? __('Pickup') : ($directory->formatHubLabel($leg->fromHub) ?: ($leg->from_hub_id ?? __('Pickup')));
                    $legToLabel = $leg->leg_type === 'LAST_MILE' ? __('Delivery') : ($directory->formatHubLabel($leg->toHub) ?: ($leg->to_hub_id ?? __('Delivery')));
                    $slaTone = match ($leg->sla_status ?? 'ON_TRACK') {
                      'BREACHED' => 'crimson',
                      'WARNING' => 'amber',
                      default => 'emerald',
                    };
                    $legCustomsStatus = $leg->customs_status ?: null;
                  @endphp
                  <tr>
                    <td data-label="#" class="font-mono font-bold text-sky-300 tabular-nums whitespace-nowrap">
                      <span class="block sm:hidden font-sans text-[10px] font-semibold uppercase tracking-wider text-slate-400 mb-0.5">#</span>
                      {{ $leg->sequence_order }}
                    </td>
                    <td data-label="{{ __('Stage') }}" class="font-semibold text-slate-100 whitespace-nowrap">
                      <span class="block sm:hidden text-[10px] font-semibold uppercase tracking-wider text-slate-400 mb-0.5">{{ __('Stage') }}</span>
                      {{ __(ucwords(strtolower(str_replace('_', ' ', (string) $leg->leg_type)))) }}
                    </td>
                    <td data-label="{{ __('Corridor') }}" class="text-slate-200 min-w-[180px]">
                      <span class="block sm:hidden text-[10px] font-semibold uppercase tracking-wider text-slate-400 mb-0.5">{{ __('Corridor') }}</span>
                      {{ $legFromLabel }} <span class="text-cyan-glow">&rarr;</span> {{ $legToLabel }}
                    </td>
                    <td data-label="{{ __('Mode') }}" class="whitespace-nowrap">
                      <span class="block sm:hidden text-[10px] font-semibold uppercase tracking-wider text-slate-400 mb-0.5">{{ __('Mode') }}</span>
                      <x-ui.badge tone="slate" size="xs">{{ __($leg->transport_mode) }}</x-ui.badge>
                    </td>
                    <td data-label="{{ __('Distance') }}" class="font-mono tabular-nums sm:text-right whitespace-nowrap">
                      <span class="block sm:hidden font-sans text-[10px] font-semibold uppercase tracking-wider text-slate-400 mb-0.5">{{ __('Distance') }}</span>
                      {{ $leg->distance_km === null ? '-' : number_format((float) $leg->distance_km, 2) . ' km' }}
                    </td>
                    <td data-label="{{ __('Customs') }}" class="min-w-[140px]">
                      <span class="block sm:hidden text-[10px] font-semibold uppercase tracking-wider text-slate-400 mb-0.5">{{ __('Customs') }}</span>
                      @if ($legCustomsStatus || $leg->customs_notes || $leg->customs_reference)
                        <div class="space-y-1">
                          @if ($legCustomsStatus)
                            <x-ui.badge :status="$legCustomsStatus" size="xs">
                              {{ __(str_replace('_', ' ', $legCustomsStatus)) }}
                            </x-ui.badge>
                          @endif
                          @if ($leg->customs_reference)
                            <div class="font-mono text-[11px] text-sky-300">{{ $leg->customs_reference }}</div>
                          @endif
                          @if ($leg->customs_notes)
                            <p class="text-[11px] text-slate-300 break-words leading-snug">{{ $leg->customs_notes }}</p>
                          @endif
                          @if ($leg->customs_cleared_at)
                            <div class="font-mono text-[10px] text-slate-400 tabular-nums">{{ $tzService->format($leg->customs_cleared_at, null, 'd M Y H:i') }}</div>
                          @endif
                        </div>
                      @else
                        <span class="text-slate-500">-</span>
                      @endif
                    </td>
                    <td data-label="{{ __('SLA') }}" class="whitespace-nowrap">
                      <span class="block sm:hidden text-[10px] font-semibold uppercase tracking-wider text-slate-400 mb-0.5">{{ __('SLA') }}</span>
                      <x-ui.badge :tone="$slaTone" size="xs">{{ __(str_replace('_', ' ', (string) ($leg->sla_status ?? 'ON_TRACK'))) }}</x-ui.badge>
                    </td>
                    <td data-label="{{ __('Status') }}" class="whitespace-nowrap">
                      <span class="block sm:hidden text-[10px] font-semibold uppercase tracking-wider text-slate-400 mb-0.5">{{ __('Status') }}</span>
                      <x-ui.badge :status="$leg->status" size="xs" dot data-leg-status-id="{{ $leg->id }}">
                        {{ __(str_replace('_', ' ', (string) $leg->status)) }}
                      </x-ui.badge>
                    </td>
                  </tr>
                @endforeach
              </tbody>
            </table>
          </div>
        @else
          <div class="p-4">
            <x-ui.empty-state
              icon="route"
              :title="__('No shipment legs generated yet')"
              :description="__('Multi-leg routing segments appear here once booking dispatch is initialized.')"
            />
          </div>
        @endif
      </section>

      <section class="adm-panel p-4 sm:p-5 space-y-3 min-w-0" aria-label="{{ __('Cargo & Customs Docs') }}">
        <header class="flex items-center justify-between gap-2 pb-3 border-b border-slate-400/15">
          <div class="flex items-center gap-2.5 min-w-0">
            <span class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-xl border border-indigo-400/35 bg-indigo-400/12 text-indigo-300">
              <x-icon name="shield" :size="16" />
            </span>
            <h2 class="font-display text-sm font-semibold text-slate-100 truncate">{{ __('Cargo & Customs Docs') }}</h2>
          </div>
          <x-ui.badge tone="indigo" size="xs" class="font-mono tabular-nums shrink-0">{{ $booking->customsDocuments->count() }}</x-ui.badge>
        </header>

        @if ($booking->customsDocuments->isNotEmpty())
          <div class="adm-table-shell">
            <div class="overflow-x-auto adm-thin-scroll">
              <table class="cockpit-table-card w-full text-left text-xs text-slate-300">
                <thead>
                  <tr>
                    <th>{{ __('Document') }}</th>
                    <th>{{ __('Document type') }}</th>
                    <th>{{ __('Status') }}</th>
                    <th>{{ __('Review notes') }}</th>
                    <th>{{ __('Uploaded') }}</th>
                  </tr>
                </thead>
                <tbody>
                  @foreach ($booking->customsDocuments as $document)
                    @php
                      $docTone = match ($document->verification_status) {
                        'VERIFIED' => 'emerald',
                        'REVISION_REQUIRED' => 'crimson',
                        default => 'amber',
                      };
                      $uploaderName = $customsActors[$document->uploaded_by] ?? null;
                      $reviewerName = $customsActors[$document->verified_by] ?? null;
                    @endphp
                    <tr>
                      <td data-label="{{ __('Document') }}" class="font-semibold text-slate-100 min-w-[160px]">
                        <span class="block sm:hidden text-[10px] font-semibold uppercase tracking-wider text-slate-400 mb-0.5">{{ __('Document') }}</span>
                        <div class="break-all text-sky-300">{{ $document->original_name }}</div>
                        @if ($document->size_bytes)
                          <div class="font-mono text-[10px] text-slate-400 tabular-nums">{{ number_format($document->size_bytes / 1024, 1) }} KB</div>
                        @endif
                      </td>
                      <td data-label="{{ __('Document type') }}" class="whitespace-nowrap">
                        <span class="block sm:hidden text-[10px] font-semibold uppercase tracking-wider text-slate-400 mb-0.5">{{ __('Document type') }}</span>
                        <x-ui.badge tone="slate" size="xs">{{ __(str_replace('_', ' ', (string) $document->document_type)) }}</x-ui.badge>
                      </td>
                      <td data-label="{{ __('Status') }}" class="whitespace-nowrap">
                        <span class="block sm:hidden text-[10px] font-semibold uppercase tracking-wider text-slate-400 mb-0.5">{{ __('Status') }}</span>
                        <x-ui.badge :tone="$docTone" :status="$document->verification_status" size="xs" />
                      </td>
                      <td data-label="{{ __('Review notes') }}" class="min-w-[180px]">
                        <span class="block sm:hidden text-[10px] font-semibold uppercase tracking-wider text-slate-400 mb-0.5">{{ __('Review notes') }}</span>
                        @if ($document->reviewer_notes)
                          <p class="text-slate-200 break-words leading-snug">{{ $document->reviewer_notes }}</p>
                        @else
                          <span class="text-slate-500">-</span>
                        @endif
                        @if ($reviewerName)
                          <div class="mt-0.5 text-[10px] text-slate-400">
                            {{ $reviewerName }}@if ($document->verified_at) &middot; {{ $tzService->format($document->verified_at, null, 'd M Y H:i') }}@endif
                          </div>
                        @endif
                      </td>
                      <td data-label="{{ __('Uploaded') }}" class="whitespace-nowrap">
                        <span class="block sm:hidden text-[10px] font-semibold uppercase tracking-wider text-slate-400 mb-0.5">{{ __('Uploaded') }}</span>
                        <div class="font-mono text-[11px] text-slate-300 tabular-nums">{{ $tzService->format($document->created_at, null, 'd M Y H:i') }}</div>
                        @if ($uploaderName)
                          <div class="text-[10px] text-slate-400 truncate max-w-[140px]">{{ $uploaderName }}</div>
                        @endif
                      </td>
                    </tr>
                  @endforeach
                </tbody>
              </table>
            </div>
          </div>
        @else
          <p class="text-xs text-slate-400">{{ __('No customs documents uploaded.') }}</p>
        @endif
      </section>

      @if ($booking->items->isNotEmpty() || $booking->inspectionPhotos->isNotEmpty())
        <section class="adm-panel p-4 sm:p-5 space-y-4 min-w-0" aria-label="{{ __('Cargo Items & Inspection Proofs') }}">
          <header class="flex items-center gap-2.5 pb-3 border-b border-slate-400/15">
            <span class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-xl border border-cyan-glow/30 bg-cyan-glow/10 text-cyan-glow">
              <x-icon name="box" :size="16" />
            </span>
            <h2 class="font-display text-sm font-semibold text-slate-100">{{ __('Linked Consignment Waybill & Cargo Items') }}</h2>
          </header>

          @if ($booking->items->isNotEmpty())
            <div class="adm-table-shell">
              <div class="overflow-x-auto adm-thin-scroll">
                <table class="cockpit-table-card w-full text-left text-xs text-slate-300">
                  <thead>
                    <tr>
                      <th>{{ __('Commodity Description') }}</th>
                      <th>{{ __('HS Code') }}</th>
                      <th>{{ __('Qty') }}</th>
                      <th class="text-right">{{ __('Weight (kg)') }}</th>
                    </tr>
                  </thead>
                  <tbody>
                    @foreach ($booking->items as $item)
                      <tr>
                        <td data-label="{{ __('Commodity Description') }}" class="font-semibold text-slate-100">
                          <span class="block sm:hidden text-[10px] font-semibold uppercase tracking-wider text-slate-400 mb-0.5">{{ __('Commodity Description') }}</span>
                          {{ $item->commodity_description ?? $item->item_name ?? __('Cargo Item') }}
                        </td>
                        <td data-label="{{ __('HS Code') }}" class="font-mono text-cyan-glow whitespace-nowrap">
                          <span class="block sm:hidden font-sans text-[10px] font-semibold uppercase tracking-wider text-slate-400 mb-0.5">{{ __('HS Code') }}</span>
                          {{ $item->hs_code ?? '-' }}
                        </td>
                        <td data-label="{{ __('Qty') }}" class="font-mono tabular-nums whitespace-nowrap">
                          <span class="block sm:hidden font-sans text-[10px] font-semibold uppercase tracking-wider text-slate-400 mb-0.5">{{ __('Qty') }}</span>
                          {{ $item->quantity ?? 1 }} {{ $item->package_type ? __(str_replace('_', ' ', (string) $item->package_type)) : __('Pkg') }}
                        </td>
                        <td data-label="{{ __('Weight (kg)') }}" class="font-mono tabular-nums sm:text-right whitespace-nowrap">
                          <span class="block sm:hidden font-sans text-[10px] font-semibold uppercase tracking-wider text-slate-400 mb-0.5">{{ __('Weight (kg)') }}</span>
                          {{ number_format((float) ($item->weight_kg ?? 0), 1) }}
                        </td>
                      </tr>
                    @endforeach
                  </tbody>
                </table>
              </div>
            </div>
          @endif

          @if ($booking->inspectionPhotos->isNotEmpty())
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3">
              @foreach ($booking->inspectionPhotos as $photo)
                <figure class="adm-panel-elevated overflow-hidden">
                  <a href="{{ route('admin.photos.show', $photo->id, false) }}" target="_blank" rel="noopener noreferrer" class="block aspect-video bg-[#0B1222] overflow-hidden">
                    <img
                      src="{{ route('admin.photos.show', $photo->id, false) }}"
                      alt="{{ $photo->caption ?? __(str_replace('_', ' ', (string) $photo->stage)) }}"
                      loading="lazy" decoding="async"
                      class="h-full w-full object-cover hover:scale-105 transition-transform duration-300"
                    >
                  </a>
                  <figcaption class="p-2.5 flex items-center justify-between gap-2 text-[11px]">
                    <x-ui.badge tone="cyan" size="xs">{{ __(str_replace('_', ' ', (string) $photo->stage)) }}</x-ui.badge>
                    <span class="font-mono text-slate-400 tabular-nums">{{ $tzService->format($photo->created_at, null, 'd M Y H:i') }}</span>
                  </figcaption>
                </figure>
              @endforeach
            </div>
          @endif
        </section>
      @endif
    </div>

    <div class="lg:col-span-4 space-y-4 min-w-0">
      <section class="adm-panel p-4 sm:p-5 space-y-4 min-w-0" aria-label="{{ __('Financial & Governance') }}">
        <header class="flex items-center gap-2.5 pb-3 border-b border-slate-400/15">
          <span class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-xl border border-indigo-400/35 bg-indigo-400/12 text-indigo-300">
            <x-icon name="shield" :size="16" />
          </span>
          <h2 class="font-display text-sm font-semibold text-slate-100">{{ __('Financial & Governance') }}</h2>
        </header>

        <div class="space-y-2">
          <h3 class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">{{ __('Master Invoices Ledger') }}</h3>
          @forelse ($booking->invoices as $inv)
            <div class="adm-panel-elevated px-3 py-2.5 flex items-center justify-between gap-2 min-w-0">
              <div class="min-w-0">
                <div class="font-mono text-xs font-bold text-sky-300 truncate">{{ $inv->invoice_number }}</div>
                <div class="mt-0.5 flex flex-wrap items-center gap-1.5 text-[11px] text-slate-300 font-mono tabular-nums">
                  <span>{{ $fx->convertFromIdr((float) $inv->total_invoice_amount, $activeCurrency)['formatted'] }}</span>
                  <x-ui.badge :status="$inv->payment_status" size="xs">{{ __(str_replace('_', ' ', (string) $inv->payment_status)) }}</x-ui.badge>
                </div>
              </div>
              <a
                href="{{ route('admin.invoices.show', $inv->id) }}"
                class="shrink-0 min-h-[38px] lg:min-h-[30px] inline-flex items-center rounded-full border border-sky-400/35 bg-sky-400/12 px-3 text-[11px] font-semibold text-sky-200 hover:bg-sky-400/20 hover:text-white transition whitespace-nowrap focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-sky-400"
              >
                {{ __('Open Invoice') }}
              </a>
            </div>
          @empty
            <p class="text-xs text-slate-400">{{ __('No invoices linked to this shipment.') }}</p>
          @endforelse
        </div>

        <div class="space-y-2 pt-2 border-t border-slate-400/15">
          <div class="flex items-center justify-between gap-2">
            <h3 class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">{{ __('Escrow Vault & Milestone Allocation') }}</h3>
            <a href="{{ route('admin.finance.escrow') }}" class="text-[11px] font-semibold text-sky-400 hover:underline">{{ __('Open Escrow Ledger') }} &rarr;</a>
          </div>
          @if ($escrow)
            <div class="adm-panel-elevated p-3 space-y-2 text-xs">
              <div class="flex items-center justify-between gap-2">
                <span class="text-slate-400">{{ __('Status') }}</span>
                <x-ui.badge :status="$escrow->escrow_status" size="xs">{{ $escrow->refundDisbursementState() ? __('refund.status.' . $escrow->refundDisbursementState()) : __(str_replace('_', ' ', (string) $escrow->escrow_status)) }}</x-ui.badge>
              </div>
              <div class="flex items-center justify-between gap-2">
                <span class="text-slate-400">{{ __('Locked Amount') }}</span>
                <span class="font-mono tabular-nums font-semibold text-slate-100">{{ $fx->convertFromIdr($lockedEscrow, $activeCurrency)['formatted'] }}</span>
              </div>
              <div class="flex items-center justify-between gap-2">
                <span class="text-slate-400">{{ __('Total Disbursed') }}</span>
                <span class="font-mono tabular-nums font-semibold text-emerald-300">{{ $fx->convertFromIdr($releasedEscrow, $activeCurrency)['formatted'] }}</span>
              </div>
              @if ($escrow->approved_refund_amount !== null || $escrow->refunded_amount !== null)
                <div class="flex items-center justify-between gap-2">
                  <span class="text-slate-400">{{ __('Refund amount') }}</span>
                  <span class="font-mono tabular-nums font-semibold text-amber-300">{{ $fx->convertFromIdr((float) ($escrow->approved_refund_amount ?? $escrow->refunded_amount), $activeCurrency)['formatted'] }}</span>
                </div>
              @endif
              @if ((float) ($escrow->demurrage_amount ?? 0) > 0)
                <div class="flex items-center justify-between gap-2">
                  <span class="text-slate-400">{{ __('Hub Demurrage') }}</span>
                  <span class="font-mono tabular-nums font-semibold text-sky-300">{{ $fx->convertFromIdr((float) $escrow->demurrage_amount, $activeCurrency)['formatted'] }}</span>
                </div>
              @endif
            </div>
          @else
            <p class="text-xs text-slate-400">{{ __('No escrow ledger recorded for this shipment.') }}</p>
          @endif
        </div>

        <div class="space-y-2 pt-2 border-t border-slate-400/15">
          <h3 class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">{{ __('Incidents') }}</h3>
          @forelse ($incidents as $inc)
            @php $incPending = $inc->isPending(); @endphp
            <div class="rounded-xl border {{ $incPending ? 'border-rose-500/30 bg-rose-500/[0.08]' : 'border-slate-400/20 bg-slate-400/[0.05]' }} px-3 py-2 flex items-center justify-between gap-2 min-w-0">
              <div class="min-w-0">
                <div class="font-mono text-xs font-semibold {{ $incPending ? 'text-rose-300' : 'text-slate-200' }} truncate">{{ $inc->incident_ticket_no }}</div>
                <div class="text-[11px] text-slate-300 truncate">{{ __(str_replace('_', ' ', (string) $inc->incident_type)) }} &middot; {{ __(str_replace('_', ' ', (string) $inc->approval_status)) }}</div>
              </div>
              <a
                href="{{ route('admin.incidents.show', $inc->id) }}"
                class="shrink-0 min-h-[38px] lg:min-h-[30px] inline-flex items-center rounded-full border {{ $incPending ? 'border-rose-400/40 bg-rose-500/18 text-rose-200 hover:bg-rose-500/30 focus-visible:ring-rose-400' : 'border-sky-400/35 bg-sky-400/12 text-sky-200 hover:bg-sky-400/20 focus-visible:ring-sky-400' }} px-3 text-[11px] font-semibold hover:text-white transition whitespace-nowrap focus-visible:outline-none focus-visible:ring-2"
              >
                {{ $incPending ? __('Adjudicate') : __('Inspect') }}
              </a>
            </div>
          @empty
            <p class="text-xs text-slate-400">{{ __('No incidents reported for this shipment.') }}</p>
          @endforelse
        </div>

        @if ($booking->epod)
          <div class="space-y-1.5 pt-2 border-t border-slate-400/15 text-xs">
            <h3 class="text-[11px] font-semibold uppercase tracking-wider text-emerald-400">{{ __('e-POD Signed') }}</h3>
            <div class="adm-panel-elevated p-3 space-y-1">
              <div class="font-semibold text-slate-100">{{ $booking->epod->recipient_name }}</div>
              <div class="font-mono text-[11px] text-slate-400 tabular-nums">
                {{ $tzService->format($booking->epod->confirmed_at ?? $booking->epod->created_at, null, 'd M Y, H:i') }}
              </div>
            </div>
          </div>
        @endif

        @if ($booking->cargo_status === 'DELIVERED' || $booking->rating)
          <div class="space-y-1.5 pt-2 border-t border-slate-400/15 text-xs">
            <h3 class="text-[11px] font-semibold uppercase tracking-wider text-amber-300">{{ __('Customer Shipment Rating') }}</h3>
            <div class="adm-panel-elevated p-3 space-y-1.5">
              @if ($booking->rating)
                <div class="flex items-center justify-between gap-2">
                  <span class="font-mono text-sm font-bold text-amber-300 tabular-nums" aria-label="{{ __(':star out of 5 stars', ['star' => $booking->rating->rating]) }}">
                    {{ str_repeat('★', (int) $booking->rating->rating) }}{{ str_repeat('☆', max(0, 5 - (int) $booking->rating->rating)) }}
                  </span>
                  <x-ui.badge tone="emerald" size="xs" class="font-mono tabular-nums">{{ $booking->rating->rating }}/5</x-ui.badge>
                </div>
                @if ($booking->rating->comment)
                  <p class="text-slate-200 break-words leading-snug">{{ $booking->rating->comment }}</p>
                @endif
                <div class="font-mono text-[11px] text-slate-400 tabular-nums">
                  {{ $tzService->format($booking->rating->updated_at ?? $booking->rating->created_at, null, 'd M Y, H:i') }}
                </div>
              @else
                <p class="text-slate-400">{{ __('Awaiting customer delivery rating.') }}</p>
              @endif
            </div>
          </div>
        @endif
      </section>

      <section class="adm-panel overflow-hidden flex flex-col min-w-0" aria-label="{{ __('Corridor Milestone Feed') }}">
        <header class="shrink-0 px-4 py-3 border-b border-slate-400/15 bg-[#09101E] flex items-center justify-between gap-2">
          <div class="flex items-center gap-2 min-w-0">
            <x-icon name="clipboard" :size="16" class="text-cyan-glow shrink-0" />
            <h2 class="font-display text-sm font-semibold text-slate-100 truncate">{{ __('Corridor Milestone Feed') }}</h2>
          </div>
          <span class="font-mono text-[11px] tabular-nums text-slate-400">{{ $booking->trackingEvents->count() }}</span>
        </header>

        <div class="p-3.5 space-y-2.5 max-h-[440px] overflow-y-auto adm-thin-scroll" data-milestone-feed="admin">
          @forelse ($booking->trackingEvents as $event)
            <div class="rounded-xl border border-slate-400/15 bg-[#111B33] p-3 space-y-1">
              <div class="flex items-center justify-between gap-2">
                <x-ui.badge :status="$event->current_status" size="xs">
                  {{ __(str_replace('_', ' ', (string) $event->current_status)) }}
                </x-ui.badge>
                <span class="font-mono text-[11px] tabular-nums text-slate-400">
                  {{ $tzService->format($event->effectiveTimestamp(), null, 'd M, H:i T') }}
                </span>
              </div>
              <h3 class="text-xs font-semibold text-slate-100">{{ $event->event_name }}</h3>
              @if ($metadata = $event->displayMetadata(staff: true))
                <p class="text-[11px] text-slate-400">{{ $metadata }}</p>
              @endif
              @if ($event->hasPositionEvidence() || ($event->location_source === 'operator_report' && $event->latitude !== null))
                <div class="font-mono text-[11px] tabular-nums text-slate-400">
                  {{ number_format((float) $event->latitude, 4) }}, {{ number_format((float) $event->longitude, 4) }}
                </div>
              @endif
            </div>
          @empty
            <x-ui.empty-state
              icon="clipboard"
              :title="__('No events logged yet')"
              :description="__('Tracking milestones will appear as cargo clears each corridor checkpoint.')"
            />
          @endforelse
        </div>
      </section>
    </div>
  </div>
</div>
@endsection

@push('scripts')
  @include('components.maps.corridor-map-init', [
    'mapElementId' => 'adminShipmentMap',
    'pollUrl' => route('admin.shipments.live', $booking->id, false),
  ])
@endpush

