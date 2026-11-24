<x-ui.card title="Governance Decision" icon="shield">
  @if($invitation->status === 'REGISTERED')
    <x-ui.alert type="info" title="Onboarding Complete" :dismissible="false">
      This applicant has completed operator registration and activated their station credentials. Invitation actions are locked.
    </x-ui.alert>
  @else
    <div class="space-y-5">
      @if(in_array($invitation->status, ['INVITATION_SENT', 'EXPIRED'], true))
        <div class="pb-5 border-b border-border-subtle space-y-3">
          <h4 class="font-display text-sm font-semibold text-ink-primary">Renew Onboarding Token</h4>
          <p class="text-xs text-ink-muted">
            Rotates the single-use registration token for another 7 days and resends the WhatsApp onboarding notification.
          </p>
          <form method="POST" action="{{ route('admin.invitations.resend', $invitation->id) }}">
            @csrf
            <x-ui.button type="submit" variant="primary" size="md" class="w-full">
              Renew Token &amp; Resend WhatsApp
            </x-ui.button>
          </form>
        </div>
      @else
        <div class="pb-5 border-b border-border-subtle space-y-4">
          <h4 class="font-display text-sm font-semibold text-[#6EE7B7]">Approve &amp; Issue Invitation</h4>
          <form method="POST" action="{{ route('admin.invitations.approve', $invitation->id) }}" class="space-y-3">
            @csrf
            @php
              $selectedScope = old('assigned_scope_level', $invitation->assigned_scope_level ?: 'HUB_OPERATOR');
              $selectedCc = old('assigned_country_code', $invitation->assigned_country_code ?: ($invitation->assignedHub?->country_code ?? 'ID'));
              $selectedTier = old('assigned_role_tier', $invitation->status === 'PENDING_REVIEW' ? 'OPERATOR_INTERNATIONAL' : ($invitation->assigned_role_tier ?: 'OPERATOR_INTERNATIONAL'));
            @endphp

            <x-ui.select id="assigned_scope_level" name="assigned_scope_level" label="Operator Scope Level">
              <option value="HUB_OPERATOR" @selected($selectedScope === 'HUB_OPERATOR')>HUB_OPERATOR (Hub Officer / PJH)</option>
              <option value="COUNTRY_OPERATOR" @selected($selectedScope === 'COUNTRY_OPERATOR')>COUNTRY_OPERATOR (National Operator / ON)</option>
            </x-ui.select>

            @inject('countryDirectory', 'App\Modules\Shared\Services\CountryDirectoryService')
            <x-ui.select id="assigned_country_code" name="assigned_country_code" label="Country" required>
              @foreach($countryDirectory->allCountriesList() as $code => $country)
                <option value="{{ $code }}" @selected($selectedCc === $code)>{{ $country }}</option>
              @endforeach
            </x-ui.select>
            <label class="flex min-h-11 items-center gap-2 text-sm text-ink-primary">
              <input type="checkbox" name="initialize_gateway" value="1" @checked(old('initialize_gateway'))>
              Initialize gateway hub
            </label>

            <x-ui.select id="assigned_hub_id" name="assigned_hub_id" label="Assign Operational Hub (PJH Only)">
              <option value="">Select an existing hub</option>
              @foreach($hubs as $hub)
                <option value="{{ $hub->id }}" @selected(old('assigned_hub_id', $invitation->assigned_hub_id) === $hub->id)>
                  {{ $countryDirectory->formatHubLabel($hub) }} · {{ $hub->id }}
                </option>
              @endforeach
            </x-ui.select>

            <x-ui.select id="assigned_role_tier" name="assigned_role_tier" label="Operator Role Tier">
              <option value="OPERATOR_INTERNATIONAL" @selected($selectedTier === 'OPERATOR_INTERNATIONAL')>
                OPERATOR_INTERNATIONAL (Cross-Border)
              </option>
              <option value="OPERATOR_DOMESTIC" @selected($selectedTier === 'OPERATOR_DOMESTIC')>
                OPERATOR_DOMESTIC (Domestic Hub)
              </option>
            </x-ui.select>

            <x-ui.button type="submit" variant="emerald" size="md" icon="check" class="w-full">
              Approve &amp; Send WhatsApp Invite
            </x-ui.button>
          </form>
        </div>
      @endif

      <div class="space-y-3">
        <h4 class="font-display text-sm font-semibold text-[#FDA4AF]">Reject Application</h4>
        <p class="text-xs text-ink-muted">
          Marks this application as rejected and revokes any active onboarding token.
        </p>
        <form method="POST" action="{{ route('admin.invitations.reject', $invitation->id) }}" class="space-y-3">
          @csrf
          <x-ui.input
            id="rejection_reason"
            type="textarea"
            name="rejection_reason"
            label="Rejection Reason (optional)"
            :value="old('rejection_reason', $invitation->rejection_reason)"
            rows="3"
            maxlength="500"
            placeholder="Provide reason for audit trail..."
          />
          <x-ui.button type="submit" variant="danger" size="md" icon="close" class="w-full">
            Reject Application
          </x-ui.button>
        </form>
      </div>
    </div>
  @endif
</x-ui.card>
