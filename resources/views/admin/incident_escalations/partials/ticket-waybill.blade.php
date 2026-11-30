@inject('fx', 'App\Modules\Shared\Services\ExchangeRateService')
@inject('tz', 'App\Modules\Shared\Services\UserTimezoneService')
@php
  $activeCurrency = $fx->activeCurrency();
  $fmt = fn (float $amount): string => $fx->convertFromIdr($amount, $activeCurrency)['formatted'];
  $adminUser = auth('admin')->user();
  $isCustomerReporter = $incident->reported_by_role === 'CUSTOMER';
  $reporterName = $isCustomerReporter
      ? ($incident->cargoBooking?->shipper?->name ?? __('Customer'))
      : ($incident->reporter?->user?->name ?? __('Terminal Field Officer'));
  $reporterEmail = $isCustomerReporter
      ? ($incident->cargoBooking?->shipper?->email ?? '-')
      : ($incident->reporter?->user?->email ?? '-');
@endphp

<section class="adm-panel p-5 min-w-0" aria-label="{{ __('Escalation Ticket Details') }}">
  <header class="flex items-center gap-2.5 pb-3.5 mb-4 border-b border-slate-400/15">
    <span class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-xl border border-crimson-glow/35 bg-crimson-glow/10 text-[#FDA4AF]">
      <x-icon name="alert" :size="16" />
    </span>
    <h2 class="font-display text-sm font-semibold text-slate-100">{{ __('Escalation Ticket Details') }}</h2>
  </header>

  <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 mb-4">
    <div class="adm-panel-elevated p-3 min-w-0">
      <div class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">{{ __('Incident Category') }}</div>
      <div class="mt-1 font-semibold text-[#FDA4AF] break-words">{{ __(str_replace('_', ' ', (string) $incident->incident_type)) }}</div>
    </div>

    <div class="adm-panel-elevated p-3 min-w-0">
      <div class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">{{ __('Requested Emergency Cost') }}</div>
      <div class="mt-1 font-mono font-semibold text-slate-100 tabular-nums">
        @if($incident->requested_amount > 0)
          {{ $fmt((float) $incident->requested_amount) }}
        @else
          {{ __('No Financial Disbursement') }}
        @endif
      </div>
    </div>
  </div>

  <dl class="space-y-2.5 text-xs">
    <div class="flex items-center justify-between gap-2 border-b border-slate-400/15 pb-2">
      <dt class="text-slate-400">{{ __('Ticket Reference') }}</dt>
      <dd class="font-mono font-bold text-cyan-glow tabular-nums">{{ $incident->incident_ticket_no }}</dd>
    </div>

    <div class="flex items-start justify-between gap-2 border-b border-slate-400/15 pb-2">
      <dt class="text-slate-400 shrink-0">{{ $isCustomerReporter ? __('Reported By') : __('Reporting Officer') }}</dt>
      <dd class="text-right min-w-0">
        <div class="font-semibold text-slate-100 break-words">
          {{ $reporterName }}
          @if($isCustomerReporter)
            <span class="ml-1 text-[11px] font-medium text-amber-glow">({{ __('Shipper') }})</span>
          @endif
        </div>
        <div class="text-slate-400 break-all">{{ $reporterEmail }}</div>
      </dd>
    </div>

    <div class="flex items-center justify-between gap-2 border-b border-slate-400/15 pb-2">
      <dt class="text-slate-400">{{ __('SLA Response Target') }}</dt>
      <dd class="font-mono text-slate-100 tabular-nums">{{ __(':minutes Minutes', ['minutes' => $incident->sla_response_minutes ?? 60]) }}</dd>
    </div>

    <div class="flex items-start justify-between gap-2 border-b border-slate-400/15 pb-2">
      <dt class="text-slate-400 shrink-0">{{ __('BAP / Evidence Ref') }}</dt>
      <dd class="text-right min-w-0">
        @if($incident->bap_document_path)
          <code class="font-mono text-cyan-glow break-all">{{ $incident->bap_document_path }}</code>
        @else
          <span class="text-slate-400">{{ __('Digital field log attached in notes') }}</span>
        @endif
      </dd>
    </div>

    <div class="flex items-center justify-between gap-2">
      <dt class="text-slate-400">{{ __('Escalated At') }}</dt>
      <dd class="font-mono text-slate-300 tabular-nums">{{ $incident->created_at ? $tz->format($incident->created_at, $adminUser, 'd M Y, H:i T') : '-' }}</dd>
    </div>
  </dl>
</section>

<section class="adm-panel p-5 min-w-0" aria-label="{{ __('Affected Consignment Waybill') }}">
  <header class="flex items-center gap-2.5 pb-3.5 mb-4 border-b border-slate-400/15">
    <span class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-xl border border-cyan-glow/30 bg-cyan-glow/10 text-cyan-glow">
      <x-icon name="box" :size="16" />
    </span>
    <h2 class="font-display text-sm font-semibold text-slate-100">{{ __('Affected Consignment Waybill') }}</h2>
  </header>

  @if($incident->cargoBooking)
    @php
      $booking = $incident->cargoBooking;
      $sortedLegs = ($booking->shipmentLegs ?? collect())->sortBy('sequence_order')->values();
      $linehaulLeg = $sortedLegs->first(fn ($l) => in_array($l->leg_type, [
          \App\Modules\Shared\Models\OpsShipmentLeg::TYPE_INTERNATIONAL_LINEHAUL,
          \App\Modules\Shared\Models\OpsShipmentLeg::TYPE_DOMESTIC_LINEHAUL,
      ], true));
      $corridorOrigin = $linehaulLeg?->fromHub?->name
          ?? $linehaulLeg?->from_hub_id
          ?? $booking->originHub?->name
          ?? $booking->route?->originPort?->name
          ?? $booking->origin_hub_id
          ?? __('Origin');
      $corridorDest = $linehaulLeg?->toHub?->name
          ?? $linehaulLeg?->to_hub_id
          ?? $booking->destinationHub?->name
          ?? $booking->route?->destinationPort?->name
          ?? $booking->destination_hub_id
          ?? __('Destination');
    @endphp
    <dl class="space-y-2.5 text-xs">
      <div class="flex items-center justify-between gap-2 border-b border-slate-400/15 pb-2">
        <dt class="text-slate-400">{{ __('Waybill Resi') }}</dt>
        <dd class="font-mono font-bold text-cyan-glow tabular-nums">{{ $booking->tracking_number }}</dd>
      </div>

      <div class="adm-panel-elevated p-3 min-w-0">
        <dt class="text-[11px] font-semibold uppercase tracking-wider text-slate-400">{{ __('Route Corridor') }}</dt>
        <dd class="mt-1 font-semibold text-slate-100 break-words">
          {{ $corridorOrigin }}
          <span class="text-cyan-glow mx-1" aria-hidden="true">&rarr;</span>
          {{ $corridorDest }}
        </dd>
      </div>

      <div class="flex items-center justify-between gap-2 border-b border-slate-400/15 pb-2">
        <dt class="text-slate-400">{{ __('Cargo Status') }}</dt>
        <dd>
          <x-ui.badge :status="$incident->cargoBooking->cargo_status" size="xs">{{ __(str_replace('_', ' ', (string) $incident->cargoBooking->cargo_status)) }}</x-ui.badge>
        </dd>
      </div>

      <div class="flex items-center justify-between gap-2">
        <dt class="text-slate-400">{{ __('Shipper Account') }}</dt>
        <dd class="font-medium text-slate-100 text-right break-words">{{ $incident->cargoBooking->shipper?->name ?? '-' }}</dd>
      </div>
    </dl>
  @else
    <p class="text-xs text-slate-400">{{ __('No specific cargo booking linked to this escalation ticket.') }}</p>
  @endif
</section>
