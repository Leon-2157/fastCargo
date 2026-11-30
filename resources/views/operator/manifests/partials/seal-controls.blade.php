@php
    $sealStatus = (string) ($manifest->seal_status ?: 'UNSEALED');
    $sealTone = match ($sealStatus) {
        'VERIFIED_MATCH' => 'emerald',
        'SEALED_INTACT' => 'indigo',
        'SEAL_TAMPER_ALERT' => 'crimson',
        default => 'amber',
    };
    $isOriginDesk = (bool) ($isOriginOperator ?? false);
    $canDepartManifest = (bool) ($canDepart ?? false);
    $canArriveManifest = (bool) ($canArrive ?? false);
@endphp

<section class="rounded-2xl bg-[#0B0D10] border border-white/[0.07] p-5 space-y-4 min-w-0" aria-label="{{ __('Container & Bolt Seal') }}">
    <header class="flex flex-wrap items-center justify-between gap-2 border-b border-white/[0.07] pb-3.5 min-w-0">
        <div class="flex items-center gap-2.5 min-w-0">
            <span class="inline-flex h-8 w-8 shrink-0 items-center justify-center rounded-xl border border-[#1A73FF]/35 bg-[#1A73FF]/12 text-[#60A5FA]">
                <x-icon name="shield" :size="16" />
            </span>
            <h2 class="font-display text-sm sm:text-base font-semibold text-[#F3F4F6]">
                {{ __('Container & Bolt Seal') }}
            </h2>
        </div>

        <x-ui.badge :tone="$sealTone" size="sm" dot>
            {{ __(str_replace('_', ' ', (string) $sealStatus)) }}
        </x-ui.badge>
    </header>

    <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5 text-xs min-w-0">
        <div class="rounded-xl bg-[#13161B] border border-white/[0.08] px-3 py-2.5 min-w-0">
            <div class="text-[11px] font-medium text-[#A1A7B3]">{{ __('ISO Container') }}</div>
            <div class="mt-0.5 font-mono tabular-nums font-semibold text-[#F3F4F6] truncate">
                {{ $manifest->iso_container_number ?: '-' }}
            </div>
        </div>
        <div class="rounded-xl bg-[#13161B] border border-white/[0.08] px-3 py-2.5 min-w-0">
            <div class="text-[11px] font-medium text-[#A1A7B3]">{{ __('Origin Seal') }}</div>
            <div class="mt-0.5 font-mono tabular-nums font-semibold text-[#F3F4F6] truncate">
                {{ $manifest->origin_seal_number ?: '-' }}
            </div>
        </div>
        <div class="rounded-xl bg-[#13161B] border border-white/[0.08] px-3 py-2.5 min-w-0">
            <div class="text-[11px] font-medium text-[#A1A7B3]">{{ __('Arrival Seal') }}</div>
            <div class="mt-0.5 font-mono tabular-nums font-semibold text-[#F3F4F6] truncate">
                {{ $manifest->arrival_seal_number ?: '-' }}
            </div>
        </div>
    </div>

    @if (in_array($manifest->status, \App\Modules\Shared\Models\OpsManifest::LOADING_STATUSES, true))
        @if ($isOriginDesk)
            <form method="POST" action="{{ route('operator.manifests.seal', $manifest) }}" class="space-y-3.5 pt-1 min-w-0">
                @csrf
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 min-w-0">
                    <x-ui.input
                        name="iso_container_number"
                        :label="__('ISO container number')"
                        placeholder="ABCD1234567"
                        pattern="[A-Za-z]{4}[0-9]{7}"
                        oninput="this.value = this.value.toUpperCase()"
                        :required="$requiresIsoContainer"
                        :value="old('iso_container_number')"
                        :error="$errors->first('iso_container_number')"
                        class="bg-[#13161B] font-mono uppercase tabular-nums"
                    />
                    <x-ui.input
                        name="origin_seal_number"
                        :label="__('Origin bolt seal')"
                        maxlength="48"
                        required
                        :value="old('origin_seal_number')"
                        :error="$errors->first('origin_seal_number')"
                        class="bg-[#13161B] font-mono tabular-nums"
                    />
                </div>

                <button
                    type="submit"
                    class="w-full min-h-[44px] inline-flex items-center justify-center gap-2 rounded-full bg-[#EF4444]/16 border border-[#EF4444]/45 hover:bg-[#EF4444] hover:border-[#EF4444] px-5 py-2 text-xs font-semibold text-[#FCA5A5] hover:text-white transition cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#EF4444]"
                >
                    <x-icon name="shield" :size="15" />
                    <span>{{ __('Lock & Seal Manifest') }}</span>
                </button>
            </form>
        @else
            <div class="rounded-xl bg-[#13161B] border border-white/[0.08] px-3.5 py-2.5 text-xs text-[#A1A7B3]">
                {{ __('Manifest is currently being prepared at the origin country hub. Sealing and departure are controlled by the origin desk.') }}
            </div>
        @endif
    @elseif ($canDepartManifest)
        <form method="POST" action="{{ route('operator.manifests.depart', $manifest) }}" class="space-y-3 pt-1 min-w-0" onsubmit="return confirm({{ json_encode(__('Depart this manifest and dispatch all consolidated legs now?')) }});">
            @csrf
            <div class="rounded-xl bg-[#1A73FF]/10 border border-[#1A73FF]/30 px-3.5 py-2.5 text-xs text-[#93C5FD]">
                {{ __('Manifest is locked and sealed intact. Confirm departure to dispatch all consolidated legs and start live corridor telemetry.') }}
            </div>
            <button
                type="submit"
                class="w-full min-h-[44px] inline-flex items-center justify-center gap-2 rounded-full bg-[#1A73FF] hover:bg-[#1461DB] px-5 py-2 text-xs font-semibold text-white shadow-[0_4px_14px_-4px_rgba(26,115,255,0.55)] transition cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#1A73FF]"
            >
                <x-icon name="ship" :size="15" />
                <span>{{ __('Depart Manifest & Dispatch Legs') }}</span>
            </button>
        </form>
    @elseif ($canArriveManifest)
        <form method="POST" action="{{ route('operator.manifests.arrive', $manifest) }}" class="space-y-3 pt-1 min-w-0" onsubmit="return confirm({{ json_encode(__('Confirm this manifest has arrived at destination hub?')) }});">
            @csrf
            <div class="rounded-xl bg-[#06B6D4]/10 border border-[#06B6D4]/30 px-3.5 py-2.5 text-xs text-[#67E8F9]">
                {{ __('Manifest is currently in transit. Confirm hub arrival to unlock arrival bolt seal inspection.') }}
            </div>
            <button
                type="submit"
                class="w-full min-h-[44px] inline-flex items-center justify-center gap-2 rounded-full bg-[#06B6D4] hover:bg-[#0891B2] px-5 py-2 text-xs font-bold text-[#041921] transition cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#06B6D4]"
            >
                <x-icon name="check" :size="15" />
                <span>{{ __('Confirm Manifest Arrival') }}</span>
            </button>
        </form>
    @elseif ($canVerifyArrivalSeal && $manifest->seal_status === 'SEALED_INTACT' && in_array($manifest->status, ['ARRIVED', 'UNLOADED'], true))
        <form method="POST" action="{{ route('operator.manifests.arrival-seal', $manifest) }}" class="space-y-3.5 pt-1 min-w-0">
            @csrf
            <x-ui.input
                name="arrival_seal_number"
                :label="__('Arrival seal number')"
                maxlength="48"
                required
                :value="old('arrival_seal_number')"
                :error="$errors->first('arrival_seal_number')"
                class="bg-[#13161B] font-mono tabular-nums"
            />

            <label class="flex min-h-[44px] items-center gap-2.5 rounded-xl bg-[#13161B] border border-white/[0.08] px-3.5 py-2 text-xs font-medium text-[#F3F4F6] cursor-pointer hover:border-white/[0.18] transition">
                <input
                    type="checkbox"
                    name="seal_damaged"
                    value="1"
                    @checked(old('seal_damaged'))
                    class="h-4 w-4 rounded border-white/25 bg-[#0B0D10] text-[#EF4444] focus:ring-[#1A73FF]"
                >
                <span>{{ __('Seal shows damage') }}</span>
            </label>

            <button
                type="submit"
                class="w-full min-h-[44px] inline-flex items-center justify-center gap-2 rounded-full bg-[#22C55E] hover:bg-[#34D399] px-5 py-2 text-xs font-bold text-[#041E0F] transition cursor-pointer focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#22C55E]"
            >
                <x-icon name="shield" :size="15" />
                <span>{{ __('Verify Arrival Seal') }}</span>
            </button>
        </form>
    @elseif ($manifest->seal_status === 'VERIFIED_MATCH')
        <div class="rounded-xl bg-[#22C55E]/10 border border-[#22C55E]/30 px-3.5 py-2.5 text-xs text-[#4ADE80]">
            {{ __('Arrival bolt seal matches origin seal. Container integrity verified.') }}
        </div>
    @elseif ($manifest->seal_status === 'SEAL_TAMPER_ALERT')
        <div class="rounded-xl bg-[#EF4444]/12 border border-[#EF4444]/35 px-3.5 py-2.5 text-xs text-[#FCA5A5]">
            {{ __('Seal discrepancy detected on arrival. Affected consignments are on CLAIM_HOLD, escrow frozen, and security incident logged.') }}
        </div>
    @elseif ($manifest->status === 'LOCKED_SEALED')
        <div class="rounded-xl bg-[#13161B] border border-white/[0.08] px-3.5 py-2.5 text-xs text-[#A1A7B3]">
            {{ __('Security seal is locked intact. Waiting for origin desk departure.') }}
        </div>
    @else
        <div class="rounded-xl bg-[#13161B] border border-white/[0.08] px-3.5 py-2.5 text-xs text-[#A1A7B3]">
            {{ __('Security seal is locked intact. Arrival verification unlocks at destination port upon arrival.') }}
        </div>
    @endif
</section>
