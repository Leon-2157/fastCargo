<x-ui.card
  id="propose-pjh-panel"
  title="Propose PJH Officer for {{ app(\App\Modules\Shared\Services\CountryDirectoryService::class)->countryName($countryCode) }} Hub"
  subtitle="Nominated Hub Officers enter the Admin queue as PENDING REVIEW."
  icon="users"
  class="bg-surface-1/90 backdrop-blur-xl"
>
  <form method="POST" action="{{ route('operator.country.pjh.propose') }}" class="space-y-3.5">
    @csrf

    <div>
      <label for="pjh_name" class="fc-label">Candidate Full Name <span class="text-crimson-glow">*</span></label>
      <input
        id="pjh_name"
        type="text"
        name="name"
        class="fc-input min-h-[44px] text-xs"
        value="{{ old('name') }}"
        required
        placeholder="e.g. Andi Pratama"
      >
    </div>

    <div>
      <label for="pjh_email" class="fc-label">Work Email <span class="text-crimson-glow">*</span></label>
      <input
        id="pjh_email"
        type="email"
        name="email"
        class="fc-input min-h-[44px] text-xs"
        value="{{ old('email') }}"
        required
        placeholder="officer@example.com"
      >
    </div>

    <div>
      <label for="pjh_phone" class="fc-label">WhatsApp Phone <span class="text-crimson-glow">*</span></label>
      <input
        id="pjh_phone"
        type="text"
        name="phone"
        class="fc-input min-h-[44px] font-mono text-xs"
        value="{{ old('phone') }}"
        required
        placeholder="+6281234567890"
      >
    </div>

    <div>
      <label for="pjh_hub_id" class="fc-label">Target Hub in {{ app(\App\Modules\Shared\Services\CountryDirectoryService::class)->countryName($countryCode) }} <span class="text-crimson-glow">*</span></label>
      <select id="pjh_hub_id" name="assigned_hub_id" class="fc-select min-h-[44px] text-xs" required>
        <option value="">Select Hub...</option>
        @foreach($hubs as $hub)
          <option value="{{ $hub->id }}" @selected(old('assigned_hub_id') === $hub->id)>
            [{{ $hub->id }}] {{ $hub->name }} ({{ $hub->city }})
          </option>
        @endforeach
      </select>
    </div>

    <div>
      <label for="pjh_role_tier" class="fc-label">Role Tier</label>
      <select id="pjh_role_tier" name="assigned_role_tier" class="fc-select min-h-[44px] text-xs">
        <option value="OPERATOR_DOMESTIC" @selected(old('assigned_role_tier') === 'OPERATOR_DOMESTIC')>OPERATOR_DOMESTIC</option>
        <option value="OPERATOR_INTERNATIONAL" @selected(old('assigned_role_tier') === 'OPERATOR_INTERNATIONAL')>OPERATOR_INTERNATIONAL</option>
      </select>
    </div>

    <div class="pt-1">
      <x-ui.button type="submit" variant="emerald" size="md" icon="check" class="w-full">
        Propose PJH to Admin
      </x-ui.button>
    </div>
  </form>

  @if($proposedPjhs->isNotEmpty())
    <div class="mt-5 pt-4 border-t border-border-subtle space-y-2.5">
      <h3 class="font-display text-xs font-semibold uppercase tracking-wider text-ink-secondary">
        Recent PJH Nominations
      </h3>
      <div class="space-y-2">
        @foreach($proposedPjhs->take(5) as $nom)
          <div class="fc-surface-elevated p-3 flex items-center justify-between gap-2 text-xs">
            <div class="min-w-0">
              <div class="font-semibold text-ink-primary truncate">{{ $nom->name }}</div>
              <div class="text-ink-muted truncate font-mono">
                {{ $nom->assignedHub?->id ?? $nom->hub_name }} &middot; {{ $nom->email }}
              </div>
            </div>
            <x-ui.badge :status="$nom->status" size="xs">{{ $nom->status }}</x-ui.badge>
          </div>
        @endforeach
      </div>
    </div>
  @endif
</x-ui.card>
