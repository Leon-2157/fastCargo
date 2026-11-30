<section class="adm-panel overflow-hidden" aria-labelledby="applicantDetailsHeading">
  <header class="flex flex-wrap items-center justify-between gap-2.5 border-b border-slate-400/15 bg-[#09101E] px-4 py-3 sm:px-5">
    <div class="flex items-center gap-2.5 min-w-0">
      <span class="inline-flex h-7 w-7 shrink-0 items-center justify-center rounded-lg border border-sky-400/35 bg-sky-400/10 text-sky-300">
        <x-icon name="users" :size="15" />
      </span>
      <h2 id="applicantDetailsHeading" class="font-display text-sm font-semibold tracking-tight text-[#F8FAFC] m-0">{{ __('Applicant Details') }}</h2>
    </div>
    <x-ui.badge :tone="$statusBadge['tone']" size="sm" dot>{{ $statusBadge['label'] }}</x-ui.badge>
  </header>

  <div class="p-4 sm:p-5">
    <dl class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-sm">
      <div class="adm-panel-elevated p-3 min-w-0">
        <dt class="text-xs text-[#94A3B8]">{{ __('Applicant Name') }}</dt>
        <dd class="mt-0.5 font-semibold text-[#F8FAFC] break-words">{{ $invitation->name }}</dd>
      </div>

      <div class="adm-panel-elevated p-3 min-w-0">
        <dt class="text-xs text-[#94A3B8]">{{ __('Work Email') }}</dt>
        <dd class="mt-0.5 font-medium text-[#F8FAFC] break-all">{{ $invitation->email }}</dd>
      </div>

      <div class="adm-panel-elevated p-3 min-w-0">
        <dt class="text-xs text-[#94A3B8]">{{ __('WhatsApp Number') }}</dt>
        <dd class="mt-0.5 font-mono text-xs text-[#F8FAFC] tabular-nums break-all">{{ $invitation->phone }}</dd>
      </div>

      <div class="adm-panel-elevated p-3 min-w-0">
        <dt class="text-xs text-[#94A3B8]">{{ __('Proposed Hub / Station') }}</dt>
        <dd class="mt-0.5 text-[#F8FAFC] break-words">{{ $invitation->hub_name ?: '-' }}</dd>
      </div>

      <div class="adm-panel-elevated p-3 min-w-0">
        <dt class="text-xs text-[#94A3B8]">{{ __('City') }}</dt>
        <dd class="mt-0.5 text-[#F8FAFC] break-words">{{ $invitation->city ?: '-' }}</dd>
      </div>

      <div class="adm-panel-elevated p-3 min-w-0">
        <dt class="text-xs text-[#94A3B8]">{{ __('Scope & Country') }}</dt>
        <dd class="mt-1 flex flex-wrap items-center gap-1.5">
          <x-ui.badge tone="indigo" size="xs">{{ __('COUNTRY_OPERATOR (ON)') }}</x-ui.badge>
          <span class="text-xs font-medium text-[#CBD5E1]">{{ __('Country Operator') }}</span>
          <x-ui.badge tone="slate" size="xs" class="font-mono">
            {{ app(\App\Modules\Shared\Services\CountryDirectoryService::class)->countryName($invitation->assigned_country_code ?: $invitation->assignedHub?->country_code) ?: '-' }}
          </x-ui.badge>
        </dd>
      </div>

      <div class="adm-panel-elevated p-3 sm:col-span-2 min-w-0">
        <dt class="text-xs text-[#94A3B8]">{{ __('Jurisdiction Authority') }}</dt>
        <dd class="mt-0.5 text-[#CBD5E1]">
          {{ __('Full country-wide hub and corridor authority (1 National Operator per country)') }}
        </dd>
      </div>

      <div class="adm-panel-elevated p-3 min-w-0">
        <dt class="text-xs text-[#94A3B8]">{{ __('Application Source') }}</dt>
        <dd class="mt-0.5 text-xs text-[#CBD5E1]">
          {{ __('Public Landing Page') }}
        </dd>
      </div>

      <div class="adm-panel-elevated p-3 min-w-0">
        <dt class="text-xs text-[#94A3B8]">{{ __('Submitted At') }}</dt>
        <dd class="mt-0.5 font-mono text-xs text-[#CBD5E1] tabular-nums">
          {{ $invitation->created_at?->format('d M Y H:i') ?? '-' }}
        </dd>
      </div>

      <div class="adm-panel-elevated p-3 sm:col-span-2 min-w-0">
        <dt class="text-xs text-[#94A3B8]">{{ __('Last Reviewed By') }}</dt>
        <dd class="mt-0.5 text-xs text-[#F8FAFC]">{{ $invitation->invitedByAdmin?->name ?? '-' }}</dd>
      </div>
    </dl>

    @if($invitation->rejection_reason)
      <div class="mt-4">
        <x-ui.alert type="danger" :title="__('Rejection Reason')" :dismissible="false">
          {{ $invitation->rejection_reason }}
        </x-ui.alert>
      </div>
    @endif

    @if($registrationLink)
      <div class="mt-5 pt-4 border-t border-slate-400/15 space-y-2">
        <h3 class="font-display text-sm font-semibold text-[#F8FAFC]">{{ __('Active Onboarding Credential') }}</h3>
        <div class="adm-panel-elevated p-3.5 space-y-2">
          <div class="font-mono text-xs font-semibold tabular-nums {{ $invitation->isExpired() ? 'text-[#FDA4AF]' : 'text-[#6EE7B7]' }}">
            {{ $invitation->isExpired() ? __('Expired at:') : __('Expires at:') }}
            {{ $invitation->expires_at?->format('d M Y H:i') ?? __('No expiry recorded') }}
          </div>
          <x-ui.button id="onboarding-link-preview" :href="$registrationLink" variant="secondary" size="sm">
            {{ __('Open Registration Link') }}
          </x-ui.button>
        </div>
      </div>
    @endif
  </div>
</section>
