@php
  $rule = $rule ?? null;
  $isEdit = $isEdit ?? (bool) $rule;
  $formId = $formId ?? ($isEdit ? 'customsRuleEditForm' : 'customsRuleCreateForm');
  $deleteFormId = $deleteFormId ?? 'customsRuleDeleteForm';
  $worldCountries = app(\App\Modules\Shared\Services\CountryDirectoryService::class)->allCountriesList();
  $resubmitted = $errors->any() && old('_modal') === ($isEdit ? 'customsRuleEditModal' : 'customsRuleCreateModal');
  $selectedId = $rule?->getKey() ?? ($isEdit && $resubmitted ? old('_record') : null);
@endphp

<form
  id="{{ $formId }}"
  method="POST"
  action="{{ $isEdit ? ($selectedId ? route('admin.customs.rules.update', $selectedId) : '#') : route('admin.customs.rules.store') }}"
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

  <div class="min-w-0">
    <label for="{{ $formId }}_hs_code_prefix" class="fc-label">{{ __('HS code prefix') }}</label>
    <input
      id="{{ $formId }}_hs_code_prefix"
      name="hs_code_prefix"
      data-rule-field="hs_code_prefix"
      maxlength="16"
      class="fc-input min-h-[44px] w-full"
      value="{{ ($resubmitted ? old('hs_code_prefix') : $rule?->hs_code_prefix) }}"
    >
  </div>

  <div class="min-w-0">
    <label for="{{ $formId }}_keyword" class="fc-label">{{ __('Keyword') }}</label>
    <input
      id="{{ $formId }}_keyword"
      name="keyword"
      data-rule-field="keyword"
      maxlength="100"
      class="fc-input min-h-[44px] w-full"
      value="{{ ($resubmitted ? old('keyword') : $rule?->keyword) }}"
    >
  </div>

  <div class="min-w-0">
    <label for="{{ $formId }}_transport_mode" class="fc-label">{{ __('Transport mode') }}</label>
    <select id="{{ $formId }}_transport_mode" class="fc-select min-h-[44px] w-full" name="transport_mode" data-rule-field="transport_mode">
      @foreach (['ALL' => __('ALL'), 'AIR' => __('AIR'), 'SEA' => __('SEA'), 'TRUCK' => __('TRUCK')] as $mode => $modeLabel)
        <option value="{{ $mode }}" @selected(($resubmitted ? old('transport_mode') : $rule?->transport_mode) === $mode)>{{ $modeLabel }}</option>
      @endforeach
    </select>
  </div>

  <div class="min-w-0">
    <label for="{{ $formId }}_country_code" class="fc-label">{{ __('Destination') }}</label>
    <select id="{{ $formId }}_country_code" class="fc-select min-h-[44px] w-full" name="country_code" data-rule-field="country_code">
      <option value="">{{ __('All countries') }}</option>
      @foreach ($worldCountries as $countryCode => $countryLabel)
        <option value="{{ $countryCode }}" @selected(($resubmitted ? old('country_code') : $rule?->country_code) === $countryCode)>{{ $countryLabel }}</option>
      @endforeach
    </select>
  </div>

  <div class="min-w-0">
    <label for="{{ $formId }}_action" class="fc-label">{{ __('Action') }}</label>
    <select id="{{ $formId }}_action" class="fc-select min-h-[44px] w-full" name="action" data-rule-field="action">
      <option value="BLOCK" @selected((($resubmitted ? old('action') : $rule?->action) ?? 'BLOCK') === 'BLOCK')>{{ __('Block') }}</option>
      <option value="WARN_REQUIRE_DOC" @selected(($resubmitted ? old('action') : $rule?->action) === 'WARN_REQUIRE_DOC')>{{ __('Require document') }}</option>
    </select>
  </div>

  <div class="min-w-0">
    <label for="{{ $formId }}_required_doc_type" class="fc-label">{{ __('Required document') }}</label>
    <select id="{{ $formId }}_required_doc_type" class="fc-select min-h-[44px] w-full" name="required_doc_type" data-rule-field="required_doc_type">
      <option value="">{{ __('None') }}</option>
      @foreach (\App\Modules\Shared\Models\BookingCustomsDocument::TYPES as $type)
        <option value="{{ $type }}" @selected(($resubmitted ? old('required_doc_type') : $rule?->required_doc_type) === $type)>{{ __(str_replace('_', ' ', $type)) }}</option>
      @endforeach
    </select>
  </div>

  <div class="min-w-0 sm:col-span-2">
    <label for="{{ $formId }}_reason" class="fc-label">{{ __('Reason') }}</label>
    <textarea
      id="{{ $formId }}_reason"
      class="fc-textarea min-h-[84px] w-full"
      name="reason"
      data-rule-field="reason"
      required
      maxlength="2000"
    >{{ ($resubmitted ? old('reason') : $rule?->reason) }}</textarea>
  </div>

  <label class="flex items-center gap-2.5 min-h-[44px] text-sm font-medium text-slate-200 cursor-pointer">
    <input type="hidden" name="is_active" value="0">
    <input
      id="{{ $formId }}_is_active"
      type="checkbox"
      name="is_active"
      data-rule-field="is_active"
      value="1"
      @checked(($resubmitted ? old('is_active') : $rule?->is_active) ?? true)
      class="h-4 w-4 rounded accent-cyan-glow"
    >
    <span>{{ __('Active') }}</span>
  </label>

  <div class="flex flex-wrap items-center justify-end gap-2 sm:col-span-2 pt-2 border-t border-slate-400/15">
    <x-ui.button type="button" variant="secondary" size="sm" data-fc-dismiss="modal">{{ __('Cancel') }}</x-ui.button>
    <x-ui.button type="submit" variant="primary" size="sm" icon="check">{{ __('Save screening rule') }}</x-ui.button>
  </div>
</form>

@if ($isEdit)
  <form
    id="{{ $deleteFormId }}"
    method="POST"
    action="{{ $selectedId ? route('admin.customs.rules.destroy', $selectedId) : '#' }}"
    onsubmit="return confirm(@js(__('Remove this entry?')))"
    class="mt-3 pt-3 border-t border-slate-400/15 flex items-center justify-end"
  >
    @csrf
    @method('DELETE')
    <x-ui.button type="submit" variant="danger" size="sm">{{ __('Delete rule') }}</x-ui.button>
  </form>
@endif
