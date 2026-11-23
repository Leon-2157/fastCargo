<div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
    <x-ui.select name="transport_mode" label="Transport mode" :error="$errors->first('transport_mode')" required>
        <option value="">Select transport</option>
        @foreach (['TRUCK', 'SEA', 'AIR'] as $mode)
            <option value="{{ $mode }}" @selected(old('transport_mode') === $mode)>{{ $mode }}</option>
        @endforeach
    </x-ui.select>
    <x-ui.select name="segregation_type" label="Cargo segregation" :error="$errors->first('segregation_type')">
        @foreach (\App\Modules\Shared\Services\ManifestCapacityService::SEGREGATIONS as $segregation)
            <option value="{{ $segregation }}" @selected(old('segregation_type') === $segregation)>{{ str_replace('_', ' ', $segregation) }}</option>
        @endforeach
    </x-ui.select>
    <x-ui.input type="number" name="max_weight_kg" label="Weight limit (kg)" :value="old('max_weight_kg', 10000)" min="0.01" step="0.01" :error="$errors->first('max_weight_kg')" />
    <x-ui.input type="number" name="max_volume_cbm" label="Volume limit (cbm)" :value="old('max_volume_cbm', 33)" min="0.01" step="0.01" :error="$errors->first('max_volume_cbm')" />
    <x-ui.input type="datetime-local" name="cut_off_at" label="Load cut-off" :value="old('cut_off_at')" :error="$errors->first('cut_off_at')" />
</div>
