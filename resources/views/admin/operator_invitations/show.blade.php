@extends('layouts.dashboard')

@section('title', __('Review Operator Application'))

@section('content')
@php
  $statusBadge = match (true) {
    $invitation->status === 'PENDING_REVIEW' => ['tone' => 'amber', 'label' => __('PENDING REVIEW')],
    $invitation->status === 'INVITATION_SENT' && $invitation->isExpired() => ['tone' => 'slate', 'label' => __('EXPIRED')],
    $invitation->status === 'INVITATION_SENT' => ['tone' => 'emerald', 'label' => __('INVITATION SENT')],
    $invitation->status === 'REGISTERED' => ['tone' => 'cyan', 'label' => __('REGISTERED')],
    $invitation->status === 'EXPIRED' => ['tone' => 'slate', 'label' => __('EXPIRED')],
    default => ['tone' => 'crimson', 'label' => __(str_replace('_', ' ', (string) $invitation->status))],
  };
  $portalBaseUrl = rtrim((string) config('app.portal_urls.operator', 'http://operator.fastcargo.local:8080'), '/');
  $registrationLink = $invitation->invitation_token ? $portalBaseUrl.'/register/'.$invitation->invitation_token : null;
@endphp

<div class="w-full min-w-0 space-y-4">
  <header class="adm-panel px-4 py-3 sm:px-5 flex flex-wrap items-center justify-between gap-3 min-w-0">
    <nav aria-label="{{ __('Breadcrumb') }}" class="flex flex-wrap items-center gap-2 text-xs sm:text-sm min-w-0">
      <a
        href="{{ route('admin.invitations.index') }}"
        class="inline-flex min-h-[44px] sm:min-h-0 items-center gap-1.5 font-semibold text-cyan-glow hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow rounded"
      >
        &larr; {{ __('Operator Applications') }}
      </a>
      <span class="text-slate-500" aria-hidden="true">/</span>
      <span class="font-semibold text-[#F8FAFC] truncate">{{ $invitation->name }}</span>
      <span class="hidden sm:inline text-xs text-[#94A3B8] truncate">&middot; {{ $invitation->email }}</span>
    </nav>

    <div class="flex flex-wrap items-center gap-2 shrink-0">
      <x-ui.badge :tone="$statusBadge['tone']" size="sm" dot>{{ $statusBadge['label'] }}</x-ui.badge>
    </div>
  </header>

  @if($errors->any())
    <x-ui.alert type="danger" :title="__('Please fix the highlighted fields')">
      <ul class="list-disc pl-4 space-y-1">
        @foreach($errors->all() as $error)
          <li>{{ $error }}</li>
        @endforeach
      </ul>
    </x-ui.alert>
  @endif

  <div class="grid grid-cols-1 lg:grid-cols-12 gap-4 items-start min-w-0">
    <div class="lg:col-span-7 min-w-0">
      @include('admin.operator_invitations.partials.applicant-details')
    </div>
    <div class="lg:col-span-5 min-w-0">
      @include('admin.operator_invitations.partials.governance-decision')
    </div>
  </div>
</div>
@endsection
