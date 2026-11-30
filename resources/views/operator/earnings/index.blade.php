@extends('layouts.dashboard')

@section('title', __('Earnings & Payouts'))
@section('operator-viewport-lock', '1')

@section('content')
@inject('fx', 'App\Modules\Shared\Services\ExchangeRateService')
@php
    $bookingsIndexRoute = 'operator.bookings.index';
    $bookingShowRoute = 'operator.bookings.show';

    $activeCurrency = $fx->activeCurrency();

    $pendingAmount = max(0.0, (float) $pendingEscrow);
    $readyAmount = max(0.0, (float) $readyToPay);
    $disbursedAmount = max(0.0, (float) $disbursed);
    $settledAmount = $readyAmount + $disbursedAmount;
    $totalEarnedAmount = $pendingAmount + $settledAmount;

    $settledPct = $totalEarnedAmount > 0
        ? (int) round(($settledAmount / $totalEarnedAmount) * 100)
        : 0;
    $disbursedPct = $totalEarnedAmount > 0
        ? round(($disbursedAmount / $totalEarnedAmount) * 100, 1)
        : 0.0;
    $readyPct = $totalEarnedAmount > 0
        ? round(($readyAmount / $totalEarnedAmount) * 100, 1)
        : 0.0;

    $rateToIdr = $fx->rateToIdr($activeCurrency);
    $formatMoney = fn (float $amount) => $fx->convertFromIdr($amount, $activeCurrency, $rateToIdr)['formatted'];

    $collection = $payouts->getCollection();
    $readyCountOnPage = $collection->filter(
        fn ($item): bool => ($item->state ?? $item->payoutState($item->cargoBooking?->escrowLedger)) === 'READY'
    )->count();
    $disbursedCountOnPage = $collection->filter(
        fn ($item): bool => ($item->state ?? $item->payoutState($item->cargoBooking?->escrowLedger)) === 'DISBURSED'
    )->count();
    $heldCountOnPage = $collection->filter(
        fn ($item): bool => ($item->state ?? $item->payoutState($item->cargoBooking?->escrowLedger)) === 'HELD'
    )->count();

    $activeBucket = $activeBucket ?? 'all';
    $allTabCount = $bucketCounts['all'] ?? $payouts->total();
    $readyTabCount = $bucketCounts['ready'] ?? $readyCountOnPage;
    $disbursedTabCount = $bucketCounts['disbursed'] ?? $disbursedCountOnPage;
    $heldTabCount = $bucketCounts['held'] ?? $heldCountOnPage;

    $activePillClass = 'min-h-[40px] sm:min-h-[34px] inline-flex items-center gap-1.5 rounded-full bg-[#1A73FF] border border-[#1A73FF] px-3 py-1 text-xs font-semibold text-white shadow-[0_4px_14px_-4px_rgba(26,115,255,0.55)] cursor-pointer transition whitespace-nowrap focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF]';
    $inactivePillClass = 'min-h-[40px] sm:min-h-[34px] inline-flex items-center gap-1.5 rounded-full bg-[#13161B] border border-white/[0.10] px-3 py-1 text-xs font-semibold text-[#C6CCD6] hover:text-[#F3F4F6] hover:border-white/[0.22] cursor-pointer transition whitespace-nowrap focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF]';
    $activeBadgeClass = 'inline-flex items-center justify-center rounded-full bg-white/20 px-1.5 py-0.5 font-mono text-[11px] tabular-nums leading-none text-white';
    $inactiveBadgeClass = 'inline-flex items-center justify-center rounded-full bg-white/[0.07] px-1.5 py-0.5 font-mono text-[11px] tabular-nums leading-none text-[#A1A7B3]';
@endphp

<div class="w-full min-w-0 flex flex-col gap-3 lg:flex-1 lg:min-h-0">
    <h1 class="sr-only">{{ __('Earnings & Payouts') }}</h1>

    @unless ($hasPayoutAccount ?? false)
        <x-ui.alert type="warning" :dismissible="false">
            <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                <span>{{ __('Add a bank account to receive payouts.') }}</span>
                <a href="{{ route('operator.profile.show') }}#payout-account" class="inline-flex min-h-11 items-center font-semibold underline underline-offset-4 focus-visible:ring-2">
                    {{ __('Set up payout account') }}
                </a>
            </div>
        </x-ui.alert>
    @endunless

    {{-- Row 1: Compact Single-Row 5-Card Financial Summary Strip (2:1:1:1:1) --}}
    <section class="grid grid-cols-2 sm:grid-cols-3 xl:grid-cols-6 gap-2.5 shrink-0 items-stretch min-w-0" aria-label="{{ __('Earnings & Payouts') }}">
        {{-- Card #1 (2 cols): Total Earned + Settlement Progress Bar --}}
        <header class="col-span-2 sm:col-span-3 xl:col-span-2 op-hero-mesh rounded-2xl border border-white/[0.08] px-3.5 py-2.5 flex flex-col justify-between gap-2 min-w-0">
            <div class="flex items-center justify-between gap-2 min-w-0">
                <span class="text-xs font-semibold text-[#D5DBE4] truncate">{{ __('Total Earned') }}</span>
                <span class="shrink-0 inline-flex items-center rounded-full border border-[#22C55E]/35 bg-[#22C55E]/14 px-2 py-0.5 font-mono text-[10px] font-semibold tabular-nums text-[#4ADE80] whitespace-nowrap">
                    {{ __(':pct% Settled', ['pct' => $settledPct]) }}
                </span>
            </div>

            <div class="min-w-0">
                <div class="font-mono tabular-nums text-xl 2xl:text-[26px] font-bold tracking-tight text-[#F3F4F6] leading-none truncate">
                    {{ $formatMoney($totalEarnedAmount) }}
                </div>
            </div>

            <div class="h-1.5 w-full rounded-full bg-[#13161B] border border-white/[0.06] overflow-hidden flex" aria-hidden="true">
                @if ($disbursedPct > 0)
                    <div class="h-full bg-[#22C55E]" style="width: {{ min(100, $disbursedPct) }}%"></div>
                @endif
                @if ($readyPct > 0)
                    <div class="h-full bg-[#1A73FF]" style="width: {{ min(100 - min(100, $disbursedPct), $readyPct) }}%"></div>
                @endif
            </div>
        </header>

        {{-- Card #2: Pending Payout --}}
        <div class="rounded-2xl bg-[#0B0D10] border border-[#F59E0B]/35 px-3 py-2.5 flex flex-col justify-between gap-1.5 min-w-0">
            <div class="flex items-start justify-between gap-1.5 min-w-0">
                <span class="text-[11px] 2xl:text-xs font-semibold text-[#D5DBE4] leading-tight break-words">{{ __('Pending Payout') }}</span>
                <span class="inline-flex h-6 w-6 2xl:h-7 2xl:w-7 shrink-0 items-center justify-center rounded-lg border border-[#F59E0B]/35 bg-[#F59E0B]/14 text-[#FBBF24]">
                    <x-icon name="clipboard" :size="13" />
                </span>
            </div>
            <div class="min-w-0">
                <div class="font-mono tabular-nums text-base 2xl:text-xl font-bold tracking-tight text-[#F3F4F6] leading-tight truncate">{{ $formatMoney($pendingAmount) }}</div>
                <span class="font-mono text-[10px] font-semibold text-[#FBBF24]">{{ __('In Escrow') }}</span>
            </div>
        </div>

        {{-- Card #3: Ready to Pay --}}
        <div class="rounded-2xl bg-[#0B0D10] border border-[#1A73FF]/35 px-3 py-2.5 flex flex-col justify-between gap-1.5 min-w-0">
            <div class="flex items-start justify-between gap-1.5 min-w-0">
                <span class="text-[11px] 2xl:text-xs font-semibold text-[#D5DBE4] leading-tight break-words">{{ __('Ready to Pay') }}</span>
                <span class="inline-flex h-6 w-6 2xl:h-7 2xl:w-7 shrink-0 items-center justify-center rounded-lg border border-[#1A73FF]/35 bg-[#1A73FF]/14 text-[#60A5FA]">
                    <x-icon name="check" :size="13" />
                </span>
            </div>
            <div class="min-w-0">
                <div class="font-mono tabular-nums text-base 2xl:text-xl font-bold tracking-tight text-[#F3F4F6] leading-tight truncate">{{ $formatMoney($readyAmount) }}</div>
                <span class="font-mono text-[10px] font-semibold text-[#60A5FA]">{{ __('Cleared') }}</span>
            </div>
        </div>

        {{-- Card #4: Settled --}}
        <div class="rounded-2xl bg-[#0B0D10] border border-white/[0.10] px-3 py-2.5 flex flex-col justify-between gap-1.5 min-w-0">
            <div class="flex items-start justify-between gap-1.5 min-w-0">
                <span class="text-[11px] 2xl:text-xs font-semibold text-[#D5DBE4] leading-tight break-words">{{ __('Settled') }}</span>
                <span class="inline-flex h-6 w-6 2xl:h-7 2xl:w-7 shrink-0 items-center justify-center rounded-lg border border-white/[0.10] bg-white/[0.04] text-[#A1A7B3]">
                    <x-icon name="shield" :size="13" />
                </span>
            </div>
            <div class="min-w-0">
                <div class="font-mono tabular-nums text-base 2xl:text-xl font-bold tracking-tight text-[#F3F4F6] leading-tight truncate">{{ $formatMoney($settledAmount) }}</div>
                <span class="font-mono text-[10px] font-semibold text-[#8E96A5]">{{ __(':pct% of earned', ['pct' => $settledPct]) }}</span>
            </div>
        </div>

        {{-- Card #5: Disbursed --}}
        <div class="rounded-2xl bg-[#0B0D10] border border-[#22C55E]/35 px-3 py-2.5 flex flex-col justify-between gap-1.5 min-w-0">
            <div class="flex items-start justify-between gap-1.5 min-w-0">
                <span class="text-[11px] 2xl:text-xs font-semibold text-[#D5DBE4] leading-tight break-words">{{ __('Disbursed') }}</span>
                <span class="inline-flex h-6 w-6 2xl:h-7 2xl:w-7 shrink-0 items-center justify-center rounded-lg border border-[#22C55E]/35 bg-[#22C55E]/14 text-[#4ADE80]">
                    <x-icon name="send" :size="13" />
                </span>
            </div>
            <div class="min-w-0">
                <div class="font-mono tabular-nums text-base 2xl:text-xl font-bold tracking-tight text-[#F3F4F6] leading-tight truncate">{{ $formatMoney($disbursedAmount) }}</div>
                <span class="font-mono text-[10px] font-semibold text-[#4ADE80]">{{ __('Transferred') }}</span>
            </div>
        </div>
    </section>

    {{-- Row 2: Full-Height Internal-Scroll Payout Ledger Container --}}
    <section class="rounded-2xl bg-[#0B0D10] border border-white/[0.08] overflow-hidden min-w-0 flex flex-col lg:flex-1 lg:min-h-0" aria-label="{{ __('Leg Payout Ledger') }}">
        <header class="shrink-0 px-3.5 sm:px-4 py-2.5 border-b border-white/[0.07] bg-[#0D1015] flex flex-col lg:flex-row lg:items-center lg:justify-between gap-2.5 min-w-0">
            <nav aria-label="{{ __('Filter payouts by status') }}" class="flex flex-wrap items-center gap-1.5 min-w-0">
                @foreach ([
                    'all' => [__('All'), $allTabCount],
                    'ready' => [__('Ready to Pay'), $readyTabCount],
                    'disbursed' => [__('Disbursed'), $disbursedTabCount],
                    'held' => [__('Pending Escrow'), $heldTabCount],
                ] as $key => [$label, $count])
                    <a href="{{ route('operator.earnings.index', array_filter(['bucket' => $key, 'q' => $term])) }}"
                        data-payout-filter="{{ $key }}" @if ($activeBucket === $key) aria-current="page" @endif
                        class="{{ $activeBucket === $key ? $activePillClass : $inactivePillClass }}">
                        <span>{{ $label }}</span>
                        <span class="{{ $activeBucket === $key ? $activeBadgeClass : $inactiveBadgeClass }}">{{ $count }}</span>
                    </a>
                @endforeach
            </nav>

            <form method="GET" action="{{ route('operator.earnings.index') }}" class="flex flex-wrap items-center gap-2">
                <input type="hidden" name="bucket" value="{{ $activeBucket }}">
                <label for="earningsLedgerSearch" class="sr-only">{{ __('Search payouts') }}</label>
                <input id="earningsLedgerSearch" type="search" name="q" value="{{ $term }}"
                    class="fc-input min-w-0" placeholder="{{ __('Tracking number or transfer reference') }}">
                <x-ui.button type="submit" variant="secondary">{{ __('Search') }}</x-ui.button>
                @if ($term !== '' || $activeBucket !== 'all')
                    <a href="{{ route('operator.earnings.index') }}" class="text-sm underline">{{ __('Reset filters') }}</a>
                @endif
            </form>
        </header>

        @if ($payouts->isEmpty())
            <div class="flex-1 min-h-0 flex items-center justify-center p-6">
                <x-ui.empty-state
                    icon="file"
                    :title="__('No leg payouts recorded.')"
                    :description="__('Leg allocations appear here once shipments enter escrow and complete milestone settlement.')"
                >
                    <x-slot:actions>
                        <a
                            href="{{ route($bookingsIndexRoute) }}"
                            class="min-h-[44px] inline-flex items-center justify-center gap-2 rounded-full bg-[#1A73FF] hover:bg-[#1461DB] px-4 py-2 text-xs font-semibold text-white transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF]"
                        >
                            <x-icon name="box" :size="15" />
                            <span>{{ __('View Shipments') }}</span>
                        </a>
                    </x-slot:actions>
                </x-ui.empty-state>
            </div>
        @else
            <div class="lg:flex-1 lg:min-h-0 overflow-x-auto lg:overflow-y-auto op-thin-scroll">
                <table class="fc-table cockpit-table-card w-full text-left text-sm text-ink-secondary">
                    <thead class="lg:sticky lg:top-0 lg:z-10">
                        <tr>
                            <th>{{ __('Waybill') }}</th>
                            <th>{{ __('Leg') }}</th>
                            <th>{{ __('Amount (:currency)', ['currency' => $activeCurrency]) }}</th>
                            <th>{{ __('Status') }}</th>
                            <th>{{ __('Settlement Date') }}</th>
                            <th>{{ __('Transfer Reference') }}</th>
                            <th class="text-right">{{ __('Actions') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($payouts as $payout)
                            @php
                                $escrowLedger = $payout->escrowLedger ?? $payout->cargoBooking?->escrowLedger;
                                $state = $payout->state ?? $payout->payoutState($escrowLedger);
                                $stateTone = match ($state) {
                                    'DISBURSED' => 'emerald',
                                    'READY' => 'cyan',
                                    default => 'amber',
                                };
                                $stateLabel = match ($state) {
                                    'DISBURSED' => __('Disbursed'),
                                    'READY' => __('Ready to Pay'),
                                    default => __('Pending Escrow'),
                                };
                                $bucket = match ($state) {
                                    'DISBURSED' => 'disbursed',
                                    'READY' => 'ready',
                                    default => 'held',
                                };

                                $trackingNo = $payout->cargoBooking?->tracking_number ?? '-';
                                $fromHubName = $payout->shipmentLeg?->fromHub?->name ?? $payout->shipmentLeg?->from_hub_id ?? '-';
                                $toHubName = $payout->shipmentLeg?->toHub?->name ?? $payout->shipmentLeg?->to_hub_id ?? '-';
                                $seqOrder = $payout->shipmentLeg?->sequence_order;
                                $amountVal = (float) $payout->payout_amount_idr;
                                $weightSharePct = $payout->weight_ratio !== null ? round((float) $payout->weight_ratio * 100, 1) : null;
                                $settlementTimestamp = $payout->disbursed_at ?? $payout->settled_at;
                                $settlementCaption = $payout->disbursed_at
                                    ? __('Disbursed')
                                    : ($payout->settled_at ? __('Settled') : __('Pending'));
                                $escrowLabel = $escrowLedger?->escrow_status
                                    ? __(str_replace('_', ' ', $escrowLedger->escrow_status))
                                    : null;

                                $searchText = strtolower(trim(implode(' ', [
                                    $trackingNo,
                                    $fromHubName,
                                    $toHubName,
                                    (string) ($payout->shipmentLeg?->from_hub_id ?? ''),
                                    (string) ($payout->shipmentLeg?->to_hub_id ?? ''),
                                    (string) ($payout->disbursement_reference ?? ''),
                                    $state,
                                ])));
                            @endphp
                            <tr data-payout-row data-payout-bucket="{{ $bucket }}" data-payout-search="{{ $searchText }}">
                                <td data-label="{{ __('Waybill') }}" class="min-w-0">
                                    <span class="block sm:hidden text-[10px] font-semibold uppercase tracking-wider text-[#A1A7B3] mb-0.5">{{ __('Waybill') }}</span>
                                    @if ($payout->cargoBooking)
                                        <a
                                            href="{{ route($bookingShowRoute, $payout->cargoBooking->id) }}"
                                            class="inline-flex min-h-[44px] sm:min-h-0 items-center font-mono text-sm font-bold text-[#60A5FA] hover:text-[#93C5FD] hover:underline tabular-nums whitespace-nowrap"
                                        >
                                            {{ $trackingNo }}
                                        </a>
                                    @else
                                        <span class="font-mono text-sm font-semibold text-[#F3F4F6] tabular-nums">{{ $trackingNo }}</span>
                                    @endif
                                </td>

                                <td data-label="{{ __('Leg') }}" class="min-w-0">
                                    <span class="block sm:hidden text-[10px] font-semibold uppercase tracking-wider text-[#A1A7B3] mb-0.5">{{ __('Leg') }}</span>
                                    <div class="flex flex-wrap items-center gap-1.5 text-xs text-[#F3F4F6]">
                                        @if ($seqOrder !== null)
                                            <span class="inline-flex items-center rounded-full bg-[#13161B] border border-white/[0.10] px-2 py-0.5 font-mono text-[11px] font-semibold tabular-nums text-[#A1A7B3]">
                                                #{{ $seqOrder }}
                                            </span>
                                        @endif
                                        <span class="font-medium text-[#F3F4F6] break-words">{{ $fromHubName }}</span>
                                        <span class="text-[#A1A7B3]" aria-hidden="true">&rarr;</span>
                                        <span class="font-medium text-[#F3F4F6] break-words">{{ $toHubName }}</span>
                                    </div>
                                    @if ($payout->shipmentLeg?->transport_mode)
                                        <div class="mt-0.5 font-mono text-[11px] text-[#A1A7B3]">
                                            {{ __(ucwords(strtolower(str_replace('_', ' ', (string) $payout->shipmentLeg->leg_type)))) }} &middot; {{ __($payout->shipmentLeg->transport_mode) }}
                                        </div>
                                    @endif
                                </td>

                                <td data-label="{{ __('Amount (:currency)', ['currency' => $activeCurrency]) }}" class="min-w-0 whitespace-nowrap">
                                    <span class="block sm:hidden text-[10px] font-semibold uppercase tracking-wider text-[#A1A7B3] mb-0.5">{{ __('Amount (:currency)', ['currency' => $activeCurrency]) }}</span>
                                    <div class="font-mono text-sm font-bold text-[#F3F4F6] tabular-nums">
                                        {{ $formatMoney($amountVal) }}
                                    </div>
                                </td>

                                <td data-label="{{ __('Status') }}" class="min-w-0">
                                    <span class="block sm:hidden text-[10px] font-semibold uppercase tracking-wider text-[#A1A7B3] mb-0.5">{{ __('Status') }}</span>
                                    <div class="flex flex-col items-start gap-1">
                                        <x-ui.badge :tone="$stateTone" size="sm" dot>
                                            {{ $stateLabel }}
                                        </x-ui.badge>
                                        @if ($escrowLabel)
                                            <span class="text-[11px] text-[#A1A7B3]">{{ __('Escrow Status') }}: {{ $escrowLabel }}</span>
                                        @endif
                                    </div>
                                </td>

                                <td data-label="{{ __('Settlement Date') }}" class="font-mono text-xs text-[#A1A7B3] tabular-nums whitespace-nowrap">
                                    <span class="block sm:hidden font-sans text-[10px] font-semibold uppercase tracking-wider text-[#A1A7B3] mb-0.5">{{ __('Settlement Date') }}</span>
                                    @if ($settlementTimestamp)
                                        <div class="text-[#F3F4F6]">{{ $settlementTimestamp->format('d M Y, H:i') }}</div>
                                        <div class="font-sans text-[11px] text-[#A1A7B3]">{{ $settlementCaption }}</div>
                                    @else
                                        <span>-</span>
                                    @endif
                                </td>

                                <td data-label="{{ __('Transfer Reference') }}" class="font-mono text-xs tabular-nums min-w-0">
                                    <span class="block sm:hidden font-sans text-[10px] font-semibold uppercase tracking-wider text-[#A1A7B3] mb-0.5">{{ __('Transfer Reference') }}</span>
                                    @if ($payout->disbursement_reference)
                                        <span class="inline-flex items-center rounded-lg bg-[#13161B] border border-white/[0.10] px-2 py-0.5 text-[#F3F4F6]">
                                            {{ $payout->disbursement_reference }}
                                        </span>
                                    @else
                                        <span class="text-[#A1A7B3]">-</span>
                                    @endif
                                </td>

                                <td data-label="{{ __('Actions') }}" class="text-right">
                                    <div class="inline-flex items-center justify-start sm:justify-end">
                                        @if ($payout->cargoBooking)
                                            <a
                                                href="{{ route($bookingShowRoute, $payout->cargoBooking->id) }}"
                                                class="min-h-[44px] sm:min-h-[34px] inline-flex items-center justify-center gap-1.5 rounded-full bg-[#13161B] border border-white/[0.12] hover:border-[#1A73FF]/60 hover:bg-[#1A1E26] px-3.5 py-1.5 text-xs font-semibold text-[#F3F4F6] transition whitespace-nowrap focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF]"
                                            >
                                                <x-icon name="clipboard" :size="14" class="text-[#60A5FA]" />
                                                <span>{{ __('Inspect') }}</span>
                                            </a>
                                        @else
                                            <span class="text-xs text-[#A1A7B3]">-</span>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforeach

                        <tr id="payoutFilterEmptyRow" class="hidden">
                            <td colspan="7" class="py-8 text-center text-xs text-[#A1A7B3]">
                                {{ __('No payouts match the current filter.') }}
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            @if ($payouts->hasPages())
                <footer class="shrink-0 px-4 py-2.5 lg:pr-[225px] border-t border-white/[0.07] bg-[#0B0D10]">
                    {{ $payouts->links() }}
                </footer>
            @endif
        @endif
    </section>
</div>
@endsection
