@extends('layouts.dashboard')

@section('title', __($title))
@section('admin-viewport-lock', '1')

@section('content')
@php
  $recordsTotal = method_exists($records, 'total') ? $records->total() : count($records ?? []);
@endphp

<div class="w-full min-w-0 flex flex-col gap-3 lg:flex-1 lg:min-h-0">
  <span class="sr-only">{{ __($title) }}</span>

  @if ($errors->any())
    <x-ui.alert type="error" :dismissible="false" class="shrink-0">{{ $errors->first() }}</x-ui.alert>
  @endif

  <section class="adm-table-shell lg:flex-1 lg:min-h-0" aria-label="{{ __($title) }}">
    <header class="shrink-0 px-3.5 sm:px-4 py-2.5 border-b border-slate-400/15 bg-[#09101E] flex flex-wrap items-center justify-between gap-2.5 min-w-0">
      <nav aria-label="{{ __('Customer governance') }}" class="flex flex-wrap items-center gap-1.5 min-w-0">
        @foreach (\App\Modules\Admin\Controllers\CustomerGovernanceController::CATALOGS as $key => [$label, $model])
          <a
            href="{{ route('admin.governance.index', $key) }}"
            class="adm-tab-pill min-h-[44px] sm:min-h-[36px] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow {{ $catalog === $key ? 'is-active' : '' }}"
            @if ($catalog === $key) aria-current="page" @endif
          >
            <span>{{ __($label) }}</span>
            @if ($catalog === $key)
              <span class="inline-flex items-center justify-center rounded-full bg-cyan-glow/20 px-1.5 py-0.5 font-mono text-[11px] tabular-nums leading-none text-[#F8FAFC]">
                {{ number_format($recordsTotal) }}
              </span>
            @endif
          </a>
        @endforeach
      </nav>

      <x-ui.button
        type="button"
        variant="primary"
        size="sm"
        icon="plus"
        class="sm:min-h-[36px] shrink-0"
        data-fc-toggle="modal"
        data-fc-target="#governanceCreateModal"
      >
        {{ __('Add entry') }}
      </x-ui.button>
    </header>

    @if ($records->isEmpty())
      <div class="flex-1 min-h-0 flex items-center justify-center p-6">
        <x-ui.empty-state icon="clipboard" :title="__('No entries found.')" />
      </div>
    @else
      <div class="lg:flex-1 lg:min-h-0 overflow-x-auto lg:overflow-y-auto adm-thin-scroll">
        <table class="cockpit-table-card w-full text-left text-xs text-slate-300 [&_th]:px-3 [&_td]:px-3">
          <thead class="lg:sticky lg:top-0 lg:z-10">
            <tr>
              <th>{{ __('Title / Code') }}</th>
              <th>{{ __('Details') }}</th>
              <th>{{ __('Status') }}</th>
              <th class="text-right">{{ __('Actions') }}</th>
            </tr>
          </thead>
          <tbody>
            @foreach ($records as $record)
              @php
                $recordPayload = [];
                foreach ($fields as $fieldName => [$fieldLabel, $fieldType]) {
                    $raw = $record->{$fieldName};
                    if ($raw instanceof \DateTimeInterface) {
                        $recordPayload[$fieldName] = app(\App\Modules\Shared\Services\UserTimezoneService::class)->formatForLocalInput($raw);
                    } elseif ($fieldType === 'checkbox') {
                        $recordPayload[$fieldName] = (bool) $raw;
                    } else {
                        $recordPayload[$fieldName] = $raw ?? '';
                    }
                }
                $recordLabel = $record->title ?? $record->code;
              @endphp
              <tr>
                <td data-label="{{ __('Title / Code') }}" class="min-w-0 max-w-[360px]">
                  <span class="block sm:hidden text-[10px] font-semibold uppercase tracking-wider text-slate-400 mb-0.5">{{ __('Title / Code') }}</span>
                  @if ($catalog === 'promos')
                    <div class="font-mono text-xs font-semibold text-cyan-glow">{{ $record->code }}</div>
                    <div class="text-[11px] font-mono tabular-nums text-slate-300">
                      {{ $record->discount_type === 'PERCENT' ? $record->discount_value . '%' : 'IDR ' . number_format((float) $record->discount_value, 0, ',', '.') }}
                      @if ((float) ($record->min_order_idr ?? 0) > 0)
                        · {{ __('Minimum order (IDR)') }} {{ number_format((float) $record->min_order_idr, 0, ',', '.') }}
                      @endif
                    </div>
                  @elseif ($catalog === 'articles')
                    <div class="font-semibold text-slate-100 truncate">{{ $record->title }}</div>
                    <div class="font-mono text-[11px] text-cyan-glow truncate">{{ $record->slug }}</div>
                  @else
                    <div class="font-semibold text-slate-100 truncate">{{ $record->title }}</div>
                    <div class="text-[11px] text-slate-400 truncate">{{ $record->message }}</div>
                  @endif
                </td>

                <td data-label="{{ __('Details') }}">
                  <span class="block sm:hidden text-[10px] font-semibold uppercase tracking-wider text-slate-400 mb-0.5">{{ __('Details') }}</span>
                  @if ($catalog === 'promos')
                    <div class="flex flex-wrap items-center gap-1.5">
                      <x-ui.badge tone="cyan" size="xs" class="font-mono tabular-nums">
                        {{ __(':count used', ['count' => $record->used_count]) }}
                      </x-ui.badge>
                      <x-ui.badge tone="indigo" size="xs">
                        {{ $record->service_tier ? __(\Illuminate\Support\Str::headline(strtolower($record->service_tier))) : __('All') }}
                      </x-ui.badge>
                    </div>
                  @elseif ($catalog === 'articles')
                    <div class="flex flex-wrap items-center gap-1.5">
                      <x-ui.badge tone="indigo" size="xs">{{ __(\Illuminate\Support\Str::headline(strtolower($record->category))) }}</x-ui.badge>
                      <x-ui.badge tone="slate" size="xs">{{ $record->locale === 'id' ? __('Indonesian') : __('English') }}</x-ui.badge>
                    </div>
                  @else
                    @php
                      $sevTone = match ($record->severity) {
                          'CRITICAL' => 'crimson',
                          'WARNING' => 'amber',
                          default => 'cyan',
                      };
                    @endphp
                    <div class="flex flex-wrap items-center gap-1.5">
                      <x-ui.badge :tone="$sevTone" size="xs">{{ __(\Illuminate\Support\Str::headline(strtolower($record->severity))) }}</x-ui.badge>
                      <x-ui.badge tone="indigo" size="xs">{{ __(\Illuminate\Support\Str::headline(strtolower($record->target_audience))) }}</x-ui.badge>
                    </div>
                  @endif
                </td>

                <td data-label="{{ __('Status') }}">
                  <span class="block sm:hidden text-[10px] font-semibold uppercase tracking-wider text-slate-400 mb-0.5">{{ __('Status') }}</span>
                  @if ($catalog === 'articles')
                    <x-ui.badge :status="$record->is_published ? 'active' : 'inactive'" size="xs" dot>
                      {{ $record->is_published ? __('Published') : __('Draft') }}
                    </x-ui.badge>
                  @else
                    <x-ui.badge :status="$record->is_active ? 'active' : 'inactive'" size="xs" dot>
                      {{ $record->is_active ? __('Active') : __('Inactive') }}
                    </x-ui.badge>
                  @endif
                </td>

                <td data-label="{{ __('Actions') }}" class="text-right">
                  <span class="block sm:hidden text-[10px] font-semibold uppercase tracking-wider text-slate-400 mb-0.5">{{ __('Actions') }}</span>
                  <x-ui.button
                    type="button"
                    variant="secondary"
                    size="sm"
                    class="sm:min-h-[34px]"
                    data-fc-toggle="modal"
                    data-fc-target="#governanceEditModal"
                    data-gov-edit
                    data-update-url="{{ route('admin.governance.update', [$catalog, $record]) }}"
                    data-delete-url="{{ route('admin.governance.destroy', [$catalog, $record]) }}"
                    data-record-label="{{ $recordLabel }}"
                    data-record="{{ json_encode($recordPayload) }}"
                  >
                    {{ __('Edit') }}
                  </x-ui.button>
                </td>
              </tr>
            @endforeach
          </tbody>
        </table>
      </div>

      @if ($records->hasPages())
        <footer class="shrink-0 px-4 py-2.5 lg:pr-[225px] border-t border-slate-400/15 bg-[#09101E]">
          {{ $records->links() }}
        </footer>
      @endif
    @endif
  </section>
</div>

<x-ui.modal id="governanceCreateModal" :data-fc-reopen="$errors->any() && old('_modal') === 'governanceCreateModal' ? '1' : null" :title="__('Add Entry')" size="lg">
  @include('admin.governance.form', ['record' => null, 'isEdit' => false, 'formId' => 'governanceCreateForm'])
</x-ui.modal>

<x-ui.modal id="governanceEditModal" :data-fc-reopen="$errors->any() && old('_modal') === 'governanceEditModal' ? '1' : null" :title="__('Edit Entry')" size="lg">
  <p id="governanceEditContext" class="mb-3 text-xs font-mono text-cyan-glow"></p>
  @include('admin.governance.form', ['record' => null, 'isEdit' => true, 'formId' => 'governanceEditForm', 'deleteFormId' => 'governanceDeleteForm'])
</x-ui.modal>
@endsection

@push('scripts')
<script>
  (function () {
    const editForm = document.getElementById('governanceEditForm');
    const deleteForm = document.getElementById('governanceDeleteForm');
    const editContext = document.getElementById('governanceEditContext');

    document.addEventListener('click', function (ev) {
      const btn = ev.target.closest('[data-gov-edit]');
      if (!btn || !editForm) return;
      editForm.setAttribute('action', btn.dataset.updateUrl || '#');
      if (deleteForm) deleteForm.setAttribute('action', btn.dataset.deleteUrl || '#');
      if (editContext) editContext.textContent = btn.dataset.recordLabel || '';
      try {
        const data = JSON.parse(btn.dataset.record || '{}');
        editForm.querySelectorAll('[data-gov-field]').forEach(function (el) {
          const key = el.getAttribute('data-gov-field');
          if (!key) return;
          if (el.type === 'checkbox') {
            el.checked = Boolean(data[key]);
          } else {
            el.value = data[key] ?? '';
          }
        });
      } catch (e) {}
    });
  })();
</script>
@endpush
