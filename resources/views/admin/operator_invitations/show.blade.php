@extends('layouts.dashboard')

@section('title', 'Review Operator Application')

@section('content')
@php
  $statusBadge = match (true) {
    $invitation->status === 'PENDING_REVIEW' => ['tone' => 'amber', 'label' => 'PENDING REVIEW'],
    $invitation->status === 'INVITATION_SENT' && $invitation->isExpired() => ['tone' => 'slate', 'label' => 'EXPIRED'],
    $invitation->status === 'INVITATION_SENT' => ['tone' => 'emerald', 'label' => 'INVITATION SENT'],
    $invitation->status === 'REGISTERED' => ['tone' => 'cyan', 'label' => 'REGISTERED'],
    $invitation->status === 'EXPIRED' => ['tone' => 'slate', 'label' => 'EXPIRED'],
    default => ['tone' => 'crimson', 'label' => $invitation->status],
  };
  $portalBaseUrl = rtrim((string) config('app.portal_urls.operator', 'http://operator.fastcargo.local:8080'), '/');
  $registrationLink = $invitation->invitation_token ? $portalBaseUrl.'/register/'.$invitation->invitation_token : null;
@endphp

<div class="space-y-5 min-w-0">
  <x-layout.page-header
    title="Operator Application Review"
    subtitle="Verify hub readiness, assign station tier, and dispatch a 7-day WhatsApp onboarding invitation."
    :badge="$statusBadge['label']"
    :badge-tone="$statusBadge['tone']"
  >
    <x-slot:breadcrumbs>
      <a href="{{ route('admin.invitations.index') }}" class="inline-flex min-h-[44px] sm:min-h-0 items-center hover:text-cyan-glow transition">Operator Applications</a>
      <span aria-hidden="true">/</span>
      <span class="text-ink-primary">{{ $invitation->name }}</span>
    </x-slot:breadcrumbs>

    <x-slot:actions>
      <x-ui.button :href="route('admin.invitations.index')" variant="secondary" size="sm">
        Back to Applications
      </x-ui.button>
    </x-slot:actions>
  </x-layout.page-header>

  @if($errors->any())
    <x-ui.alert type="danger" title="Please fix the highlighted fields">
      <ul class="list-disc pl-4 space-y-1">
        @foreach($errors->all() as $error)
          <li>{{ $error }}</li>
        @endforeach
      </ul>
    </x-ui.alert>
  @endif

  <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start min-w-0">
    <div class="lg:col-span-7 min-w-0">
      @include('admin.operator_invitations.partials.applicant-details')
    </div>
    <div class="lg:col-span-5 min-w-0">
      @include('admin.operator_invitations.partials.governance-decision')
    </div>
  </div>
</div>

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
  const scopeSelect = document.getElementById('assigned_scope_level');
  const hubSelect = document.getElementById('assigned_hub_id');
  if (!scopeSelect || !hubSelect) {
    return;
  }
  const syncHubAvailability = () => {
    const isCountry = scopeSelect.value === 'COUNTRY_OPERATOR';
    hubSelect.disabled = isCountry;
    if (isCountry) {
      hubSelect.value = '';
    }
  };
  scopeSelect.addEventListener('change', syncHubAvailability);
  syncHubAvailability();
});
</script>
@endpush
@endsection
