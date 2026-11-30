<section class="adm-panel overflow-hidden" aria-labelledby="governanceDecisionHeading">
  <header class="flex items-center gap-2.5 border-b border-slate-400/15 bg-[#09101E] px-4 py-3 sm:px-5">
    <span class="inline-flex h-7 w-7 shrink-0 items-center justify-center rounded-lg border border-sky-400/35 bg-sky-400/10 text-sky-300">
      <x-icon name="shield" :size="15" />
    </span>
    <h2 id="governanceDecisionHeading" class="font-display text-sm font-semibold tracking-tight text-[#F8FAFC] m-0">{{ __('Governance Decision') }}</h2>
  </header>

  <div class="p-4 sm:p-5">
    @if($invitation->status === 'REGISTERED')
      <x-ui.alert type="info" :title="__('Onboarding Complete')" :dismissible="false">
        {{ __('This applicant has completed Country Operator registration and activated their national desk credentials. Invitation actions are locked.') }}
      </x-ui.alert>
    @else
      @php
        $selectedCc = strtoupper((string) old('assigned_country_code', $invitation->assigned_country_code ?: ($invitation->assignedHub?->country_code ?? '')));
        $isSlotOccupied = $selectedCc !== '' && in_array($selectedCc, $occupiedCountries ?? [], true);
      @endphp
      <div class="space-y-5">
        @if($isSlotOccupied)
          <x-ui.alert type="warning" :title="__('Country Slot Occupied')" :dismissible="false">
            {{ __('Country :country already has a registered National Operator. Delete the existing operator account in User Management before approving a new applicant.', ['country' => $selectedCc]) }}
          </x-ui.alert>
        @endif

        @if(in_array($invitation->status, ['INVITATION_SENT', 'EXPIRED'], true))
          <div class="pb-5 border-b border-slate-400/15 space-y-3">
            <h3 class="font-display text-sm font-semibold text-[#F8FAFC]">{{ __('Renew Onboarding Token') }}</h3>
            <p class="text-xs text-[#94A3B8]">
              {{ __('Rotates the single-use registration token for another 7 days and resends the WhatsApp onboarding notification.') }}
            </p>
            <form method="POST" action="{{ route('admin.invitations.resend', $invitation->id) }}">
              @csrf
              <x-ui.button type="submit" variant="primary" size="md" class="w-full">
                {{ __('Renew Token & Resend WhatsApp') }}
              </x-ui.button>
            </form>
          </div>
        @else
          <div class="pb-5 border-b border-slate-400/15 space-y-4">
            <h3 class="font-display text-sm font-semibold text-[#6EE7B7]">{{ __('Approve National Operator') }}</h3>
            <form method="POST" action="{{ route('admin.invitations.approve', $invitation->id) }}" class="space-y-3">
              @csrf
              @inject('countryDirectory', 'App\Modules\Shared\Services\CountryDirectoryService')
              <x-ui.select id="assigned_country_code" name="assigned_country_code" :label="__('Operating Country')" required>
                @foreach($countryDirectory->allCountriesList() as $code => $country)
                  @php($taken = in_array(strtoupper((string) $code), $occupiedCountries ?? [], true))
                  <option value="{{ $code }}" @selected($selectedCc === strtoupper((string) $code))>
                    {{ $country }}{{ $taken ? ' ('.__('Registered').')' : '' }}
                  </option>
                @endforeach
              </x-ui.select>

              <input type="hidden" name="initialize_gateway" value="0">
              <label class="flex min-h-11 items-center gap-2 text-sm text-[#F8FAFC] cursor-pointer">
                <input type="checkbox" name="initialize_gateway" value="1" @checked(old('initialize_gateway', '1') == '1') class="size-4 shrink-0 accent-cyan-glow">
                <span>{{ __('Initialize primary gateway hub if country has none') }}</span>
              </label>

              <x-ui.button type="submit" variant="emerald" size="md" icon="check" class="w-full">
                {{ __('Approve & Send WhatsApp Invite') }}
              </x-ui.button>
            </form>
          </div>
        @endif

        @if($invitation->status !== 'REJECTED')
          <div class="space-y-3">
            <h3 class="font-display text-sm font-semibold text-[#FDA4AF]">{{ __('Reject Application') }}</h3>
            <p class="text-xs text-[#94A3B8]">
              {{ __('Marks this application as rejected and revokes any active onboarding token.') }}
            </p>
            <form
              method="POST"
              action="{{ route('admin.invitations.reject', $invitation->id) }}"
              class="space-y-3"
              onsubmit="return confirm({{ json_encode(__('Reject operator application for :name?', ['name' => $invitation->name])) }});"
            >
              @csrf
              <x-ui.input
                id="rejection_reason"
                type="textarea"
                name="rejection_reason"
                :label="__('Rejection Reason (optional)')"
                :value="old('rejection_reason', $invitation->rejection_reason)"
                rows="3"
                maxlength="500"
                :placeholder="__('Provide reason for audit trail...')"
              />
              <x-ui.button type="submit" variant="danger" size="md" icon="close" class="w-full">
                {{ __('Reject Application') }}
              </x-ui.button>
            </form>
          </div>
        @else
          <x-ui.alert type="warning" :title="__('Application Rejected')" :dismissible="false">
            {{ $invitation->rejection_reason ?: __('This operator application has been rejected.') }}
          </x-ui.alert>
        @endif
      </div>
    @endif
  </div>
</section>
