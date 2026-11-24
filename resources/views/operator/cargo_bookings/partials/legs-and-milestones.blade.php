@if ($booking->total_distance_km !== null)
  <p class="text-sm text-ink-primary">{{ __('booking.total_distance', ['km' => number_format((float) $booking->total_distance_km, 2)]) }}</p>
@endif
@if ($booking->shipmentLegs && $booking->shipmentLegs->isNotEmpty())
    <x-ui.card title="Multi-Leg Execution Chain" icon="route" padding="p-0">
        <x-slot:actions>
            @if ($hubPayStatus === 'REFUNDED')
                <x-ui.badge tone="cyan" size="xs">REFUNDED</x-ui.badge>
            @elseif ($hubPayStatus === 'PARTIALLY_REFUNDED')
                <x-ui.badge tone="indigo" size="xs">PARTIALLY_REFUNDED</x-ui.badge>
            @elseif ($hubPayStatus === 'CANCELLED')
                <x-ui.badge tone="crimson" size="xs">CANCELLED</x-ui.badge>
            @elseif ($hubPayStatus !== 'PAID_SETTLED')
                <x-ui.badge tone="amber" size="xs">Awaiting Settlement</x-ui.badge>
            @endif
        </x-slot:actions>

        <x-ui.table dense card-mobile>
            <x-slot:head>
                <tr>
                    <th>#</th>
                    <th>Leg Type</th>
                    <th>Mode</th>
                    <th>Segment</th>
                    <th>{{ __('booking.distance_label') }}</th>
                    <th>Status</th>
                    <th class="text-right">Actions</th>
                </tr>
            </x-slot:head>

            @foreach ($booking->shipmentLegs->sortBy('sequence_order') as $leg)
                @php
                    $canOperateLeg = ! $hubOperationalHalted
                        && ! $booking->isExecutionHalted()
                        && (!isset($profile) || !$profile->assigned_hub_id || in_array($profile->assigned_hub_id, [$leg->from_hub_id, $leg->to_hub_id], true));
                @endphp
                <tr>
                    <td class="font-mono font-bold text-ink-primary">{{ $leg->sequence_order }}</td>
                    <td><x-ui.badge tone="slate" size="xs">{{ str_replace('_', ' ', $leg->leg_type) }}</x-ui.badge></td>
                    <td class="font-mono text-xs text-cyan-glow">{{ $leg->transport_mode }}</td>
                    <td class="font-mono text-xs text-ink-primary whitespace-nowrap">{{ app(\App\Modules\Shared\Services\CountryDirectoryService::class)->formatHubLabel($leg->fromHub) ?: 'Pickup' }} &rarr; {{ app(\App\Modules\Shared\Services\CountryDirectoryService::class)->formatHubLabel($leg->toHub) ?: 'Delivery' }}</td>
                    <td class="tabular-nums">{{ $leg->distance_km === null ? '—' : number_format((float) $leg->distance_km, 2).' km' }}</td>
                    <td>
                        <div class="flex flex-wrap items-center gap-1">
                            <x-ui.badge :status="$leg->status" size="xs">{{ $leg->status }}</x-ui.badge>
                            @if (($leg->sla_status ?? 'ON_TRACK') === 'BREACHED')
                                <x-ui.badge tone="crimson" size="xs" dot pulse>SLA BREACHED</x-ui.badge>
                            @elseif (($leg->sla_status ?? 'ON_TRACK') === 'WARNING')
                                <x-ui.badge tone="amber" size="xs" dot>SLA WARNING</x-ui.badge>
                            @endif
                        </div>
                    </td>
                    <td class="text-right">
                        @if ($leg->status === 'FAILED')
                            <span class="text-xs font-semibold text-[#FDA4AF]">Exception Halted</span>
                        @elseif ($canOperateLeg)
                            <div class="inline-flex flex-wrap items-center justify-end gap-1.5">
                                @if ($leg->status === 'IN_TRANSIT')
                                    <span class="inline-flex items-center gap-1.5">
                                        <span data-gps-live-indicator class="hidden h-2 w-2 rounded-full bg-emerald-glow ais-live-dot" aria-hidden="true"></span>
                                        <x-ui.button type="button" variant="secondary" size="sm" icon="crosshair" data-gps-push-url="{{ route('operator.legs.gps-push', $leg->id, false) }}" aria-pressed="false">
                                            <span data-gps-btn-label>Broadcast My GPS</span>
                                        </x-ui.button>
                                    </span>
                                @endif
                                @if (in_array($leg->status, ['PENDING', 'ASSIGNED'], true))
                                    <form method="POST" action="{{ route('operator.legs.dispatch', $leg->id) }}" class="inline-block">
                                        @csrf
                                        <x-ui.button type="submit" variant="primary" size="sm" icon="send">Dispatch</x-ui.button>
                                    </form>
                                @elseif (in_array($leg->status, ['IN_TRANSIT', 'ARRIVED_HUB'], true))
                                    <form method="POST" action="{{ route('operator.legs.handover', $leg->id) }}" class="inline-block">
                                        @csrf
                                        <x-ui.button type="submit" variant="emerald" size="sm" icon="check">Confirm Handover</x-ui.button>
                                    </form>
                                    @if ($leg->leg_type === 'LAST_MILE')
                                        <x-ui.button :href="route('operator.epod.form', $booking->id)" variant="secondary" size="sm">Sign ePOD</x-ui.button>
                                    @endif
                                @else
                                    <span class="text-xs text-ink-muted">Completed</span>
                                @endif
                            </div>
                        @elseif ($booking->isExecutionHalted() || $booking->shipmentLegs->contains('status', 'FAILED'))
                            <span class="text-xs text-ink-muted">{{ $leg->status }}</span>
                        @else
                            <span class="text-xs text-ink-muted">Cross-Hub</span>
                        @endif
                    </td>
                </tr>
            @endforeach
        </x-ui.table>
    </x-ui.card>
@endif

<x-ui.card title="Upload Receive / Condition Photo Proof" icon="radar">
    <form method="POST" action="{{ route('operator.bookings.photos.store', $booking->id) }}" enctype="multipart/form-data" class="grid grid-cols-1 sm:grid-cols-12 gap-3 items-end">
        @csrf
        <input type="hidden" name="stage" value="RECEIVE_HUB">
        <div class="sm:col-span-5">
            <label for="receiveHubPhotoInput" class="fc-label text-xs">Inspection Photo (JPEG/PNG/WebP, max 2MB)</label>
            <input id="receiveHubPhotoInput" type="file" name="photo" accept="image/jpeg,image/png,image/webp" class="fc-input min-h-[44px] text-xs" required>
        </div>
        <div class="sm:col-span-5">
            <x-ui.input name="caption" label="Condition Note (optional)" placeholder="e.g. Container seal intact at receiving bay" />
        </div>
        <div class="sm:col-span-2">
            <x-ui.button type="submit" variant="secondary" size="sm" class="w-full">Upload</x-ui.button>
        </div>
    </form>
</x-ui.card>

<x-ui.photo-gallery :photos="$booking->inspectionPhotos" role="operator" />

<x-ui.card title="Append Milestone Event" icon="radar">
    @if ($hubOperationalHalted)
        <x-ui.alert type="info" :dismissible="false">
            Milestone logging is locked while consignment status is <strong>{{ $booking->cargo_status }}</strong> ({{ $hubPayStatus }}).
        </x-ui.alert>
    @else
        <form method="POST" action="{{ route('operator.tracking.event', $booking->id) }}" class="space-y-4">
            @csrf
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <x-ui.input
                    name="event_name"
                    label="Event Milestone Description"
                    placeholder="e.g. Cleared Customs Inspection at Gate 03"
                    required
                />

                <x-ui.select name="current_status" label="Target Operational Status" required>
                    <option value="GATE_IN">GATE_IN (Port Entry)</option>
                    <option value="CUSTOMS_INSPECTION">CUSTOMS_INSPECTION (Inspection Area)</option>
                    <option value="CUSTOMS_CLEARED">CUSTOMS_CLEARED (Clearance Issued)</option>
                    <option value="SAILING">SAILING (Vessel Departed)</option>
                    <option value="ARRIVED">ARRIVED (Destination Port)</option>
                    <option value="WEATHER_HOLD">WEATHER_HOLD (Meteorological Delay)</option>
                    <option value="OUT_FOR_DELIVERY">OUT_FOR_DELIVERY (Final Mile)</option>
                </x-ui.select>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <x-ui.input
                    type="number"
                    step="0.0000001"
                    name="latitude"
                    label="GPS Latitude"
                    :value="$opShowOrigHub?->latitude ?? -6.1050"
                    class="font-mono tabular-nums"
                    required
                />
                <x-ui.input
                    type="number"
                    step="0.0000001"
                    name="longitude"
                    label="GPS Longitude"
                    :value="$opShowOrigHub?->longitude ?? 106.8847"
                    class="font-mono tabular-nums"
                    required
                />
            </div>

            <x-ui.button type="submit" variant="primary" size="sm" icon="plus">
                Log Milestone &amp; Broadcast Telemetry
            </x-ui.button>
        </form>
    @endif
</x-ui.card>
