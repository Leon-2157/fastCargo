<form method="POST" action="{{ $record ? route('admin.governance.update', [$catalog, $record]) : route('admin.governance.store', $catalog) }}" class="mt-3 grid gap-3 sm:grid-cols-2">
    @csrf
    @if ($record) @method('PUT') @endif
    @foreach ($fields as $name => [$label, $type])
        @php($value = $record?->{$name} ?? ($name === 'min_order_idr' ? 0 : null))
        @if (is_array($type))
            <label class="grid gap-1 text-sm">{{ $label }}
                <select name="{{ $name }}" class="fc-input">
                    @foreach ($type as $option)
                        <option value="{{ $option }}" @selected(($value ?? '') === $option)>{{ $option === '' ? 'All' : str_replace('_', ' ', $option) }}</option>
                    @endforeach
                </select>
            </label>
        @elseif ($type === 'checkbox')
            <label class="flex items-center gap-2 text-sm">
                <input type="hidden" name="{{ $name }}" value="0">
                <input type="checkbox" name="{{ $name }}" value="1" @checked($value ?? true)> {{ $label }}
            </label>
        @elseif ($type === 'textarea')
            <label class="grid gap-1 text-sm sm:col-span-2">{{ $label }}
                <textarea name="{{ $name }}" rows="4" class="fc-input" required>{{ $value }}</textarea>
            </label>
        @else
            <x-ui.input :name="$name" :label="$label" :type="$type" step="any" :value="$value instanceof \DateTimeInterface ? $value->format('Y-m-d\TH:i') : $value" />
        @endif
    @endforeach
    <div><x-ui.button type="submit">Save entry</x-ui.button></div>
</form>
@if ($record)
    <form method="POST" action="{{ route('admin.governance.destroy', [$catalog, $record]) }}" class="mt-3">
        @csrf
        @method('DELETE')
        <x-ui.button type="submit" size="sm" variant="danger">Remove entry</x-ui.button>
    </form>
@endif
