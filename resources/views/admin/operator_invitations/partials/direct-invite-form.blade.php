<x-ui.card title="Direct Operator Invitation (ON / PJH)" icon="plus" padding="p-4 sm:p-5">
  <x-slot:actions>
    <x-ui.button
      type="button"
      variant="secondary"
      size="sm"
      data-fc-toggle="collapse"
      data-fc-target="#directInviteCollapse"
      aria-expanded="{{ $errors->any() ? 'true' : 'false' }}"
      aria-controls="directInviteCollapse"
    >
      Issue New Invite
    </x-ui.button>
  </x-slot:actions>

  <div id="directInviteCollapse" class="collapse {{ $errors->any() ? 'show' : '' }}">
    <form method="POST" action="{{ route('admin.invitations.store') }}" class="grid grid-cols-1 md:grid-cols-12 gap-4">
      @csrf
      <div class="md:col-span-4">
        <x-ui.input
          id="invite_name"
          name="name"
          label="Full Name"
          :value="old('name')"
          placeholder="e.g. Kenji Takahashi"
          required
        />
      </div>

      <div class="md:col-span-4">
        <x-ui.input
          id="invite_email"
          type="email"
          name="email"
          label="Work Email"
          :value="old('email')"
          placeholder="operator@example.com"
          required
        />
      </div>

      <div class="md:col-span-4">
        <x-ui.input
          id="invite_phone"
          name="phone"
          label="WhatsApp Number"
          :value="old('phone')"
          placeholder="+6281234567890"
          required
        />
      </div>

      <div class="md:col-span-3">
        <x-ui.select
          id="invite_scope_level"
          name="assigned_scope_level"
          label="Scope Level"
          data-scope-toggle="invite_hub_id"
        >
          <option value="COUNTRY_OPERATOR" @selected(old('assigned_scope_level') === 'COUNTRY_OPERATOR')>Country Operator (ON)</option>
          <option value="HUB_OPERATOR" @selected(old('assigned_scope_level', 'HUB_OPERATOR') === 'HUB_OPERATOR')>Hub Officer (PJH)</option>
        </x-ui.select>
      </div>

      <div class="md:col-span-2">
        <x-ui.select id="invite_country_code" name="assigned_country_code" label="Country" required>
          @foreach (app(\App\Modules\Shared\Services\CountryDirectoryService::class)->allCountriesList() as $code => $country)
            <option value="{{ $code }}" @selected(old('assigned_country_code', 'ID') === $code)>{{ $country }}</option>
          @endforeach
        </x-ui.select>
      </div>

      <div class="md:col-span-4">
        <x-ui.select
          id="invite_hub_id"
          name="assigned_hub_id"
          label="Assigned Hub (PJH Only)"
        >
          <option value="">Not applicable for Country Operator (ON)</option>
          @foreach($hubs as $hub)
            <option value="{{ $hub->id }}" @selected(old('assigned_hub_id') === $hub->id)>
              {{ app(\App\Modules\Shared\Services\CountryDirectoryService::class)->countryName($hub->country_code) }} · {{ $hub->id }} — {{ $hub->name }}
            </option>
          @endforeach
        </x-ui.select>
      </div>

      <div class="md:col-span-3">
        <x-ui.select
          id="invite_role_tier"
          name="assigned_role_tier"
          label="Role Tier"
        >
          <option value="OPERATOR_INTERNATIONAL" @selected(old('assigned_role_tier', 'OPERATOR_INTERNATIONAL') === 'OPERATOR_INTERNATIONAL')>OPERATOR_INTERNATIONAL</option>
          <option value="OPERATOR_DOMESTIC" @selected(old('assigned_role_tier') === 'OPERATOR_DOMESTIC')>OPERATOR_DOMESTIC</option>
        </x-ui.select>
      </div>

      <div class="md:col-span-12 flex justify-end">
        <x-ui.button type="submit" variant="primary" size="md" icon="send">
          Create &amp; Dispatch WhatsApp Invitation
        </x-ui.button>
      </div>
    </form>
  </div>
</x-ui.card>
