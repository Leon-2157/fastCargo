@extends('layouts.dashboard')

@section('title', __('Bulk Booking Import'))
@section('align-dashboard-content', '1')
@section('cockpit-viewport', 'lg:h-dvh lg:overflow-hidden')

@php
    $fx = app(\App\Modules\Shared\Services\ExchangeRateService::class);
    $activeCurrency = $fx->activeCurrency();
    $rateToIdr = $preview ? $fx->rateToIdr($activeCurrency) : null;
    $formatMoney = fn (float $amount) => $fx->convertFromIdr($amount, $activeCurrency, $rateToIdr)['formatted'];
    $refHubs = $hubs;
    $refHsCodes = $hsCodes;
@endphp

@section('content')
    <div class="flex min-h-0 flex-1 flex-col gap-3 pb-6 lg:pb-0">
        <div class="shrink-0">
            <x-layout.page-header :title="__('Bulk Booking Import')">
                <x-slot:breadcrumbs>
                    <a href="{{ route('customer.bookings.index') }}" class="inline-flex min-h-[36px] sm:min-h-0 items-center text-blue-700 hover:underline">{{ __('nav.my_bookings') }}</a>
                    <span aria-hidden="true">/</span>
                    <span aria-current="page" class="text-ink-primary">{{ __('Bulk Booking Import') }}</span>
                </x-slot:breadcrumbs>
            </x-layout.page-header>
        </div>

        <x-ui.card :title="__('Import CSV')" icon="file" class="shrink-0" padding="p-4">
            <div class="flex flex-wrap items-end gap-3">
                <x-ui.button :href="route('customer.bookings.bulk.template')" variant="secondary" size="sm">{{ __('Download CSV Template') }}</x-ui.button>
                <form method="POST" enctype="multipart/form-data" action="{{ route('customer.bookings.bulk.preview') }}" class="flex flex-1 flex-wrap items-end gap-3">
                    @csrf
                    <label class="grid min-w-[220px] flex-1 gap-1 text-xs font-medium text-ink-secondary">{{ __('Shipment CSV') }}
                        <input type="file" name="file" accept=".csv,text/csv" class="fc-input min-h-[40px] max-w-full py-1.5 text-xs" required>
                    </label>
                    <x-ui.button type="submit" size="sm">{{ __('Validate and preview') }}</x-ui.button>
                </form>
            </div>
            @error('file')<p role="alert" class="mt-2.5 text-xs font-medium text-rose-700">{{ $message }}</p>@enderror

            <details class="mt-3 rounded-xl border border-slate-200 bg-slate-50/80 p-3 text-xs">
                <summary class="cursor-pointer font-semibold text-ink-primary select-none focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-blue-600 rounded">
                    {{ __('Quick Reference: Serviceable Hub & HS Codes') }}
                    <span class="ml-1 font-normal text-ink-muted">({{ $refHubs->count() }} {{ __('Hubs') }}, {{ $refHsCodes->count() }} {{ __('HS Codes') }})</span>
                </summary>
                <div class="mt-3 grid grid-cols-1 gap-3 lg:grid-cols-2 max-h-64 overflow-y-auto pr-1">
                    <div class="rounded-lg border border-slate-200 bg-white p-2.5">
                        <h4 class="mb-2 text-[11px] font-semibold uppercase tracking-wider text-ink-muted">{{ __('Serviceable Hub Codes') }}</h4>
                        <div class="space-y-1.5">
                            @foreach ($refHubs as $hub)
                                <div class="flex items-center justify-between gap-2 border-b border-slate-100 pb-1 last:border-0 last:pb-0">
                                    <span class="font-mono font-bold text-blue-700">{{ $hub->id }}</span>
                                    <span class="truncate text-ink-secondary">{{ $hub->name }} ({{ $hub->country_code }})</span>
                                </div>
                            @endforeach
                        </div>
                    </div>
                    <div class="rounded-lg border border-slate-200 bg-white p-2.5">
                        <h4 class="mb-2 text-[11px] font-semibold uppercase tracking-wider text-ink-muted">{{ __('Catalog HS Codes') }}</h4>
                        <div class="space-y-1.5">
                            @foreach ($refHsCodes as $hs)
                                <div class="flex items-center justify-between gap-2 border-b border-slate-100 pb-1 last:border-0 last:pb-0">
                                    <span class="font-mono font-bold text-blue-700 shrink-0">{{ $hs->code }}</span>
                                    <span class="truncate text-ink-secondary flex-1">{{ $hs->description }}</span>
                                    @if ($hs->is_dangerous)
                                        <x-ui.badge tone="crimson" size="xs">{{ __('HAZMAT') }}</x-ui.badge>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>
            </details>
        </x-ui.card>

        <x-ui.card :title="$preview && $preview['deadline'] >= now()->timestamp ? __('Validation Preview') : __('CSV Format Requirements')" icon="clipboard" class="flex min-h-0 flex-1 flex-col" padding="p-4 flex flex-1 flex-col min-h-0 overflow-hidden">
            @if ($preview && $preview['deadline'] >= now()->timestamp)
                @php
                    $errorCount = collect($preview['rows'])->filter(fn ($entry) => $entry['errors'] !== [])->count();
                    $hasErrors = $errorCount > 0;
                @endphp

                @if ($hasErrors)
                    <div class="mb-3 shrink-0">
                        <x-ui.alert type="warning" :dismissible="false">
                            <span id="bulkConfirmBlockedReason">
                                {{ __(':count row(s) failed validation. Confirmation is disabled until all rows pass. Fix those rows in your CSV and re-upload, or clear this preview.', ['count' => $errorCount]) }}
                            </span>
                        </x-ui.alert>
                    </div>
                @endif

                <div class="min-h-0 flex-1 overflow-y-auto pr-0.5">
                    <x-ui.table card-mobile dense>
                        <x-slot:head><tr><th>{{ __('Row') }}</th><th>{{ __('Corridor') }}</th><th>{{ __('Commodity') }}</th><th>{{ __('Estimated tariff') }}</th><th>{{ __('Screening') }}</th></tr></x-slot:head>
                        @foreach ($preview['rows'] as $i => $entry)
                            <tr>
                                <td data-label="{{ __('Row') }}" class="font-mono">{{ $i + 2 }}</td>
                                <td data-label="{{ __('Corridor') }}">{{ $entry['row']['origin_hub'] }} &rarr; {{ $entry['row']['destination_hub'] }}</td>
                                <td data-label="{{ __('Commodity') }}">{{ $entry['row']['commodity'] }}</td>
                                <td data-label="{{ __('Estimated tariff') }}" class="font-mono tabular-nums">{{ $entry['errors'] ? '-' : $formatMoney((float) $entry['total_idr']) }}</td>
                                <td data-label="{{ __('Screening') }}">
                                    @forelse ([...$entry['errors'], ...$entry['warnings']] as $finding)
                                        <p class="{{ $entry['errors'] ? 'font-medium text-rose-700' : 'font-medium text-amber-800' }}">{{ $finding }}</p>
                                    @empty
                                        <span class="font-semibold text-emerald-700">{{ __('Ready') }}</span>
                                    @endforelse
                                </td>
                            </tr>
                        @endforeach
                    </x-ui.table>
                </div>
                <div class="mt-3 flex shrink-0 flex-wrap items-center justify-between gap-3 border-t border-border-subtle pt-3">
                    <p class="font-mono text-sm font-semibold text-ink-primary tabular-nums">{{ __('Estimated total') }} {{ $formatMoney((float) array_sum(array_column($preview['rows'], 'total_idr'))) }}</p>
                    <div class="flex flex-wrap items-center gap-2">
                        <form method="POST" action="{{ route('customer.bookings.bulk.preview.clear') }}">
                            @csrf
                            @method('DELETE')
                            <x-ui.button type="submit" variant="secondary" size="sm">{{ __('Clear Preview') }}</x-ui.button>
                        </form>
                        <form
                            method="POST"
                            action="{{ route('customer.bookings.bulk.commit') }}"
                            onsubmit="const btn = this.querySelector('button[type=submit]'); if (btn) { if (btn.disabled) return false; btn.disabled = true; btn.setAttribute('aria-disabled', 'true'); btn.textContent = {{ json_encode(__('Creating shipments...')) }}; }"
                        >
                            @csrf
                            <input type="hidden" name="preview_id" value="{{ $preview['id'] }}">
                            <x-ui.button
                                type="submit"
                                size="sm"
                                :disabled="$hasErrors"
                                :aria-describedby="$hasErrors ? 'bulkConfirmBlockedReason' : null"
                            >
                                {{ __('Confirm and create shipments') }}
                            </x-ui.button>
                        </form>
                    </div>
                </div>
            @else
                @php
                    $csvColumns = [
                        'origin_hub' => ['rule' => __('Serviceable hub code (e.g. IDJKT)'), 'required' => true],
                        'destination_hub' => ['rule' => __('Different serviceable hub code (e.g. SGSIN)'), 'required' => true],
                        'service_tier' => ['rule' => __('REGULAR or EXPRESS'), 'required' => true],
                        'hs_code' => ['rule' => __('Valid catalog HS code'), 'required' => true],
                        'commodity' => ['rule' => __('Goods description (max 255 chars)'), 'required' => true],
                        'cargo_type' => ['rule' => __('GENERAL_CARGO, DANGEROUS_GOODS, HAZMAT, or REEFER_PERISHABLE'), 'required' => true],
                        'weight_kg' => ['rule' => __('Numeric weight in kg (min 0.1)'), 'required' => true],
                        'volume_cbm' => ['rule' => __('Numeric volume in CBM (min 0.01)'), 'required' => true],
                        'declared_value_idr' => ['rule' => __('Declared goods value in IDR (min 1000)'), 'required' => true],
                        'recipient_email' => ['rule' => __('Optional valid email address'), 'required' => false],
                        'recipient_phone' => ['rule' => __('Optional contact phone number'), 'required' => false],
                    ];
                @endphp
                <div class="min-h-0 flex-1 overflow-y-auto space-y-4 pr-0.5">
                    <div class="grid grid-cols-1 gap-3 text-xs text-ink-secondary md:grid-cols-3">
                        <div class="rounded-xl border border-slate-200 bg-slate-50 space-y-1 p-3.5">
                            <strong class="block text-ink-primary">{{ __('1. Download Template') }}</strong>
                            <p>{{ __('Keep all 11 official CSV column headers in order and include up to 50 shipment rows per upload (max 256 KB).') }}</p>
                        </div>
                        <div class="rounded-xl border border-slate-200 bg-slate-50 space-y-1 p-3.5">
                            <strong class="block text-ink-primary">{{ __('2. Route & Tariff Validation') }}</strong>
                            <p>{{ __('Every row is checked against active World corridors, tariff tables, and customs screening rules before creation.') }}</p>
                        </div>
                        <div class="rounded-xl border border-slate-200 bg-slate-50 space-y-1 p-3.5">
                            <strong class="block text-ink-primary">{{ __('3. Review & Confirm') }}</strong>
                            <p>{{ __('No bookings are created until all rows pass validation and you confirm the preview batch.') }}</p>
                        </div>
                    </div>

                    <div class="rounded-xl border border-slate-200 bg-slate-50/70 p-3.5 space-y-2.5">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <h3 class="text-xs font-semibold uppercase tracking-wide text-ink-primary">{{ __('Required CSV Columns') }}</h3>
                            <span class="text-[11px] font-medium text-ink-muted">{{ __('9 required, 2 optional (keep exact template header order)') }}</span>
                        </div>
                        <div class="grid grid-cols-1 gap-2 sm:grid-cols-2 lg:grid-cols-3">
                            @foreach (\App\Modules\Customer\Services\BulkBookingImportService::HEADERS as $header)
                                @php($meta = $csvColumns[$header] ?? ['rule' => __('Template column'), 'required' => true])
                                <div class="flex items-start justify-between gap-2 rounded-lg border border-slate-200 bg-white px-2.5 py-2">
                                    <div class="min-w-0 space-y-0.5">
                                        <code class="block font-mono text-[11px] font-semibold text-[#1D4ED8] break-all">{{ $header }}</code>
                                        <p class="text-[11px] leading-snug text-ink-secondary">{{ $meta['rule'] }}</p>
                                    </div>
                                    <span @class([
                                        'shrink-0 rounded border px-1.5 py-0.5 text-[10px] font-semibold',
                                        'border-blue-200 bg-blue-50 text-blue-700' => $meta['required'],
                                        'border-slate-200 bg-slate-100 text-slate-600' => ! $meta['required'],
                                    ])>{{ $meta['required'] ? __('Required') : __('Optional') }}</span>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>
            @endif
        </x-ui.card>
    </div>
@endsection
