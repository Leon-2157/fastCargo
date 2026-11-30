@php
    $tz = app(\App\Modules\Shared\Services\UserTimezoneService::class);
    $opUser = auth('operator')->user();
    $minLocalNow = now()->timezone($tz->resolve($opUser))->format('Y-m-d\TH:i');
    $selectedMode = old('transport_mode', 'SEA');
@endphp

<div class="grid grid-cols-1 gap-4 sm:grid-cols-2 min-w-0">
    <x-ui.select
        id="manifestTransportMode"
        name="transport_mode"
        :label="__('Transport mode')"
        :error="$errors->first('transport_mode')"
        class="bg-[#13161B]"
        required
    >
        @foreach (['SEA' => __('SEA (Maritime Vessel)'), 'AIR' => __('AIR (Air Freight)'), 'TRUCK' => __('TRUCK (Land Haulage)')] as $mode => $modeLabel)
            <option value="{{ $mode }}" @selected($selectedMode === $mode)>{{ $modeLabel }}</option>
        @endforeach
    </x-ui.select>

    <x-ui.select
        name="segregation_type"
        :label="__('Cargo segregation')"
        :error="$errors->first('segregation_type')"
        class="bg-[#13161B]"
    >
        @foreach (\App\Modules\Shared\Services\ManifestCapacityService::SEGREGATIONS as $segregation)
            <option value="{{ $segregation }}" @selected(old('segregation_type', 'GENERAL') === $segregation)>{{ __(str_replace('_', ' ', (string) $segregation)) }}</option>
        @endforeach
    </x-ui.select>

    <x-ui.input
        type="number"
        name="max_weight_kg"
        :label="__('Weight limit (kg)')"
        :value="old('max_weight_kg', 10000)"
        min="0.01"
        step="0.01"
        class="bg-[#13161B] font-mono tabular-nums"
        :error="$errors->first('max_weight_kg')"
    />

    <x-ui.input
        type="number"
        name="max_volume_cbm"
        :label="__('Volume limit (cbm)')"
        :value="old('max_volume_cbm', 33)"
        min="0.01"
        step="0.01"
        class="bg-[#13161B] font-mono tabular-nums"
        :error="$errors->first('max_volume_cbm')"
    />

    <div class="sm:col-span-2 min-w-0">
        <x-ui.input
            type="datetime-local"
            name="cut_off_at"
            :label="__('Load cut-off (:tz)', ['tz' => $tz->resolve($opUser)])"
            :value="old('cut_off_at', $defaultCutOffLocal ?? '')"
            min="{{ $minLocalNow }}"
            class="bg-[#13161B] font-mono tabular-nums"
            :error="$errors->first('cut_off_at')"
        />
    </div>
</div>
