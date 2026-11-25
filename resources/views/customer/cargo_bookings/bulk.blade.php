@extends('layouts.dashboard')

@section('title', 'Bulk Booking Import')
@section('align-dashboard-content', '1')
@section('cockpit-viewport', 'lg:h-dvh lg:overflow-hidden')

@php
    $fx = app(\App\Modules\Shared\Services\ExchangeRateService::class);
    $activeCurrency = $fx->activeCurrency();
@endphp

@section('content')
    <div class="flex min-h-0 flex-1 flex-col gap-3">
        <div class="shrink-0">
            <x-layout.page-header title="Bulk Booking Import">
                <x-slot:breadcrumbs>
                    <a href="{{ route('customer.bookings.index') }}" class="inline-flex min-h-[36px] sm:min-h-0 items-center text-cyan-glow hover:underline">{{ __('nav.my_bookings') }}</a>
                    <span aria-hidden="true">/</span>
                    <span class="text-ink-primary">Bulk Booking Import</span>
                </x-slot:breadcrumbs>
            </x-layout.page-header>
        </div>

        <x-ui.card title="Import CSV" icon="file" class="shrink-0" padding="p-4">
            <div class="flex flex-wrap items-end gap-3">
                <x-ui.button :href="route('customer.bookings.bulk.template')" variant="secondary" size="sm">Download CSV Template</x-ui.button>
                <form method="POST" enctype="multipart/form-data" action="{{ route('customer.bookings.bulk.preview') }}" class="flex flex-1 flex-wrap items-end gap-3">
                    @csrf
                    <label class="grid min-w-[220px] flex-1 gap-1 text-xs font-medium text-ink-secondary">Shipment CSV
                        <input type="file" name="file" accept=".csv,text/csv" class="fc-input min-h-[40px] max-w-full py-1.5 text-xs" required>
                    </label>
                    <x-ui.button type="submit" size="sm">Validate and preview</x-ui.button>
                </form>
            </div>
            @error('file')<p role="alert" class="mt-2.5 text-xs text-crimson-glow">{{ $message }}</p>@enderror
        </x-ui.card>

        <x-ui.card :title="$preview && $preview['deadline'] >= now()->timestamp ? 'Validation Preview' : 'CSV Format Requirements'" icon="clipboard" class="flex min-h-0 flex-1 flex-col" padding="p-4 flex flex-1 flex-col min-h-0 overflow-hidden">
            @if ($preview && $preview['deadline'] >= now()->timestamp)
                <div class="min-h-0 flex-1 overflow-y-auto pr-0.5">
                    <x-ui.table card-mobile dense>
                        <x-slot:head><tr><th>Row</th><th>Corridor</th><th>Commodity</th><th>Estimated tariff</th><th>Screening</th></tr></x-slot:head>
                        @foreach ($preview['rows'] as $i => $entry)
                            <tr>
                                <td data-label="Row" class="font-mono">{{ $i + 2 }}</td>
                                <td data-label="Corridor">{{ $entry['row']['origin_hub'] }} &rarr; {{ $entry['row']['destination_hub'] }}</td>
                                <td data-label="Commodity">{{ $entry['row']['commodity'] }}</td>
                                <td data-label="Estimated tariff" class="font-mono tabular-nums">{{ $entry['errors'] ? '—' : $fx->convertFromIdr((float) $entry['total_idr'], $activeCurrency)['formatted'] }}</td>
                                <td data-label="Screening">
                                    @forelse ([...$entry['errors'], ...$entry['warnings']] as $finding)
                                        <p class="{{ $entry['errors'] ? 'text-crimson-glow' : 'text-amber-glow' }}">{{ $finding }}</p>
                                    @empty
                                        <span class="text-emerald-glow">Ready</span>
                                    @endforelse
                                </td>
                            </tr>
                        @endforeach
                    </x-ui.table>
                </div>
                <div class="mt-3 flex shrink-0 flex-wrap items-center justify-between gap-3 border-t border-border-subtle pt-3">
                    <p class="font-mono text-sm font-semibold text-ink-primary tabular-nums">Estimated total {{ $fx->convertFromIdr((float) array_sum(array_column($preview['rows'], 'total_idr')), $activeCurrency)['formatted'] }}</p>
                    @unless (collect($preview['rows'])->contains(fn ($entry) => $entry['errors'] !== []))
                        <form method="POST" action="{{ route('customer.bookings.bulk.commit') }}">
                            @csrf
                            <input type="hidden" name="preview_id" value="{{ $preview['id'] }}">
                            <x-ui.button type="submit" size="sm">Confirm and create shipments</x-ui.button>
                        </form>
                    @endunless
                </div>
            @else
                <div class="my-auto grid gap-3 text-xs text-ink-secondary sm:grid-cols-3">
                    <div class="fc-surface-elevated space-y-1 p-3.5">
                        <strong class="block text-ink-primary">1. Download Template</strong>
                        <p>Use the official CSV header row for origin hub, destination hub, commodity, weight, dimensions, and service tier.</p>
                    </div>
                    <div class="fc-surface-elevated space-y-1 p-3.5">
                        <strong class="block text-ink-primary">2. Route &amp; Tariff Validation</strong>
                        <p>Every row is checked against active ASEAN corridors, tariff tables, and customs screening rules before creation.</p>
                    </div>
                    <div class="fc-surface-elevated space-y-1 p-3.5">
                        <strong class="block text-ink-primary">3. Review &amp; Confirm</strong>
                        <p>No bookings are created until all rows pass validation and you confirm the preview batch.</p>
                    </div>
                </div>
            @endif
        </x-ui.card>
    </div>
@endsection
