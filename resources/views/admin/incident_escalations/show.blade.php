@extends('layouts.dashboard')

@section('title', __('Incident Escalation Dossier: :ticket', ['ticket' => $incident->incident_ticket_no]))

@section('content')
@inject('fx', 'App\Modules\Shared\Services\ExchangeRateService')
@inject('tz', 'App\Modules\Shared\Services\UserTimezoneService')
@php
  $activeCurrency = $fx->activeCurrency();
  $fmt = fn (float $amount): string => $fx->convertFromIdr($amount, $activeCurrency)['formatted'];
  $adminUser = auth('admin')->user();
  $booking = $incident->cargoBooking;
  $eligibleReroute = $canReroute ?? (
      $booking
      && $booking->invoices->contains('payment_status', \App\Modules\Shared\Models\AdmInvoice::STATUS_PAID_SETTLED)
      && ! in_array($booking->cargo_status, ['DELIVERED', 'CANCELLED', 'FAILED'], true)
  );
  $statusBadge = match(true) {
    $incident->approval_status === 'APPROVED_REFUND' => ['tone' => 'cyan', 'label' => __('FULL REFUND APPROVED')],
    $incident->approval_status === 'APPROVED_PARTIAL_DEMURRAGE' => ['tone' => 'indigo', 'label' => __('DEMURRAGE & PARTIAL REFUND')],
    $incident->approval_status === 'APPROVED_BY_ADMIN' => ['tone' => 'emerald', 'label' => __('APPROVED BY ADMIN')],
    in_array($incident->approval_status, ['PENDING', 'PENDING_REVIEW'], true) => ['tone' => 'amber', 'label' => __('PENDING ADJUDICATION')],
    default => ['tone' => 'crimson', 'label' => __('REJECTED')],
  };
@endphp

<div class="space-y-4 min-w-0 pb-20">
  <header class="adm-panel px-4 py-3 sm:px-5 flex flex-wrap items-center justify-between gap-3 min-w-0">
    <nav aria-label="{{ __('Breadcrumb') }}" class="flex flex-wrap items-center gap-2 text-xs min-w-0">
      <a
        href="{{ route('admin.incidents.index') }}"
        class="inline-flex min-h-[44px] sm:min-h-0 items-center gap-1.5 font-semibold text-cyan-glow hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow rounded"
      >
        <span aria-hidden="true">&larr;</span>
        <span>{{ __('Field Incident Queue') }}</span>
      </a>
      <span class="text-slate-500" aria-hidden="true">/</span>
      <span class="font-mono font-bold text-[#38BDF8] tabular-nums truncate">{{ $incident->incident_ticket_no }}</span>
      @if($incident->cargoBooking?->tracking_number)
        <span class="hidden sm:inline font-mono text-xs text-slate-400">&middot; {{ $incident->cargoBooking->tracking_number }}</span>
      @endif
    </nav>

    <x-ui.badge :tone="$statusBadge['tone']" size="sm" dot class="shrink-0">{{ $statusBadge['label'] }}</x-ui.badge>
  </header>

  @if($errors->any())
    <x-ui.alert type="danger">{{ $errors->first() }}</x-ui.alert>
  @endif

  <div class="grid grid-cols-1 lg:grid-cols-12 gap-4 items-start min-w-0">
    <div class="lg:col-span-6 space-y-4 min-w-0">
      @include('admin.incident_escalations.partials.ticket-waybill')
    </div>
    <div class="lg:col-span-6 space-y-4 min-w-0">
      @include('admin.incident_escalations.partials.notes-adjudication')
    </div>
  </div>

  @if ($booking)
    @php
      $rerouteLegs = ($booking->shipmentLegs ?? collect())
          ->filter(fn ($leg) => ! $leg->isLocalDeliveryStep())
          ->values();
      $hubOptions = collect();
      foreach ($rerouteLegs as $rLeg) {
          if ($rLeg->fromHub) {
              $hubOptions->put($rLeg->fromHub->id, $rLeg->fromHub->id.' - '.$rLeg->fromHub->name.' ('.$rLeg->fromHub->city.')');
          }
          if ($rLeg->toHub) {
              $hubOptions->put($rLeg->toHub->id, $rLeg->toHub->id.' - '.$rLeg->toHub->name.' ('.$rLeg->toHub->city.')');
          }
      }
      foreach (\App\Modules\Shared\Services\CockpitMapService::activeHubs() as $activeHub) {
          if (! $hubOptions->has($activeHub->id)) {
              $hubOptions->put($activeHub->id, $activeHub->id.' - '.$activeHub->name.' ('.$activeHub->city.')');
          }
      }
      $corridorPairs = $rerouteLegs
          ->map(fn ($l) => [$l->from_hub_id, $l->to_hub_id])
          ->filter(fn ($p) => ! empty($p[0]) && ! empty($p[1]))
          ->values();
      $matchingRoutes = \App\Modules\Shared\Models\Route::with(['originPort', 'destinationPort'])
          ->where('is_active', true)
          ->where(function ($q) use ($booking, $corridorPairs): void {
              if ($booking->route_id) {
                  $q->orWhere('id', $booking->route_id);
              }
              foreach ($corridorPairs as [$fromId, $toId]) {
                  $q->orWhere(fn ($sq) => $sq->where('origin_port_id', $fromId)->where('destination_port_id', $toId));
              }
          })
          ->get();
      $routeOptions = $matchingRoutes->mapWithKeys(fn ($r): array => [
          $r->id => ($r->originPort?->id ?? $r->origin_port_id).' -> '.($r->destinationPort?->id ?? $r->destination_port_id).' ('.$r->transport_mode.')',
      ]);
      $selectedExcludedHub = old('excluded_hub', request('excluded_hub'));
      $selectedExcludedRoute = old('excluded_route', request('excluded_route'));
    @endphp
    <section class="adm-panel overflow-hidden min-w-0" aria-label="{{ __('Smart Alternate Route Recommender') }}">
      <header class="flex items-center gap-2.5 px-5 py-3.5 border-b border-slate-400/15">
        <span class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-xl border border-cyan-glow/30 bg-cyan-glow/10 text-cyan-glow">
          <x-icon name="route" :size="16" />
        </span>
        <h2 class="font-display text-sm font-semibold text-slate-100">{{ __('Smart Alternate Route Recommender') }}</h2>
      </header>

      <div class="p-5 min-w-0">
        <p class="mb-3 font-mono text-sm text-cyan-glow">{{ $booking->tracking_number }}</p>
        @if (! $eligibleReroute)
          <x-ui.alert type="info" :dismissible="false">
            {{ __('Alternate route rerouting is only available for paid, non-terminal shipments.') }}
          </x-ui.alert>
        @else
          <form action="{{ route('admin.incidents.show', $incident) }}" method="GET" class="grid gap-3 sm:grid-cols-[1fr_1fr_auto] sm:items-end">
            <input type="hidden" name="reroute" value="1">
            <x-ui.select
              name="excluded_hub"
              :label="__('Affected Hub')"
              :placeholder="__('-- None --')"
              :options="$hubOptions->all()"
              :selected="$selectedExcludedHub"
              :error="$errors->first('excluded_hub')"
            />
            <x-ui.select
              name="excluded_route"
              :label="__('Affected Corridor')"
              :placeholder="__('-- None --')"
              :options="$routeOptions->all()"
              :selected="$selectedExcludedRoute"
              :error="$errors->first('excluded_route')"
            />
            <x-ui.button type="submit" variant="secondary">{{ __('Find Routes') }}</x-ui.button>
          </form>

          @if ($recommendations !== null)
            @if ($recommendations['summary'])
              <p class="my-3 text-sm text-slate-300">{{ $recommendations['summary'] }}</p>
            @endif
            <div class="mt-4 space-y-3">
              @forelse ($recommendations['options'] as $option)
                @php
                  $deltaTariff = (float) ($option['delta_tariff'] ?? 0);
                  $deltaFormatted = ($deltaTariff > 0 ? '+' : ($deltaTariff < 0 ? '-' : '')) . $fmt(abs($deltaTariff));
                @endphp
                <form action="{{ route('admin.incidents.reroute', $incident) }}" method="POST" class="adm-panel-elevated p-3">
                  @csrf
                  <input type="hidden" name="excluded_hub" value="{{ request('excluded_hub') }}">
                  <input type="hidden" name="excluded_route" value="{{ request('excluded_route') }}">
                  <input type="hidden" name="choice" value="{{ $option['choice'] }}">
                  <p class="font-mono text-sm text-slate-100">{{ implode(' → ', $option['hubs']) }}</p>
                  <p class="mt-1 text-xs text-slate-400">{{ __(':hours · :tariff estimated difference', ['hours' => sprintf('%+d h', $option['delta_hours']), 'tariff' => $deltaFormatted]) }}</p>
                  <div class="mt-3 flex flex-wrap items-center gap-3">
                    <label class="inline-flex min-h-[44px] items-center gap-2 text-xs text-slate-200 cursor-pointer">
                      <input type="checkbox" name="confirm" value="1" required class="h-4 w-4 rounded accent-cyan-glow"> {{ __('Confirm this route change') }}
                    </label>
                    <x-ui.button type="submit" size="sm">{{ __('Apply Reroute') }}</x-ui.button>
                  </div>
                  @error('confirm')
                    <p role="alert" class="mt-1 text-xs font-medium text-[#FDA4AF]">{{ $message }}</p>
                  @enderror
                </form>
              @empty
                <p class="text-sm text-slate-400">{{ __('No eligible alternate route is available.') }}</p>
              @endforelse
            </div>
          @endif
        @endif
      </div>
    </section>
  @endif

  @if ($incident->reported_by_role === 'CUSTOMER')
    <section class="adm-panel p-5 min-w-0" aria-label="{{ __('Customer Claim') }}">
      <header class="flex items-center justify-between gap-2.5 pb-3.5 mb-3 border-b border-slate-400/15">
        <div class="flex items-center gap-2.5 min-w-0">
          <span class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-xl border border-amber-glow/35 bg-amber-glow/10 text-amber-glow">
            <x-icon name="alert" :size="16" />
          </span>
          <h2 class="font-display text-sm font-semibold text-slate-100">{{ __('Customer Claim') }}</h2>
        </div>
        <span class="text-xs font-medium text-slate-300 truncate">{{ $incident->cargoBooking?->shipper?->name ?? __('Customer') }}</span>
      </header>
      <p class="text-sm font-semibold text-slate-100">{{ $incident->claim_category ? __(str_replace('_', ' ', (string) $incident->claim_category)) : '-' }}</p>
      <p class="mt-2 whitespace-pre-line break-words text-sm text-slate-300">{{ $incident->claim_description }}</p>
    </section>
  @endif

  @if ($incident->cargoBooking)
    @php
      $galleryPhotos = $incident->reported_by_role === 'CUSTOMER'
        ? $incident->cargoBooking->inspectionPhotos->where('incident_escalation_id', $incident->id)
        : $incident->cargoBooking->inspectionPhotos;
    @endphp
    <section class="adm-panel overflow-hidden min-w-0" aria-label="{{ __('Cargo Condition Photo Proof') }}">
      <header class="flex items-center gap-2.5 px-5 py-3.5 border-b border-slate-400/15">
        <span class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-xl border border-cyan-glow/30 bg-cyan-glow/10 text-cyan-glow">
          <x-icon name="radar" :size="16" />
        </span>
        <h2 class="font-display text-sm font-semibold text-slate-100">{{ __('Cargo Condition Photo Proof') }}</h2>
      </header>

      <div class="p-5 min-w-0">
        @if ($galleryPhotos && $galleryPhotos->isNotEmpty())
          <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
            @foreach ($galleryPhotos as $photo)
              <figure class="adm-panel-elevated overflow-hidden">
                <a href="{{ route('admin.photos.show', $photo->id, false) }}" target="_blank" rel="noopener noreferrer" class="block aspect-video bg-[#0B1222] overflow-hidden">
                  <img
                    src="{{ route('admin.photos.show', $photo->id, false) }}"
                    alt="{{ $photo->caption ?? __(str_replace('_', ' ', (string) $photo->stage)) }}"
                    loading="lazy" decoding="async"
                    class="h-full w-full object-cover hover:scale-105 transition-transform duration-300"
                  >
                </a>
                <figcaption class="p-3 space-y-1 text-xs">
                  <div class="flex items-center justify-between gap-2">
                    <x-ui.badge tone="cyan" size="xs">{{ __(str_replace('_', ' ', (string) $photo->stage)) }}</x-ui.badge>
                    <span class="font-mono text-[10px] text-slate-400">{{ number_format($photo->size_bytes / 1024, 1) }} KB</span>
                  </div>
                  @if ($photo->caption)
                    <p class="text-slate-300 truncate">{{ $photo->caption }}</p>
                  @endif
                  <p class="font-mono text-[10px] text-slate-400">{{ $photo->created_at ? $tz->format($photo->created_at, $adminUser, 'd M Y H:i') : '-' }}</p>
                </figcaption>
              </figure>
            @endforeach
          </div>
        @else
          <x-ui.empty-state
            icon="radar"
            :title="__('No inspection photos uploaded')"
            :description="__('Optional cargo condition proofs captured at Hub Receive, Incident, or e-POD stages appear here.')"
          />
        @endif
      </div>
    </section>
  @endif
</div>
@endsection
