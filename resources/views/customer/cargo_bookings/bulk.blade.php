@extends('layouts.dashboard')

@section('title', 'Bulk Booking Import')

@section('content')
    <div class="space-y-5">
        <x-layout.page-header title="Bulk Booking Import" subtitle="Validate routes and review charges before creating shipments." />
        <x-ui.card title="Import CSV" :telemetry-code="null">
            <div class="flex flex-wrap items-end gap-4">
                <x-ui.button :href="route('customer.bookings.bulk.template')" variant="secondary">Download CSV Template</x-ui.button>
                <form method="POST" enctype="multipart/form-data" action="{{ route('customer.bookings.bulk.preview') }}" class="flex flex-wrap items-end gap-3">
                    @csrf
                    <label class="grid gap-1 text-sm">Shipment CSV
                        <input type="file" name="file" accept=".csv,text/csv" class="fc-input max-w-full" required>
                    </label>
                    <x-ui.button type="submit">Validate and preview</x-ui.button>
                </form>
            </div>
            @error('file')<p role="alert" class="mt-3 text-sm text-crimson-glow">{{ $message }}</p>@enderror
        </x-ui.card>

        @if ($preview && $preview['deadline'] >= now()->timestamp)
            <x-ui.card title="Validation Preview" :telemetry-code="null">
                <x-ui.table card-mobile dense>
                    <x-slot:head><tr><th>Row</th><th>Corridor</th><th>Commodity</th><th>Estimated tariff</th><th>Screening</th></tr></x-slot:head>
                    @foreach ($preview['rows'] as $i => $entry)
                        <tr>
                            <td data-label="Row">{{ $i + 2 }}</td>
                            <td data-label="Corridor">{{ $entry['row']['origin_hub'] }} → {{ $entry['row']['destination_hub'] }}</td>
                            <td data-label="Commodity">{{ $entry['row']['commodity'] }}</td>
                            <td data-label="Estimated tariff">{{ $entry['errors'] ? '—' : 'Rp '.number_format($entry['total_idr'], 0, ',', '.') }}</td>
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
                <div class="mt-4 flex flex-wrap items-center justify-between gap-3">
                    <p class="font-mono text-sm">Estimated total Rp {{ number_format(array_sum(array_column($preview['rows'], 'total_idr')), 0, ',', '.') }}</p>
                    @unless (collect($preview['rows'])->contains(fn ($entry) => $entry['errors'] !== []))
                        <form method="POST" action="{{ route('customer.bookings.bulk.commit') }}">
                            @csrf
                            <input type="hidden" name="preview_id" value="{{ $preview['id'] }}">
                            <x-ui.button type="submit">Confirm and create shipments</x-ui.button>
                        </form>
                    @endunless
                </div>
            </x-ui.card>
        @endif
    </div>
@endsection
