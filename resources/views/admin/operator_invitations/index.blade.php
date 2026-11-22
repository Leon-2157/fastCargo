@extends('layouts.dashboard')

@section('title', 'Operator Applications & Invitations')

@section('content')
@php
  $activeStatus = request('status');
  $isAllActive = !$activeStatus || $activeStatus === 'ALL';
@endphp

<div class="space-y-5 min-w-0">
  <x-layout.page-header
    title="Operator Network Applications"
    subtitle="Review inbound station operator applications from the public portal and issue registration tokens."
    :badge="$invitations->total() . ' Submissions'"
    badge-tone="cyan"
  />

  <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 sm:gap-4">
    <x-ui.kpi
      label="Total Submissions"
      :value="$invitations->total()"
      icon="users"
      tone="cyan"
      :href="route('admin.invitations.index')"
      class="{{ $isAllActive ? 'ring-1 ring-cyan-glow/60 border-cyan-glow/50 bg-surface-2/85' : '' }}"
    />
    <x-ui.kpi
      label="Pending Compliance Review"
      :value="$stats['pending']"
      icon="alert"
      tone="amber"
      :href="route('admin.invitations.index', ['status' => 'PENDING_REVIEW'])"
      class="{{ $activeStatus === 'PENDING_REVIEW' ? 'ring-1 ring-amber-glow/60 border-amber-glow/50 bg-surface-2/85' : '' }}"
    />
    <x-ui.kpi
      label="Invitation Sent"
      :value="$stats['invited']"
      icon="send"
      tone="emerald"
      :href="route('admin.invitations.index', ['status' => 'INVITATION_SENT'])"
      class="{{ $activeStatus === 'INVITATION_SENT' ? 'ring-1 ring-emerald-glow/60 border-emerald-glow/50 bg-surface-2/85' : '' }}"
    />
    <x-ui.kpi
      label="Rejected"
      :value="$stats['rejected']"
      icon="close"
      tone="crimson"
      :href="route('admin.invitations.index', ['status' => 'REJECTED'])"
      class="{{ $activeStatus === 'REJECTED' ? 'ring-1 ring-crimson-glow/60 border-crimson-glow/50 bg-surface-2/85' : '' }}"
    />
  </div>

  @if($errors->any())
    <x-ui.alert type="danger" title="Direct Invitation Validation Error">
      <ul class="list-disc pl-4 space-y-1">
        @foreach($errors->all() as $error)
          <li>{{ $error }}</li>
        @endforeach
      </ul>
    </x-ui.alert>
  @endif

  @include('admin.operator_invitations.partials.direct-invite-form')
  @include('admin.operator_invitations.partials.roster-table')
</div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
  const scopeSelect = document.getElementById('invite_scope_level');
  const hubSelect = document.getElementById('invite_hub_id');
  if (!scopeSelect || !hubSelect) {
    return;
  }

  function syncScopeFields() {
    const isCountry = scopeSelect.value === 'COUNTRY_OPERATOR';
    if (isCountry) {
      hubSelect.value = '';
      hubSelect.disabled = true;
      hubSelect.required = false;
    } else {
      hubSelect.disabled = false;
      hubSelect.required = true;
    }
  }

  scopeSelect.addEventListener('change', syncScopeFields);
  syncScopeFields();
});
</script>
@endpush
