@extends('layouts.dashboard')

@section('title', __('User Identity & Governance: :name', ['name' => $user->name]))

@section('content')
@php
  $isSelf = (string) $user->id === (string) auth('admin')->id();
  $roleTone = match($user->user_type) {
    'ADMIN_USER' => 'crimson',
    'OPERATOR_USER' => 'amber',
    default => 'slate',
  };
@endphp

<div class="w-full min-w-0 space-y-4">
  <header class="adm-panel px-4 py-3 sm:px-5 flex flex-wrap items-center justify-between gap-3 min-w-0">
    <nav aria-label="{{ __('Breadcrumb') }}" class="flex flex-wrap items-center gap-2 text-xs sm:text-sm min-w-0">
      <a
        href="{{ route('admin.users.index') }}"
        class="inline-flex min-h-[44px] sm:min-h-0 items-center gap-1.5 font-semibold text-cyan-glow hover:underline focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow rounded"
      >
        &larr; {{ __('User Directory') }}
      </a>
      <span class="text-slate-500" aria-hidden="true">/</span>
      <span class="font-semibold text-[#F8FAFC] truncate">{{ $user->name }}</span>
      <span class="hidden sm:inline text-xs text-[#94A3B8] truncate">&middot; {{ $user->email }}</span>
    </nav>

    <div class="flex flex-wrap items-center gap-2 shrink-0">
      <x-ui.badge :tone="$roleTone" size="sm">{{ __(str_replace('_', ' ', (string) $user->user_type)) }}</x-ui.badge>
      <x-ui.badge :status="$user->status" size="sm" dot>{{ __(str_replace('_', ' ', (string) $user->status)) }}</x-ui.badge>
      @if($isSelf)
        <x-ui.badge tone="cyan" size="sm">{{ __('Current Session') }}</x-ui.badge>
      @endif
    </div>
  </header>

  <div class="grid grid-cols-1 lg:grid-cols-12 gap-4 items-start min-w-0">
    <div class="lg:col-span-5 space-y-4 min-w-0">
      <section class="adm-panel overflow-hidden" aria-labelledby="userIdentityProfileHeading">
        <header class="flex items-center justify-between gap-2.5 border-b border-slate-400/15 bg-[#09101E] px-4 py-3 sm:px-5">
          <div class="flex items-center gap-2.5 min-w-0">
            <span class="inline-flex h-7 w-7 shrink-0 items-center justify-center rounded-lg border border-sky-400/35 bg-sky-400/10 text-sky-300">
              <x-icon name="users" :size="15" />
            </span>
            <h2 id="userIdentityProfileHeading" class="font-display text-sm font-semibold tracking-tight text-[#F8FAFC] m-0 truncate">{{ __('Identity Profile') }}</h2>
          </div>
          <x-ui.badge :tone="$roleTone" size="xs">{{ __(str_replace('_', ' ', (string) $user->user_type)) }}</x-ui.badge>
        </header>

        <div class="p-4 sm:p-5">
          <dl class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-sm">
            <div class="adm-panel-elevated p-3 min-w-0">
              <dt class="text-xs text-[#94A3B8]">{{ __('Full Name') }}</dt>
              <dd class="mt-0.5 flex flex-wrap items-center gap-2 font-semibold text-[#F8FAFC]">
                <span class="break-words">{{ $user->name }}</span>
                @if($isSelf)
                  <x-ui.badge tone="cyan" size="xs">{{ __('Current Session') }}</x-ui.badge>
                @endif
              </dd>
            </div>

            <div class="adm-panel-elevated p-3 min-w-0">
              <dt class="text-xs text-[#94A3B8]">{{ __('Account Status') }}</dt>
              <dd class="mt-1">
                <x-ui.badge :status="$user->status" size="xs" dot>{{ __(str_replace('_', ' ', (string) $user->status)) }}</x-ui.badge>
              </dd>
            </div>

            <div class="adm-panel-elevated p-3 sm:col-span-2 min-w-0">
              <dt class="text-xs text-[#94A3B8]">{{ __('Email Address') }}</dt>
              <dd class="mt-0.5 font-medium text-[#F8FAFC] break-all">{{ $user->email }}</dd>
            </div>

            <div class="adm-panel-elevated p-3 min-w-0">
              <dt class="text-xs text-[#94A3B8]">{{ __('Phone / WhatsApp') }}</dt>
              <dd class="mt-0.5 font-mono text-xs text-[#F8FAFC] tabular-nums break-all">{{ $user->phone ?: __('Not provided') }}</dd>
            </div>

            <div class="adm-panel-elevated p-3 min-w-0">
              <dt class="text-xs text-[#94A3B8]">{{ __('Registered On') }}</dt>
              <dd class="mt-0.5 font-mono text-xs text-[#CBD5E1] tabular-nums">
                {{ $user->created_at?->format('d M Y, H:i') ?? '-' }}
              </dd>
            </div>
          </dl>
        </div>
      </section>

      <section class="adm-panel overflow-hidden" aria-labelledby="userSecurityControlsHeading">
        <header class="flex items-center gap-2.5 border-b border-slate-400/15 bg-[#09101E] px-4 py-3 sm:px-5">
          <span class="inline-flex h-7 w-7 shrink-0 items-center justify-center rounded-lg border border-sky-400/35 bg-sky-400/10 text-sky-300">
            <x-icon name="shield" :size="15" />
          </span>
          <h2 id="userSecurityControlsHeading" class="font-display text-sm font-semibold tracking-tight text-[#F8FAFC] m-0">{{ __('Security & Access Controls') }}</h2>
        </header>

        <div class="p-4 sm:p-5 space-y-4">
          @if($isSelf)
            <x-ui.alert type="info" :dismissible="false">
              {{ __('Self-suspension and blacklisting are disabled for your own active administrator session.') }}
            </x-ui.alert>
          @else
            <div class="flex flex-wrap gap-2">
              @if($user->status === 'ACTIVE')
                <form
                  method="POST"
                  action="{{ route('admin.users.suspend', $user->id) }}"
                  onsubmit="return confirm({{ json_encode(__('Suspend account access for :email?', ['email' => $user->email])) }});"
                >
                  @csrf
                  <x-ui.button type="submit" variant="amber" size="sm">
                    {{ __('Suspend Account') }}
                  </x-ui.button>
                </form>
              @else
                <form method="POST" action="{{ route('admin.users.restore', $user->id) }}">
                  @csrf
                  <x-ui.button type="submit" variant="emerald" size="sm">
                    {{ __('Restore to Active') }}
                  </x-ui.button>
                </form>
              @endif

              @if($user->status !== 'BLACKLISTED')
                <form
                  method="POST"
                  action="{{ route('admin.users.block', $user->id) }}"
                  onsubmit="return confirm({{ json_encode(__('Permanently blacklist :email?', ['email' => $user->email])) }});"
                >
                  @csrf
                  <x-ui.button type="submit" variant="danger" size="sm">
                    {{ __('Blacklist Account') }}
                  </x-ui.button>
                </form>
              @endif
            </div>
          @endif

          @if($user->isOperator() && ! $isSelf)
            <form
              method="POST"
              action="{{ route('admin.users.destroy', $user->id) }}"
              class="space-y-2 border-t border-slate-400/15 pt-4"
              onsubmit="return confirm({{ json_encode(__('Permanently delete operator account :email? All shipment, tracking, incident, and audit history will be preserved, and country :country will immediately open for new registration.', ['email' => $user->email, 'country' => strtoupper((string) ($user->operatorProfile?->country_code ?? '-'))])) }});"
            >
              @csrf
              @method('DELETE')
              <p class="text-xs text-[#94A3B8]">
                {{ __('Permanent deletion removes only the operator account and immediately releases the country slot for new Landing Page registration. All shipment, tracking, photo, incident, and payout history remains intact.') }}
              </p>
              <x-ui.button type="submit" variant="danger" size="sm" icon="close" class="w-full whitespace-normal">
                {{ __('Delete Operator Permanently') }}
              </x-ui.button>
            </form>
          @endif

          @if($user->isRetail() || $user->isOperator())
            @if($user->isActive())
              <form method="POST" action="{{ route('admin.users.send-password-reset', $user->id) }}" class="space-y-3 border-t border-slate-400/15 pt-4">
                @csrf
                <x-ui.recovery-channel />
                <x-ui.button type="submit" variant="secondary" size="sm" icon="send" class="w-full whitespace-normal">
                  {{ __('Send Password Reset Link') }}
                </x-ui.button>
              </form>
            @else
              <div class="border-t border-slate-400/15 pt-4">
                <x-ui.alert type="info" :dismissible="false">
                  {{ __('Password reset is disabled while account is :status.', ['status' => __($user->status)]) }}
                </x-ui.alert>
              </div>
            @endif
          @endif
        </div>
      </section>
    </div>

    <div class="lg:col-span-7 space-y-4 min-w-0">
      @if($user->operatorProfile)
        <section class="adm-panel overflow-hidden" aria-labelledby="userOperatorAssignmentHeading">
          <header class="flex items-center gap-2.5 border-b border-slate-400/15 bg-[#09101E] px-4 py-3 sm:px-5">
            <span class="inline-flex h-7 w-7 shrink-0 items-center justify-center rounded-lg border border-sky-400/35 bg-sky-400/10 text-sky-300">
              <x-icon name="ship" :size="15" />
            </span>
            <h2 id="userOperatorAssignmentHeading" class="font-display text-sm font-semibold tracking-tight text-[#F8FAFC] m-0">{{ __('Country Operator Assignment') }}</h2>
          </header>

          <div class="p-4 sm:p-5">
            <dl class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-sm">
              <div class="adm-panel-elevated p-3 min-w-0">
                <dt class="text-xs text-[#94A3B8]">{{ __('Employee Badge ID') }}</dt>
                <dd class="mt-1 font-mono font-semibold text-cyan-glow tabular-nums">
                  {{ $user->operatorProfile->employee_id ?? 'N/A' }}
                </dd>
              </div>
              <div class="adm-panel-elevated p-3 min-w-0">
                <dt class="text-xs text-[#94A3B8]">{{ __('Operating Country') }}</dt>
                <dd class="mt-1 font-semibold text-[#F8FAFC]">
                  {{ app(\App\Modules\Shared\Services\CountryDirectoryService::class)->countryName($user->operatorProfile->country_code) ?: ($user->operatorProfile->country_code ?? __('Unassigned')) }}
                  @if($user->operatorProfile->country_code)
                    <span class="font-mono text-xs text-[#94A3B8]">({{ strtoupper((string) $user->operatorProfile->country_code) }})</span>
                  @endif
                </dd>
              </div>
            </dl>
          </div>
        </section>
      @endif

      <section class="adm-table-shell" aria-labelledby="userAuditLogsHeading">
        <header class="flex flex-wrap items-center justify-between gap-2.5 border-b border-slate-400/15 bg-[#09101E] px-4 py-3 sm:px-5">
          <div class="flex items-center gap-2.5 min-w-0">
            <span class="inline-flex h-7 w-7 shrink-0 items-center justify-center rounded-lg border border-sky-400/35 bg-sky-400/10 text-sky-300">
              <x-icon name="radar" :size="15" />
            </span>
            <h2 id="userAuditLogsHeading" class="font-display text-sm font-semibold tracking-tight text-[#F8FAFC] m-0 truncate">{{ __('Recent Security & Governance Logs') }}</h2>
          </div>

          <x-ui.button :href="route('admin.audit.index', ['user_id' => $user->id])" variant="ghost" size="sm" class="sm:min-h-[34px]">
            {{ __('View All') }}
          </x-ui.button>
        </header>

        @if($auditTrails->isEmpty())
          <div class="p-6">
            <x-ui.empty-state
              icon="shield"
              :title="__('No audit events recorded')"
              :description="__('No recent audit events recorded for this user.')"
            />
          </div>
        @else
          <div class="overflow-x-auto adm-thin-scroll">
            <table class="cockpit-table-card w-full text-left text-xs text-slate-300 [&_th]:px-3 [&_td]:px-3">
              <thead>
                <tr>
                  <th>{{ __('Action') }}</th>
                  <th>{{ __('Target') }}</th>
                  <th>{{ __('IP Address') }}</th>
                  <th>{{ __('Timestamp') }}</th>
                </tr>
              </thead>

              <tbody>
                @foreach($auditTrails as $log)
                  <tr>
                    <td data-label="{{ __('Action') }}">
                      <span class="block sm:hidden text-[10px] font-semibold uppercase tracking-wider text-slate-400 mb-0.5">{{ __('Action') }}</span>
                      <x-ui.badge tone="cyan" size="xs" class="font-mono">{{ $log->action }}</x-ui.badge>
                    </td>
                    <td data-label="{{ __('Target') }}" class="font-mono text-xs text-[#CBD5E1]">
                      <span class="block sm:hidden font-sans text-[10px] font-semibold uppercase tracking-wider text-slate-400 mb-0.5">{{ __('Target') }}</span>
                      {{ $log->target_type }}:{{ Str::limit((string) $log->target_id, 14) }}
                    </td>
                    <td data-label="{{ __('IP Address') }}" class="font-mono text-xs text-cyan-glow tabular-nums">
                      <span class="block sm:hidden font-sans text-[10px] font-semibold uppercase tracking-wider text-slate-400 mb-0.5">{{ __('IP Address') }}</span>
                      {{ $log->ip_address ?? '127.0.0.1' }}
                    </td>
                    <td data-label="{{ __('Timestamp') }}" class="font-mono text-xs text-[#94A3B8] tabular-nums whitespace-nowrap">
                      <span class="block sm:hidden font-sans text-[10px] font-semibold uppercase tracking-wider text-slate-400 mb-0.5">{{ __('Timestamp') }}</span>
                      {{ \Carbon\Carbon::parse($log->created_at)->format('d M Y, H:i:s') }}
                    </td>
                  </tr>
                @endforeach
              </tbody>
            </table>
          </div>
        @endif
      </section>
    </div>
  </div>
</div>
@endsection
