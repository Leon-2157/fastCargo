@if (in_array($manifest->status, \App\Modules\Shared\Models\OpsManifest::LOADING_STATUSES, true))
    <form method="POST" action="{{ route('operator.manifests.seal', $manifest) }}" class="grid gap-3">
        @csrf
        <x-ui.input name="iso_container_number" label="ISO container number" placeholder="ABCD1234567" pattern="[A-Z]{4}[0-9]{7}" :required="$requiresIsoContainer" :value="old('iso_container_number')" :error="$errors->first('iso_container_number')" />
        <x-ui.input name="origin_seal_number" label="Origin bolt seal" maxlength="48" required :value="old('origin_seal_number')" :error="$errors->first('origin_seal_number')" />
        <x-ui.button type="submit" variant="danger" size="sm" icon="shield">Lock &amp; Seal Manifest</x-ui.button>
    </form>
@elseif ($canVerifyArrivalSeal && $manifest->seal_status === 'SEALED_INTACT' && in_array($manifest->status, ['ARRIVED','UNLOADED'], true))
    <form method="POST" action="{{ route('operator.manifests.arrival-seal', $manifest) }}" class="grid gap-3">
        @csrf
        <x-ui.input name="arrival_seal_number" label="Arrival seal number" maxlength="48" required :error="$errors->first('arrival_seal_number')" />
        <label class="flex items-center gap-2 text-sm"><input type="checkbox" name="seal_damaged" value="1"> Seal shows damage</label>
        <x-ui.button type="submit" size="sm" icon="shield">Verify Arrival Seal</x-ui.button>
    </form>
@endif
