@extends('layouts.dashboard')

@section('title', 'Incident Escalation Dossier — ' . $incident->incident_ticket_no)

@section('content')
@php
  $statusBadge = match(true) {
    $incident->approval_status === 'APPROVED_REFUND' => ['tone' => 'cyan', 'label' => 'FULL REFUND APPROVED'],
    $incident->approval_status === 'APPROVED_PARTIAL_DEMURRAGE' => ['tone' => 'indigo', 'label' => 'DEMURRAGE & PARTIAL REFUND'],
    $incident->approval_status === 'APPROVED_BY_ADMIN' => ['tone' => 'emerald', 'label' => 'APPROVED BY ADMIN'],
    in_array($incident->approval_status, ['PENDING', 'PENDING_REVIEW'], true) => ['tone' => 'amber', 'label' => 'PENDING ADJUDICATION'],
    default => ['tone' => 'crimson', 'label' => 'REJECTED'],
  };
@endphp

<div class="space-y-5 min-w-0">
  <x-layout.page-header
    :title="'Incident Escalation: ' . $incident->incident_ticket_no"
    subtitle="Field report inspection, BAP evidence review, and executive fund/waiver adjudication."
    :badge="$statusBadge['label']"
    :badge-tone="$statusBadge['tone']"
  >
    <x-slot:breadcrumbs>
      <a href="{{ route('admin.incidents.index') }}" class="inline-flex min-h-[44px] sm:min-h-0 items-center hover:text-cyan-glow transition">Field Incident Queue</a>
      <span aria-hidden="true">/</span>
      <span class="font-mono text-ink-primary">{{ $incident->incident_ticket_no }}</span>
    </x-slot:breadcrumbs>

    <x-slot:actions>
      <x-ui.button :href="route('admin.incidents.index')" variant="secondary" size="sm">
        Back to Field Incident Queue
      </x-ui.button>
    </x-slot:actions>
  </x-layout.page-header>

  @if($errors->any())
    <x-ui.alert type="danger">{{ $errors->first() }}</x-ui.alert>
  @endif

  <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start min-w-0">
    <div class="lg:col-span-6 space-y-5 min-w-0">
      @include('admin.incident_escalations.partials.ticket-waybill')
    </div>
    <div class="lg:col-span-6 space-y-5 min-w-0">
      @include('admin.incident_escalations.partials.notes-adjudication')
    </div>
  </div>

  @if ($incident->cargoBooking)
    <x-ui.photo-gallery :photos="$incident->cargoBooking->inspectionPhotos" role="admin" />
  @endif
</div>
@endsection
