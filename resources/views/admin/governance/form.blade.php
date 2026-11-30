@php
  $record = $record ?? null;
  $isEdit = $isEdit ?? (bool) $record;
  $formId = $formId ?? ($isEdit ? 'governanceEditForm' : 'governanceCreateForm');
  $deleteFormId = $deleteFormId ?? 'governanceDeleteForm';
  $resubmitted = $errors->any() && old('_modal') === ($isEdit ? 'governanceEditModal' : 'governanceCreateModal');
  $selectedId = $record?->getKey() ?? ($isEdit && $resubmitted ? old('_record') : null);
@endphp

<form
  id="{{ $formId }}"
  method="POST"
  action="{{ $isEdit ? ($selectedId ? route('admin.governance.update', [$catalog, $selectedId]) : '#') : route('admin.governance.store', $catalog) }}"
  class="grid gap-3 sm:grid-cols-2"
>
  @csrf
  @if ($resubmitted)
    <x-ui.alert type="danger" class="sm:col-span-2" :dismissible="false">
      <ul class="list-disc space-y-1 pl-4">
        @foreach ($errors->all() as $error)
          <li>{{ $error }}</li>
        @endforeach
      </ul>
    </x-ui.alert>
  @endif
  @if ($isEdit)
    @method('PUT')
  @endif

  @foreach ($fields as $name => [$label, $type, $rules])
    @php
      $oldKey = $catalog === 'promos' && $name === 'code' ? '_promo_code' : $name;
      $value = $resubmitted ? old($oldKey, $name === 'min_order_idr' ? 0 : null) : ($record?->{$name} ?? ($name === 'min_order_idr' ? 0 : null));
      $required = in_array('required', is_array($rules) ? $rules : explode('|', $rules), true);
    @endphp
    @if (is_array($type))
      <div class="min-w-0">
        <label for="{{ $formId }}_{{ $name }}" class="fc-label">{{ __($label) }}</label>
        <select id="{{ $formId }}_{{ $name }}" name="{{ $name }}" data-gov-field="{{ $name }}" class="fc-select min-h-[44px] w-full">
          @foreach ($type as $option)
            <option value="{{ $option }}" @selected(($value ?? '') === $option)>
              {{ __(match ($option) {
                  '' => 'All',
                  'en' => 'English',
                  'id' => 'Indonesian',
                  'FIXED_IDR' => 'Fixed amount (IDR)',
                  default => \Illuminate\Support\Str::headline(strtolower($option)),
              }) }}
            </option>
          @endforeach
        </select>
      </div>
    @elseif ($type === 'checkbox')
      <label class="flex items-center gap-2.5 min-h-[44px] text-sm font-medium text-slate-200 cursor-pointer sm:col-span-2">
        <input type="hidden" name="{{ $name }}" value="0">
        <input
          id="{{ $formId }}_{{ $name }}"
          type="checkbox"
          name="{{ $name }}"
          data-gov-field="{{ $name }}"
          value="1"
          @checked($value ?? true)
          class="h-4 w-4 rounded accent-cyan-glow"
        >
        <span>{{ __($label) }}</span>
      </label>
    @elseif ($type === 'textarea')
      <div class="min-w-0 sm:col-span-2">
        <label for="{{ $formId }}_{{ $name }}" class="fc-label">{{ __($label) }}</label>
        <textarea
          id="{{ $formId }}_{{ $name }}"
          name="{{ $name }}"
          data-gov-field="{{ $name }}"
          rows="4"
          class="fc-textarea min-h-[96px] w-full"
          required
        >{{ $value }}</textarea>
      </div>
    @else
      <x-ui.input
        :id="$formId . '_' . $name"
        :name="$name"
        :label="__($label)"
        :type="$type"
        :step="$type === 'number' ? ($name === 'usage_limit' ? '1' : '0.01') : null"
        :required="$required && $name !== 'slug'"
        :error="$resubmitted ? $errors->first($name) : null"
        :data-gov-field="$name"
        :value="$value instanceof \DateTimeInterface ? app(\App\Modules\Shared\Services\UserTimezoneService::class)->formatForLocalInput($value) : $value"
      />
    @endif
  @endforeach

  <div class="flex flex-wrap items-center justify-end gap-2 sm:col-span-2 pt-2 border-t border-slate-400/15">
    <x-ui.button type="button" variant="secondary" size="sm" data-fc-dismiss="modal">{{ __('Cancel') }}</x-ui.button>
    <x-ui.button type="submit" variant="primary" size="sm" icon="check">{{ __('Save entry') }}</x-ui.button>
  </div>
</form>

@if ($isEdit)
  <form
    id="{{ $deleteFormId }}"
    method="POST"
    action="{{ $selectedId ? route('admin.governance.destroy', [$catalog, $selectedId]) : '#' }}"
    onsubmit="return confirm(@js(__('Remove this entry?')))"
    class="mt-3 pt-3 border-t border-slate-400/15 flex items-center justify-end"
  >
    @csrf
    @method('DELETE')
    <x-ui.button type="submit" size="sm" variant="danger">{{ __('Remove entry') }}</x-ui.button>
  </form>
@endif
