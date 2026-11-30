@php
  $profile = $profile ?? null;
  $isEdit = $isEdit ?? (bool) $profile;
  $formId = $formId ?? ($isEdit ? 'customsProfileEditForm' : 'customsProfileCreateForm');
  $deleteFormId = $deleteFormId ?? 'customsProfileDeleteForm';
  $countryDirectory = app(\App\Modules\Shared\Services\CountryDirectoryService::class);
  $resubmitted = $errors->any() && old('_modal') === ($isEdit ? 'customsProfileEditModal' : 'customsProfileCreateModal');
  $selectedId = $profile?->getKey() ?? ($isEdit && $resubmitted ? old('_record') : null);
@endphp

<form
  id="{{ $formId }}"
  method="POST"
  action="{{ $isEdit ? ($selectedId ? route('admin.customs.profiles.update', $selectedId) : '#') : route('admin.customs.profiles.store') }}"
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
    <div class="sm:col-span-2 rounded-xl border border-slate-400/15 bg-[#111B33] px-3.5 py-2.5 flex items-center justify-between gap-2">
      <span class="text-xs font-semibold uppercase tracking-wider text-slate-400">{{ __('Country') }}</span>
      <span id="{{ $formId }}_country_label" class="font-mono text-xs font-semibold text-cyan-glow">
        {{ $profile ? $countryDirectory->countryName($profile->country_code) . ' (' . $profile->country_code . ')' : '-' }}
      </span>
    </div>
  @else
    <div class="min-w-0 sm:col-span-2">
      <label for="{{ $formId }}_country_code" class="fc-label">{{ __('Country') }}</label>
      <select id="{{ $formId }}_country_code" class="fc-select min-h-[44px] w-full" name="country_code" required>
        @foreach ($availableCountries ?? [] as $country)
          <option value="{{ $country }}" @selected($resubmitted && old('country_code') === $country)>{{ $countryDirectory->countryName($country) }} ({{ $country }})</option>
        @endforeach
      </select>
    </div>
  @endif

  @foreach ([
    'vat_gst_rate_pct' => __('VAT / GST (%)'),
    'default_duty_rate_pct' => __('Standard duty (%)'),
    'atiga_preferential_duty_pct' => __('ATIGA duty (%)'),
    'de_minimis_usd' => __('De minimis (USD)'),
  ] as $field => $label)
    <div class="min-w-0">
      <label for="{{ $formId }}_{{ $field }}" class="fc-label">{{ $label }}</label>
      <input
        id="{{ $formId }}_{{ $field }}"
        class="fc-input min-h-[44px] w-full font-mono tabular-nums"
        name="{{ $field }}"
        data-profile-field="{{ $field }}"
        type="number"
        min="0"
        step="0.01"
        required
        value="{{ $resubmitted ? old($field) : ($profile?->{$field} ?? 0) }}"
      >
    </div>
  @endforeach

  <div class="min-w-0 sm:col-span-2">
    <label for="{{ $formId }}_notes" class="fc-label">{{ __('Notes') }}</label>
    <textarea
      id="{{ $formId }}_notes"
      class="fc-textarea min-h-[76px] w-full"
      name="notes"
      data-profile-field="notes"
      maxlength="2000"
    >{{ $resubmitted ? old('notes') : $profile?->notes }}</textarea>
  </div>

  <div class="flex flex-wrap items-center justify-end gap-2 sm:col-span-2 pt-2 border-t border-slate-400/15">
    <x-ui.button type="button" variant="secondary" size="sm" data-fc-dismiss="modal">{{ __('Cancel') }}</x-ui.button>
    <x-ui.button type="submit" variant="primary" size="sm" icon="check">{{ __('Save tax profile') }}</x-ui.button>
  </div>
</form>

@if ($isEdit)
  <form
    id="{{ $deleteFormId }}"
    method="POST"
    action="{{ $selectedId ? route('admin.customs.profiles.destroy', $selectedId) : '#' }}"
    onsubmit="return confirm(@js(__('Remove this entry?')))"
    class="mt-3 pt-3 border-t border-slate-400/15 flex items-center justify-end"
  >
    @csrf
    @method('DELETE')
    <x-ui.button type="submit" variant="danger" size="sm">{{ __('Delete tax profile') }}</x-ui.button>
  </form>
@endif
