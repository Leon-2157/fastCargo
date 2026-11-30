@extends('layouts.dashboard')

@section('title', __('dashboard.title'))
@section('align-dashboard-content', '1')
@section('cockpit-viewport', 'lg:h-dvh lg:overflow-hidden')

@php
    $fx = app(\App\Modules\Shared\Services\ExchangeRateService::class);
    $tz = app(\App\Modules\Shared\Services\UserTimezoneService::class);
    $activeCurrency = $fx->activeCurrency();
    $wallet = $dashboard['credit_wallet'] ?? ['balance_idr' => 0, 'formatted' => $fx->convertFromIdr(0, $activeCurrency)['formatted'], 'ledger' => collect()];
    $walletLedger = $wallet['ledger'] ?? collect();
    $latestWalletEntry = $walletLedger->first();
@endphp

@section('content')
    <div class="flex min-w-0 min-h-0 flex-1 flex-col gap-3">
        <section aria-label="{{ __('Credit Wallet') }}" class="fc-glass-panel flex shrink-0 flex-wrap items-center justify-between gap-2.5 px-4 py-2">
            <div class="flex flex-wrap items-center gap-2.5 min-w-0">
                <span class="inline-flex size-7 shrink-0 items-center justify-center rounded-lg border border-emerald-200 bg-emerald-50 text-emerald-700">
                    <x-icon name="shield" :size="15" />
                </span>
                <span class="text-xs font-semibold text-ink-secondary">{{ __('Credit Wallet') }}:</span>
                <strong data-wallet-balance class="font-mono text-sm font-bold text-emerald-700 tabular-nums">{{ $wallet['formatted'] }}</strong>
                @if($latestWalletEntry)
                    <span class="hidden sm:inline text-xs text-ink-muted truncate">
                        ({{ __((string) $latestWalletEntry->description) }}: {{ (float) $latestWalletEntry->amount_idr >= 0 ? '+' : '-' }}{{ $fx->convertFromIdr(abs((float) $latestWalletEntry->amount_idr), $activeCurrency)['formatted'] }})
                    </span>
                @endif
            </div>
            <div class="flex items-center gap-2 shrink-0">
                <button
                    type="button"
                    onclick="document.getElementById('dashboardWalletModal')?.showModal()"
                    class="fc-dashboard-pill-btn cursor-pointer"
                >
                    {{ __('Wallet History') }} ({{ $walletLedger->count() }})
                </button>
                <a href="{{ route('customer.invoices.index', ['wallet' => 1]) }}#credit-wallet" class="fc-dashboard-link">
                    {{ __('View in Invoices') }}
                </a>
            </div>
        </section>

        <div data-customer-cockpit class="grid min-w-0 min-h-0 flex-1 grid-cols-1 gap-3 lg:grid-cols-2 lg:grid-rows-2 lg:overflow-hidden">
            <x-cockpit-map :minimal="true" map-id="customerCockpitMap" :title="__('dashboard.map')"
                :payload="$mapPayload" :refresh-url="route('customer.dashboard.map', [], false)"
                class="min-h-0" height-class="h-full! min-h-[18rem]! lg:min-h-0!" />
            @include('customer.dashboard.partials.kpi-and-traffic')
            @include('customer.dashboard.partials.consignment-deck')
            @include('customer.dashboard.partials.ops-and-feed')
        </div>
    </div>

    <dialog id="dashboardWalletModal" class="fc-modal-panel m-auto w-full max-w-2xl rounded-2xl p-0 backdrop:bg-slate-900/50" aria-labelledby="dashboardWalletModalTitle">
        <div class="flex items-center justify-between gap-3 border-b border-border-subtle px-5 py-3.5">
            <div class="flex items-center gap-2.5">
                <span class="inline-flex size-8 items-center justify-center rounded-xl border border-emerald-200 bg-emerald-50 text-emerald-700">
                    <x-icon name="shield" :size="16" />
                </span>
                <div>
                    <h3 id="dashboardWalletModalTitle" class="font-display text-base font-semibold text-ink-primary">{{ __('Credit Wallet Ledger History') }}</h3>
                    <p class="text-xs text-ink-muted">{{ __('Available balance:') }} <strong class="font-mono text-emerald-700 tabular-nums">{{ $wallet['formatted'] }}</strong></p>
                </div>
            </div>
            <button type="button" onclick="this.closest('dialog')?.close()" aria-label="{{ __('Close') }}" class="inline-flex min-h-[36px] min-w-[36px] items-center justify-center rounded-lg border border-slate-200 bg-white text-slate-600 hover:bg-slate-50 cursor-pointer">
                <x-icon name="close" :size="16" />
            </button>
        </div>
        <div class="max-h-[60vh] overflow-y-auto p-5">
            @if($walletLedger->isEmpty())
                <x-ui.empty-state icon="shield" :title="__('No credit wallet entries yet')" :description="__('Refund credits and checkout wallet deductions will appear here.')" />
            @else
                <x-ui.table dense card-mobile>
                    <x-slot:head>
                        <tr>
                            <th>{{ __('Date') }}</th>
                            <th>{{ __('Type') }}</th>
                            <th>{{ __('Description') }}</th>
                            <th class="text-right">{{ __('Amount') }}</th>
                            <th class="text-right">{{ __('Balance After') }}</th>
                        </tr>
                    </x-slot:head>
                    @foreach($walletLedger as $entry)
                        @php($isPositive = (float) $entry->amount_idr >= 0)
                        <tr>
                            <td data-label="{{ __('Date') }}" class="font-mono text-xs text-ink-muted tabular-nums whitespace-nowrap">{{ $tz->format($entry->created_at, $user, 'd M Y, H:i') }}</td>
                            <td data-label="{{ __('Type') }}"><x-ui.badge :tone="$isPositive ? 'emerald' : 'amber'" size="xs">{{ __(str_replace('_', ' ', (string) $entry->entry_type)) }}</x-ui.badge></td>
                            <td data-label="{{ __('Description') }}" class="text-xs text-ink-secondary">{{ __((string) $entry->description) }}</td>
                            <td data-label="{{ __('Amount') }}" class="text-right font-mono text-xs font-semibold tabular-nums whitespace-nowrap {{ $isPositive ? 'text-emerald-700' : 'text-rose-700' }}">
                                {{ $isPositive ? '+' : '-' }} {{ $fx->convertFromIdr(abs((float) $entry->amount_idr), $activeCurrency)['formatted'] }}
                            </td>
                            <td data-label="{{ __('Balance After') }}" class="text-right font-mono text-xs text-ink-primary tabular-nums whitespace-nowrap">
                                {{ $fx->convertFromIdr((float) $entry->balance_after_idr, $activeCurrency)['formatted'] }}
                            </td>
                        </tr>
                    @endforeach
                </x-ui.table>
            @endif
        </div>
    </dialog>
@endsection
