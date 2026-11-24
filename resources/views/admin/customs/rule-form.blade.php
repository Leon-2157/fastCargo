<form method="POST" action="{{ $rule ? route('admin.customs.rules.update', $rule) : route('admin.customs.rules.store') }}" class="mt-3 grid gap-3 sm:grid-cols-2">
    @csrf
    @if ($rule) @method('PUT') @endif
    <label class="grid gap-1 text-sm">HS code prefix
        <input name="hs_code_prefix" maxlength="16" class="fc-input" value="{{ $rule?->hs_code_prefix }}">
    </label>
    <label class="grid gap-1 text-sm">Keyword
        <input name="keyword" maxlength="100" class="fc-input" value="{{ $rule?->keyword }}">
    </label>
    <label class="grid gap-1 text-sm">Transport mode
        <select class="fc-input" name="transport_mode">
            @foreach (['ALL', 'AIR', 'SEA', 'TRUCK'] as $mode)
                <option @selected($rule?->transport_mode === $mode)>{{ $mode }}</option>
            @endforeach
        </select>
    </label>
    <label class="grid gap-1 text-sm">Destination
        <select class="fc-input" name="country_code">
            <option value="">All countries</option>
            @foreach (\App\Modules\Shared\Models\CountryTaxProfile::COUNTRIES as $country)
                <option value="{{ $country }}" @selected($rule?->country_code === $country)>{{ app(\App\Modules\Shared\Services\CountryDirectoryService::class)->countryName($country) }}</option>
            @endforeach
        </select>
    </label>
    <label class="grid gap-1 text-sm">Action
        <select class="fc-input" name="action">
            <option value="BLOCK">Block</option>
            <option value="WARN_REQUIRE_DOC" @selected($rule?->action === 'WARN_REQUIRE_DOC')>Require document</option>
        </select>
    </label>
    <label class="grid gap-1 text-sm">Required document
        <select class="fc-input" name="required_doc_type">
            <option value="">None</option>
            @foreach (\App\Modules\Shared\Models\BookingCustomsDocument::TYPES as $type)
                <option value="{{ $type }}" @selected($rule?->required_doc_type === $type)>{{ str_replace('_', ' ', $type) }}</option>
            @endforeach
        </select>
    </label>
    <label class="grid gap-1 text-sm sm:col-span-2">Reason
        <textarea class="fc-input" name="reason" required maxlength="2000">{{ $rule?->reason }}</textarea>
    </label>
    <label class="flex items-center gap-2 text-sm">
        <input type="hidden" name="is_active" value="0">
        <input type="checkbox" name="is_active" value="1" @checked($rule?->is_active ?? true)> Active
    </label>
    <div><x-ui.button type="submit">Save screening rule</x-ui.button></div>
</form>
@if ($rule)
    <form method="POST" action="{{ route('admin.customs.rules.destroy', $rule) }}" class="mt-3">
        @csrf
        @method('DELETE')
        <x-ui.button type="submit" variant="danger" size="sm">Delete rule</x-ui.button>
    </form>
@endif
