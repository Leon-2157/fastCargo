@extends('layouts.dashboard')

@section('title', __('My Shipments'))
@section('align-dashboard-content', '1')
@section('cockpit-viewport', 'lg:h-dvh lg:overflow-hidden')

@section('content')
@php
    $directory = app(\App\Modules\Shared\Services\CountryDirectoryService::class);
    $fx = app(\App\Modules\Shared\Services\ExchangeRateService::class);
    $tz = app(\App\Modules\Shared\Services\UserTimezoneService::class);
    $customerViewer = auth('customer')->user();
    $activeCurrency = $fx->activeCurrency();
    $activeStatus = strtoupper((string) request('status', 'ALL'));
    $pills = [
        ['key' => 'ALL', 'label' => __('All'), 'count' => $counts['total']],
        ['key' => 'UNPAID', 'label' => __('Unpaid'), 'count' => $counts['unpaid']],
        ['key' => 'ACTIVE_TRANSIT', 'label' => __('Active Transit'), 'count' => $counts['in_transit']],
        ['key' => 'HOLD', 'label' => __('dashboard.on_hold'), 'count' => $counts['on_hold']],
        ['key' => 'DELIVERED', 'label' => __('Delivered'), 'count' => $counts['delivered']],
        ['key' => 'CANCELLED', 'label' => __('Cancelled'), 'count' => $counts['cancelled']],
    ];
@endphp

<div class="flex min-h-0 flex-1 flex-col gap-3 min-w-0 pb-20">
    <div class="flex shrink-0 flex-wrap items-center justify-between gap-2.5">
        <div class="flex flex-wrap items-center gap-2" role="navigation" aria-label="{{ __('Filter shipments by status') }}">
            @foreach ($pills as $pill)
                @php $isActive = $activeStatus === $pill['key']; @endphp
                <a href="{{ route('customer.bookings.index', array_filter(['status' => $pill['key'] === 'ALL' ? null : $pill['key'], 'search' => request('search')])) }}"
                    class="min-h-[40px] inline-flex items-center gap-2 rounded-full border px-3.5 py-1.5 text-xs font-semibold transition {{ $isActive ? 'border-[#0F294A] bg-[#0F294A] text-white shadow-sm' : 'border-[#CBD5E1] bg-white text-[#334155] hover:border-blue-300 hover:bg-slate-50 hover:text-[#0F172A]' }}">
                    <span>{{ $pill['label'] }}</span>
                    <span class="rounded-full px-2 py-0.5 font-mono text-[11px] tabular-nums {{ $isActive ? 'bg-white/15 text-white' : 'bg-slate-100 text-slate-700' }}">{{ $pill['count'] }}</span>
                </a>
            @endforeach
        </div>

        <div class="flex flex-wrap items-center gap-2 shrink-0">
            <x-ui.button :href="route('customer.bookings.bulk.index')" variant="secondary" size="sm">{{ __('Import CSV') }}</x-ui.button>
            <x-ui.button :href="route('customer.bookings.create')" variant="primary" size="sm" icon="plus">
                {{ __('New Cargo Booking') }}
            </x-ui.button>
        </div>
    </div>

    <x-ui.card :title="__('All Registered Consignments')" icon="route" class="flex min-h-0 flex-1 flex-col" padding="p-4 flex flex-1 flex-col min-h-0 overflow-hidden">
        <x-slot:actions>
            <form method="GET" action="{{ route('customer.bookings.index') }}" class="flex flex-wrap items-center gap-2 w-full sm:w-auto sm:max-w-sm">
                @if ($activeStatus !== 'ALL')
                    <input type="hidden" name="status" value="{{ $activeStatus }}">
                @endif
                <label for="bookingSearchInput" class="sr-only">{{ __('Search tracking number') }}</label>
                <input id="bookingSearchInput" type="text" name="search" value="{{ request('search') }}"
                    class="fc-input min-h-[38px] min-w-[160px] flex-1 py-1.5 font-mono text-xs" placeholder="{{ __('Search waybill #...') }}">
                <x-ui.button type="submit" variant="secondary" size="sm" icon="search" :aria-label="__('Search bookings')" />
                @if (request()->filled('search'))
                    <x-ui.button :href="route('customer.bookings.index', $activeStatus !== 'ALL' ? ['status' => $activeStatus] : [])" variant="ghost" size="sm" :aria-label="__('Clear search')">
                        {{ __('Clear') }}
                    </x-ui.button>
                @endif
            </form>
        </x-slot:actions>

        @if ($bookings->isEmpty())
            <div class="my-auto py-6">
                <x-ui.empty-state icon="box" :title="__('No cargo bookings found')" :description="__('No consignments match the active filter.')">
                    <x-slot:actions>
                        @if (request()->filled('search') || $activeStatus !== 'ALL')
                            <x-ui.button :href="route('customer.bookings.index')" variant="secondary" size="sm">{{ __('Reset Filters') }}</x-ui.button>
                        @endif
                        <x-ui.button :href="route('customer.bookings.create')" variant="primary" size="sm" icon="plus">{{ __('Create First Consignment') }}</x-ui.button>
                    </x-slot:actions>
                </x-ui.empty-state>
            </div>
        @else
            <div class="min-h-0 flex-1 overflow-y-auto pr-0.5">
                <x-ui.table :card-mobile="true">
                    <x-slot:head>
                        <tr>
                            <th>{{ __('Waybill & Date') }}</th>
                            <th>{{ __('Route') }}</th>
                            <th>{{ __('Tier') }}</th>
                            <th>{{ __('Status & Leg') }}</th>
                            <th>{{ __('Total') }}</th>
                            <th class="text-right">{{ __('Quick Actions') }}</th>
                        </tr>
                    </x-slot:head>

                    @foreach ($bookings as $booking)
                        @php
                            $originHub = $booking->originHub ?? $booking->route?->originPort;
                            $destHub = $booking->destinationHub ?? $booking->route?->destinationPort;
                            $originLabel = $directory->formatHubLabel($originHub) ?: ($originHub?->name ?? '-');
                            $destLabel = $directory->formatHubLabel($destHub) ?: ($destHub?->name ?? '-');
                            $activeLegs = $booking->shipmentLegs->where('status', '!=', 'CANCELLED');
                            $totalLegs = $activeLegs->count();
                            $doneLegs = $activeLegs->whereIn('status', ['COMPLETED', 'HANDED_OVER'])->count();
                            $cancelledLegs = $booking->shipmentLegs->where('status', 'CANCELLED')->count();
                            $inv = $booking->invoices->sortByDesc('created_at')->first();
                            $isPaid = $inv && $inv->payment_status === 'PAID_SETTLED';
                            $canPay = $inv
                                && in_array($inv->payment_status, ['UNPAID', 'PENDING', 'PARTIALLY_PAID', 'OVERDUE'], true)
                                && ! in_array($booking->cargo_status, ['DELIVERED', 'CANCELLED', 'FAILED'], true);
                            $canTrack = $isPaid && $booking->cargo_status !== 'CANCELLED';
                            $netIdr = $inv ? (float) $inv->total_invoice_amount : null;
                            $creditUsedIdr = $inv ? (float) ($inv->credit_used_idr ?? 0) : 0.0;
                        @endphp
                        <tr>
                            <td data-label="{{ __('Waybill & Date') }}">
                                <a href="{{ route('customer.bookings.show', $booking->id) }}" class="inline-flex min-h-[40px] sm:min-h-0 items-center font-mono text-sm font-bold text-blue-700 hover:text-blue-800 hover:underline tabular-nums">
                                    {{ $booking->tracking_number }}
                                </a>
                                <div class="text-xs text-ink-muted font-mono tabular-nums">{{ $tz->format($booking->created_at, $customerViewer, 'd M Y, H:i') }}</div>
                            </td>
                            <td data-label="{{ __('Route') }}" class="text-xs font-medium text-ink-primary">
                                <span>{{ $originLabel }}</span>
                                <span class="mx-1 text-blue-600" aria-hidden="true">&rarr;</span>
                                <span>{{ $destLabel }}</span>
                            </td>
                            <td data-label="{{ __('Tier') }}">
                                <x-ui.badge :tone="$booking->service_tier === 'EXPRESS' ? 'indigo' : 'cyan'" size="xs">
                                    {{ __($booking->service_tier ?: 'REGULAR') }}
                                </x-ui.badge>
                            </td>
                            <td data-label="{{ __('Status & Leg') }}">
                                <x-ui.badge :status="$booking->cargo_status" size="xs" dot>{{ __(str_replace('_', ' ', (string) $booking->cargo_status)) }}</x-ui.badge>
                                @if ($booking->cargo_status === 'CANCELLED')
                                    @if ($cancelledLegs > 0)
                                        <div class="mt-1 font-mono text-[11px] text-ink-muted tabular-nums">{{ __(':count legs cancelled', ['count' => $cancelledLegs]) }}</div>
                                    @endif
                                @elseif ($totalLegs > 0)
                                    <div class="mt-1 font-mono text-[11px] text-ink-muted tabular-nums">{{ __('Leg') }} {{ min($totalLegs, $doneLegs + 1) }}/{{ $totalLegs }}</div>
                                @endif
                            </td>
                            <td data-label="{{ __('Total') }}" class="font-mono tabular-nums font-semibold text-ink-primary whitespace-nowrap">
                                @if ($inv === null)
                                    <span class="text-xs font-medium text-ink-muted">{{ __('Pending Invoice') }}</span>
                                @elseif ($netIdr <= 0 && $creditUsedIdr > 0)
                                    <div>{{ $fx->convertFromIdr($creditUsedIdr, $activeCurrency)['formatted'] }}</div>
                                    <div class="text-[11px] font-medium text-emerald-700">{{ __('Settled via Credit Wallet') }}</div>
                                @else
                                    <div>{{ $fx->convertFromIdr($netIdr, $activeCurrency)['formatted'] }}</div>
                                    @if ($creditUsedIdr > 0)
                                        <div class="text-[11px] font-medium text-emerald-700">+ {{ $fx->convertFromIdr($creditUsedIdr, $activeCurrency)['formatted'] }} ({{ __('Credit Wallet') }})</div>
                                    @endif
                                @endif
                            </td>
                            <td data-label="{{ __('Quick Actions') }}" class="text-right">
                                <div class="inline-flex items-center justify-end gap-1.5">
                                    @if ($canPay)
                                        <x-ui.button :href="route('customer.invoices.show', $inv->id)" variant="primary" size="sm">{{ __('Pay') }}</x-ui.button>
                                    @endif
                                    @if ($canTrack)
                                        <x-ui.button :href="route('customer.tracking.show', $booking->id)" variant="secondary" size="sm" icon="map">{{ __('Track') }}</x-ui.button>
                                    @endif
                                    <x-ui.button :href="route('customer.bookings.show', $booking->id)" variant="secondary" size="sm">{{ __('Detail') }}</x-ui.button>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </x-ui.table>
            </div>

            @if ($bookings->hasPages())
                <div class="shrink-0 border-t border-border-subtle pt-3">
                    {{ $bookings->links() }}
                </div>
            @endif
        @endif
    </x-ui.card>
</div>
@endsection
