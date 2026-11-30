@extends('layouts.dashboard')

@section('title', __('Customs Governance'))
@section('admin-viewport-lock', '1')

@section('content')
@php
  $countryDirectory = app(\App\Modules\Shared\Services\CountryDirectoryService::class);
  $rulesTotal = method_exists($rules, 'total') ? $rules->total() : count($rules ?? []);
  $profilesTotal = count($profiles ?? []);
@endphp

<div class="w-full min-w-0 flex flex-col gap-3 lg:flex-1 lg:min-h-0">
  <span class="sr-only">{{ __('Customs Governance') }}</span>

  @if ($errors->any())
    <x-ui.alert type="error" :dismissible="false" class="shrink-0">{{ $errors->first() }}</x-ui.alert>
  @endif

  <div class="grid grid-cols-1 lg:grid-cols-12 gap-3 lg:flex-1 lg:min-h-0 min-w-0">
    <section class="adm-table-shell lg:col-span-6 min-h-0" aria-label="{{ __('Compliance Screening') }}">
      <header class="shrink-0 px-3.5 sm:px-4 py-2.5 border-b border-slate-400/15 bg-[#09101E] flex flex-wrap items-center justify-between gap-2 min-w-0">
        <div class="flex items-center gap-2 min-w-0">
          <x-icon name="shield" :size="16" class="text-cyan-glow shrink-0" />
          <h2 class="font-display text-sm font-semibold text-slate-100 truncate">{{ __('Compliance Screening') }}</h2>
          <x-ui.badge tone="cyan" size="xs">{{ number_format($rulesTotal) }}</x-ui.badge>
        </div>

        <x-ui.button
          type="button"
          variant="primary"
          size="sm"
          icon="plus"
          class="sm:min-h-[34px]"
          data-fc-toggle="modal"
          data-fc-target="#customsRuleCreateModal"
        >
          {{ __('Add screening rule') }}
        </x-ui.button>
      </header>

      @if($rules->isEmpty())
        <div class="flex-1 min-h-0 flex items-center justify-center p-6">
          <x-ui.empty-state icon="shield" :title="__('No screening rules configured.')" />
        </div>
      @else
        <div class="lg:flex-1 lg:min-h-0 overflow-x-auto lg:overflow-y-auto adm-thin-scroll">
          <table class="cockpit-table-card w-full text-left text-xs text-slate-300 [&_th]:px-3 [&_td]:px-3">
            <thead class="lg:sticky lg:top-0 lg:z-10">
              <tr>
                <th>{{ __('Screening Rules') }}</th>
                <th>{{ __('Mode') }}</th>
                <th>{{ __('Action') }}</th>
                <th>{{ __('Status') }}</th>
                <th class="text-right">{{ __('Actions') }}</th>
              </tr>
            </thead>
            <tbody>
              @foreach($rules as $rule)
                @php
                  $rulePayload = [
                    'hs_code_prefix' => $rule->hs_code_prefix ?? '',
                    'keyword' => $rule->keyword ?? '',
                    'transport_mode' => $rule->transport_mode ?? 'ALL',
                    'country_code' => $rule->country_code ?? '',
                    'action' => $rule->action ?? 'BLOCK',
                    'required_doc_type' => $rule->required_doc_type ?? '',
                    'reason' => $rule->reason ?? '',
                    'is_active' => (bool) $rule->is_active,
                  ];
                  $ruleHeading = $rule->keyword ?: $rule->hs_code_prefix;
                @endphp
                <tr>
                  <td data-label="{{ __('Screening Rules') }}" class="min-w-0 max-w-[220px]">
                    <span class="block sm:hidden text-[10px] font-semibold uppercase tracking-wider text-slate-400 mb-0.5">{{ __('Screening Rules') }}</span>
                    <div class="font-semibold text-slate-100 truncate">{{ $ruleHeading }}</div>
                    @if($rule->hs_code_prefix && $rule->keyword)
                      <div class="font-mono text-[11px] text-cyan-glow truncate">{{ $rule->hs_code_prefix }}</div>
                    @endif
                    <div class="text-[11px] text-slate-400 truncate">{{ $rule->reason }}</div>
                  </td>

                  <td data-label="{{ __('Mode') }}" class="whitespace-nowrap">
                    <span class="block sm:hidden text-[10px] font-semibold uppercase tracking-wider text-slate-400 mb-0.5">{{ __('Mode') }}</span>
                    <div class="flex flex-wrap items-center gap-1">
                      <x-ui.badge tone="indigo" size="xs">{{ $rule->transport_mode ? __($rule->transport_mode) : __('All modes') }}</x-ui.badge>
                      @if($rule->country_code)
                        <x-ui.badge tone="slate" size="xs">{{ $rule->country_code }}</x-ui.badge>
                      @endif
                    </div>
                  </td>

                  <td data-label="{{ __('Action') }}">
                    <span class="block sm:hidden text-[10px] font-semibold uppercase tracking-wider text-slate-400 mb-0.5">{{ __('Action') }}</span>
                    <x-ui.badge :tone="$rule->action === 'BLOCK' ? 'crimson' : 'amber'" size="xs">
                      {{ __(str_replace('_', ' ', (string) $rule->action)) }}
                    </x-ui.badge>
                    @if($rule->required_doc_type)
                      <div class="mt-0.5 font-mono text-[10px] text-slate-400">{{ __(str_replace('_', ' ', (string) $rule->required_doc_type)) }}</div>
                    @endif
                  </td>

                  <td data-label="{{ __('Status') }}">
                    <span class="block sm:hidden text-[10px] font-semibold uppercase tracking-wider text-slate-400 mb-0.5">{{ __('Status') }}</span>
                    <x-ui.badge :status="$rule->is_active ? 'active' : 'inactive'" size="xs" dot>
                      {{ $rule->is_active ? __('Active') : __('Inactive') }}
                    </x-ui.badge>
                  </td>

                  <td data-label="{{ __('Actions') }}" class="text-right">
                    <span class="block sm:hidden text-[10px] font-semibold uppercase tracking-wider text-slate-400 mb-0.5">{{ __('Actions') }}</span>
                    <x-ui.button
                      type="button"
                      variant="secondary"
                      size="sm"
                      class="sm:min-h-[34px]"
                      data-fc-toggle="modal"
                      data-fc-target="#customsRuleEditModal"
                      data-customs-rule-edit
                      data-update-url="{{ route('admin.customs.rules.update', $rule) }}"
                      data-delete-url="{{ route('admin.customs.rules.destroy', $rule) }}"
                      data-rule-label="{{ $ruleHeading }}"
                      data-rule="{{ json_encode($rulePayload) }}"
                    >
                      {{ __('Edit') }}
                    </x-ui.button>
                  </td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>

        @if($rules->hasPages())
          <footer class="shrink-0 min-w-0 px-4 py-2.5 lg:pr-[225px] border-t border-slate-400/15 bg-[#09101E]">
            <div class="min-w-0 [&_nav]:min-w-0 [&_nav>div:last-child]:flex-wrap [&_nav>div:last-child]:gap-2 [&_nav_span.inline-flex]:flex-wrap">
              {{ $rules->onEachSide(0)->links() }}
            </div>
          </footer>
        @endif
      @endif
    </section>

    <section class="adm-table-shell lg:col-span-6 min-h-0" aria-label="{{ __('World Import Tax Profiles') }}">
      <header class="shrink-0 px-3.5 sm:px-4 py-2.5 border-b border-slate-400/15 bg-[#09101E] flex flex-wrap items-center justify-between gap-2 min-w-0">
        <div class="min-w-0">
          <div class="flex items-center gap-2 min-w-0">
            <x-icon name="globe" :size="16" class="text-cyan-glow shrink-0" />
            <h2 class="font-display text-sm font-semibold text-slate-100 truncate">{{ __('World Import Tax Profiles') }}</h2>
            <x-ui.badge tone="cyan" size="xs">{{ number_format($profilesTotal) }}</x-ui.badge>
          </div>
          <p class="mt-0.5 text-[11px] text-slate-400 truncate">{{ __('These rates and thresholds are used for informational estimates.') }}</p>
        </div>

        @if($availableCountries)
          <x-ui.button
            type="button"
            variant="primary"
            size="sm"
            icon="plus"
            class="sm:min-h-[34px] shrink-0"
            data-fc-toggle="modal"
            data-fc-target="#customsProfileCreateModal"
          >
            {{ __('Add country profile') }}
          </x-ui.button>
        @endif
      </header>

      @if($profiles->isEmpty())
        <div class="flex-1 min-h-0 flex items-center justify-center p-6">
          <x-ui.empty-state icon="globe" :title="__('No import tax profiles configured.')" />
        </div>
      @else
        <div class="lg:flex-1 lg:min-h-0 overflow-x-auto lg:overflow-y-auto adm-thin-scroll">
          <table class="cockpit-table-card w-full text-left text-xs text-slate-300 [&_th]:px-3 [&_td]:px-3">
            <thead class="lg:sticky lg:top-0 lg:z-10">
              <tr>
                <th>{{ __('Country') }}</th>
                <th>{{ __('VAT / GST') }}</th>
                <th>{{ __('Standard Duty') }}</th>
                <th>{{ __('ATIGA') }}</th>
                <th>{{ __('De Minimis') }}</th>
                <th class="text-right">{{ __('Actions') }}</th>
              </tr>
            </thead>
            <tbody>
              @foreach($profiles as $profile)
                @php
                  $countryName = $countryDirectory->countryName($profile->country_code);
                  $profilePayload = [
                    'country_code' => $profile->country_code,
                    'country_label' => ($countryName ?: $profile->country_code) . ' (' . $profile->country_code . ')',
                    'vat_gst_rate_pct' => $profile->vat_gst_rate_pct ?? 0,
                    'default_duty_rate_pct' => $profile->default_duty_rate_pct ?? 0,
                    'atiga_preferential_duty_pct' => $profile->atiga_preferential_duty_pct ?? 0,
                    'de_minimis_usd' => $profile->de_minimis_usd ?? 0,
                    'notes' => $profile->notes ?? '',
                  ];
                @endphp
                <tr>
                  <td data-label="{{ __('Country') }}" class="min-w-0">
                    <span class="block sm:hidden text-[10px] font-semibold uppercase tracking-wider text-slate-400 mb-0.5">{{ __('Country') }}</span>
                    <div class="flex items-center gap-1.5 min-w-0">
                      <span class="font-mono text-[11px] font-semibold text-cyan-glow shrink-0">{{ $profile->country_code }}</span>
                      <span class="font-semibold text-slate-100 truncate">{{ $countryName ?: $profile->country_code }}</span>
                    </div>
                  </td>

                  <td data-label="{{ __('VAT / GST') }}" class="font-mono tabular-nums text-slate-100 whitespace-nowrap">
                    <span class="block sm:hidden font-sans text-[10px] font-semibold uppercase tracking-wider text-slate-400 mb-0.5">{{ __('VAT / GST') }}</span>
                    {{ number_format((float) $profile->vat_gst_rate_pct, 2) }}%
                  </td>

                  <td data-label="{{ __('Standard Duty') }}" class="font-mono tabular-nums text-slate-100 whitespace-nowrap">
                    <span class="block sm:hidden font-sans text-[10px] font-semibold uppercase tracking-wider text-slate-400 mb-0.5">{{ __('Standard Duty') }}</span>
                    {{ number_format((float) $profile->default_duty_rate_pct, 2) }}%
                  </td>

                  <td data-label="{{ __('ATIGA') }}" class="font-mono tabular-nums text-emerald-glow whitespace-nowrap">
                    <span class="block sm:hidden font-sans text-[10px] font-semibold uppercase tracking-wider text-slate-400 mb-0.5">{{ __('ATIGA') }}</span>
                    {{ number_format((float) $profile->atiga_preferential_duty_pct, 2) }}%
                  </td>

                  <td data-label="{{ __('De Minimis') }}" class="font-mono tabular-nums text-slate-200 whitespace-nowrap">
                    <span class="block sm:hidden font-sans text-[10px] font-semibold uppercase tracking-wider text-slate-400 mb-0.5">{{ __('De Minimis') }}</span>
                    USD {{ number_format((float) $profile->de_minimis_usd, 2) }}
                  </td>

                  <td data-label="{{ __('Actions') }}" class="text-right">
                    <span class="block sm:hidden text-[10px] font-semibold uppercase tracking-wider text-slate-400 mb-0.5">{{ __('Actions') }}</span>
                    <x-ui.button
                      type="button"
                      variant="secondary"
                      size="sm"
                      class="sm:min-h-[34px]"
                      data-fc-toggle="modal"
                      data-fc-target="#customsProfileEditModal"
                      data-customs-profile-edit
                      data-update-url="{{ route('admin.customs.profiles.update', $profile) }}"
                      data-delete-url="{{ route('admin.customs.profiles.destroy', $profile) }}"
                      data-profile="{{ json_encode($profilePayload) }}"
                    >
                      {{ __('Edit') }}
                    </x-ui.button>
                  </td>
                </tr>
              @endforeach
            </tbody>
          </table>
        </div>

        <footer class="shrink-0 px-4 py-2 lg:pr-[225px] border-t border-slate-400/15 bg-[#09101E] flex items-center justify-between text-[11px] font-mono text-slate-400">
          <span>{{ __('Tax Profiles') }}</span>
          <span class="tabular-nums text-slate-200">{{ number_format($profilesTotal) }}</span>
        </footer>
      @endif
    </section>
  </div>
</div>

<x-ui.modal id="customsRuleCreateModal" :data-fc-reopen="$errors->any() && old('_modal') === 'customsRuleCreateModal' ? '1' : null" :title="__('Add screening rule')" size="lg">
  @include('admin.customs.rule-form', ['rule' => null, 'isEdit' => false, 'formId' => 'customsRuleCreateForm'])
</x-ui.modal>

<x-ui.modal id="customsRuleEditModal" :data-fc-reopen="$errors->any() && old('_modal') === 'customsRuleEditModal' ? '1' : null" :title="__('Edit Screening Rule')" size="lg">
  <p id="customsRuleEditContext" class="mb-3 text-xs font-mono text-cyan-glow"></p>
  @include('admin.customs.rule-form', ['rule' => null, 'isEdit' => true, 'formId' => 'customsRuleEditForm', 'deleteFormId' => 'customsRuleDeleteForm'])
</x-ui.modal>

@if($availableCountries)
  <x-ui.modal id="customsProfileCreateModal" :data-fc-reopen="$errors->any() && old('_modal') === 'customsProfileCreateModal' ? '1' : null" :title="__('Add country profile')" size="md">
    @include('admin.customs.profile-form', ['profile' => null, 'isEdit' => false, 'formId' => 'customsProfileCreateForm'])
  </x-ui.modal>
@endif

<x-ui.modal id="customsProfileEditModal" :data-fc-reopen="$errors->any() && old('_modal') === 'customsProfileEditModal' ? '1' : null" :title="__('Edit Tax Profile')" size="md">
  @include('admin.customs.profile-form', ['profile' => null, 'isEdit' => true, 'formId' => 'customsProfileEditForm', 'deleteFormId' => 'customsProfileDeleteForm'])
</x-ui.modal>
@endsection

@push('scripts')
<script>
  (function () {
    const ruleForm = document.getElementById('customsRuleEditForm');
    const ruleDeleteForm = document.getElementById('customsRuleDeleteForm');
    const ruleContext = document.getElementById('customsRuleEditContext');

    const profileForm = document.getElementById('customsProfileEditForm');
    const profileDeleteForm = document.getElementById('customsProfileDeleteForm');
    const profileCountryLabel = document.getElementById('customsProfileEditForm_country_label');

    document.addEventListener('click', function (ev) {
      const ruleBtn = ev.target.closest('[data-customs-rule-edit]');
      if (ruleBtn && ruleForm) {
        ruleForm.setAttribute('action', ruleBtn.dataset.updateUrl || '#');
        if (ruleDeleteForm) ruleDeleteForm.setAttribute('action', ruleBtn.dataset.deleteUrl || '#');
        if (ruleContext) ruleContext.textContent = ruleBtn.dataset.ruleLabel || '';
        try {
          const data = JSON.parse(ruleBtn.dataset.rule || '{}');
          ruleForm.querySelectorAll('[data-rule-field]').forEach(function (el) {
            const key = el.getAttribute('data-rule-field');
            if (!key) return;
            if (el.type === 'checkbox') {
              el.checked = Boolean(data[key]);
            } else {
              el.value = data[key] ?? '';
            }
          });
        } catch (e) {}
        return;
      }

      const profileBtn = ev.target.closest('[data-customs-profile-edit]');
      if (profileBtn && profileForm) {
        profileForm.setAttribute('action', profileBtn.dataset.updateUrl || '#');
        if (profileDeleteForm) profileDeleteForm.setAttribute('action', profileBtn.dataset.deleteUrl || '#');
        try {
          const data = JSON.parse(profileBtn.dataset.profile || '{}');
          if (profileCountryLabel) profileCountryLabel.textContent = data.country_label || data.country_code || '-';
          profileForm.querySelectorAll('[data-profile-field]').forEach(function (el) {
            const key = el.getAttribute('data-profile-field');
            if (!key) return;
            el.value = data[key] ?? '';
          });
        } catch (e) {}
      }
    });
  })();
</script>
@endpush
