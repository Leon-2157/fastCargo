<form method="POST" action="{{ $profile ? route('admin.customs.profiles.update', $profile) : route('admin.customs.profiles.store') }}" class="mt-3 grid gap-3 sm:grid-cols-2">
    @csrf
    @if ($profile)
        @method('PUT')
    @else
        <label class="grid gap-1 text-sm">Country
            <select class="fc-input" name="country_code" required>
                @foreach ($availableCountries as $country)<option value="{{ $country }}">{{ app(\App\Modules\Shared\Services\CountryDirectoryService::class)->countryName($country) }}</option>@endforeach
            </select>
        </label>
    @endif
    @foreach (['vat_gst_rate_pct' => 'VAT / GST (%)', 'default_duty_rate_pct' => 'Standard duty (%)', 'atiga_preferential_duty_pct' => 'ATIGA duty (%)', 'de_minimis_usd' => 'De minimis (USD)'] as $field => $label)
        <label class="grid gap-1 text-sm">{{ $label }}
            <input class="fc-input" name="{{ $field }}" type="number" min="0" step="0.01" required value="{{ $profile?->{$field} ?? 0 }}">
        </label>
    @endforeach
    <label class="grid gap-1 text-sm sm:col-span-2">Notes
        <textarea class="fc-input" name="notes" maxlength="2000">{{ $profile?->notes }}</textarea>
    </label>
    <div><x-ui.button type="submit">Save tax profile</x-ui.button></div>
</form>
@if ($profile)
    <form method="POST" action="{{ route('admin.customs.profiles.destroy', $profile) }}" class="mt-3">
        @csrf
        @method('DELETE')
        <x-ui.button type="submit" variant="danger" size="sm">Delete tax profile</x-ui.button>
    </form>
@endif
