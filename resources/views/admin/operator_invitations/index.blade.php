@extends('layouts.dashboard')

@section('title', __('National Operator Applications'))
@section('admin-viewport-lock', '1')

@section('content')
@php
  $activeStatus = request('status');
  $activeSearch = request('search');
  $isAllActive = ! $activeStatus || $activeStatus === 'ALL';
  $totalCount = (int) ($totalAll ?? array_sum($stats ?? []));
@endphp

<div class="w-full min-w-0 flex flex-col gap-3 lg:flex-1 lg:min-h-0">
  <span class="sr-only">{{ __('National Operator Applications') }}</span>

  @if($errors->any())
    <x-ui.alert type="danger" :title="__('Application Review Validation Error')" class="shrink-0">
      <ul class="list-disc pl-4 space-y-1">
        @foreach($errors->all() as $error)
          <li>{{ $error }}</li>
        @endforeach
      </ul>
    </x-ui.alert>
  @endif

  @include('admin.operator_invitations.partials.roster-table')
</div>
@endsection

@push('scripts')
<script>
  (() => {
    const searchInput = document.getElementById('invitationQueueSearch');
    const rows = document.querySelectorAll('[data-invitation-row]');
    const emptyRow = document.getElementById('invitationFilterEmptyRow');

    if (!searchInput || !rows.length) {
      return;
    }

    const applySearch = () => {
      const query = (searchInput.value || '').trim().toLowerCase();
      let visible = 0;

      rows.forEach((row) => {
        const haystack = row.getAttribute('data-invitation-search') || '';
        const show = query === '' || haystack.includes(query);
        row.hidden = !show;
        row.style.display = show ? '' : 'none';
        row.classList.toggle('hidden', !show);
        if (show) {
          visible += 1;
        }
      });

      if (emptyRow) {
        const showEmpty = visible === 0;
        emptyRow.hidden = !showEmpty;
        emptyRow.style.display = showEmpty ? '' : 'none';
        emptyRow.classList.toggle('hidden', !showEmpty);
      }
    };

    searchInput.addEventListener('input', applySearch);
  })();
</script>
@endpush
