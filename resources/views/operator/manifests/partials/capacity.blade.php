@php
    $segregationLabel = __(str_replace('_', ' ', (string) ($manifest->segregation_type ?? 'GENERAL')));
@endphp

<section class="rounded-2xl bg-[#0B0D10] border border-white/[0.07] p-5 space-y-4 min-w-0" aria-label="{{ __('Capacity') }}">
    <header class="flex flex-wrap items-center justify-between gap-2 border-b border-white/[0.07] pb-3.5 min-w-0">
        <div class="flex items-center gap-2.5 min-w-0">
            <span class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-xl border border-[#1A73FF]/35 bg-[#1A73FF]/12 text-[#60A5FA]">
                <x-icon name="box" :size="16" />
            </span>
            <h2 class="font-display text-sm sm:text-base font-semibold text-[#F3F4F6]">
                {{ __('Capacity') }}
            </h2>
        </div>

        <span class="inline-flex items-center rounded-full bg-[#13161B] border border-white/[0.10] px-2.5 py-0.5 font-mono text-[11px] font-semibold text-[#A1A7B3]">
            {{ $segregationLabel }}
        </span>
    </header>

    <div class="space-y-4 min-w-0">
        @foreach (['kg' => [__('Weight'), $manifest->max_weight_kg], 'cbm' => [__('Volume'), $manifest->max_volume_cbm]] as $unit => [$label, $limit])
            @php
                $loadedVal = (float) ($manifestLoad[$unit] ?? 0);
                $limitVal = (float) $limit;
                $percent = $limitVal > 0 ? (int) round(($loadedVal / $limitVal) * 100) : 0;
                $barWidth = min(100, max(0, $percent));

                if ($percent >= 100) {
                    $barFillClass = 'bg-[#EF4444]';
                    $pctTextClass = 'text-[#F87171] border-[#EF4444]/35 bg-[#EF4444]/14';
                } elseif ($percent >= 80) {
                    $barFillClass = 'bg-[#F59E0B]';
                    $pctTextClass = 'text-[#FBBF24] border-[#F59E0B]/35 bg-[#F59E0B]/14';
                } else {
                    $barFillClass = 'bg-[#1A73FF]';
                    $pctTextClass = 'text-[#60A5FA] border-[#1A73FF]/35 bg-[#1A73FF]/14';
                }
            @endphp
            <div class="rounded-xl bg-[#13161B] border border-white/[0.08] p-3.5 space-y-2 min-w-0">
                <div class="flex flex-wrap items-center justify-between gap-2 text-xs min-w-0">
                    <span class="font-medium text-[#A1A7B3]">{{ $label }}</span>
                    <div class="flex items-center gap-2 min-w-0">
                        <span class="font-mono tabular-nums font-semibold text-[#F3F4F6]">
                            {{ number_format($loadedVal, 2) }} / {{ number_format($limitVal, 2) }} {{ $unit }}
                        </span>
                        <span class="inline-flex items-center rounded-full border px-2 py-0.5 font-mono text-[11px] font-semibold tabular-nums {{ $pctTextClass }}">
                            {{ $percent }}%
                        </span>
                    </div>
                </div>
                <div
                    role="meter"
                    aria-label="{{ __(':label capacity', ['label' => $label]) }}"
                    aria-valuemin="0"
                    aria-valuemax="100"
                    aria-valuenow="{{ min(100, $percent) }}"
                    class="h-2.5 w-full overflow-hidden rounded-full bg-[#06070A] border border-white/[0.08]"
                >
                    <div class="h-full rounded-full transition-all duration-300 {{ $barFillClass }}" style="width: {{ $barWidth }}%"></div>
                </div>
            </div>
        @endforeach
    </div>
</section>
