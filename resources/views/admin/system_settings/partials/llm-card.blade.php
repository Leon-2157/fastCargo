@php
    $currentAi = $aiConfig['active_provider'] ?? 'custom';
    $isPrimaryRest = in_array($currentAi, ['rest_llm', 'gemini'], true);
@endphp

<x-ui.card :heading-level="2" :title="__('AI / LLM Engine')" :subtitle="__('Active inference router, credentials, and model registry')" icon="sparkle" padding="p-5">
    <x-slot:actions>
        <span id="activeAiBadge" class="fc-badge {{ $isPrimaryRest ? 'fc-badge-cyan' : 'fc-badge-indigo' }}">
            {{ __('Active: :provider', ['provider' => $aiConfig['active_label'] ?? strtoupper($currentAi)]) }}
        </span>
    </x-slot:actions>

    <div class="space-y-5 min-w-0">
        <form id="aiSwitchForm" method="POST" action="{{ route('admin.settings.ai.switch', [], false) }}" class="fc-surface-elevated p-3.5 space-y-2">
            @csrf
            <label class="fc-label mb-1" for="ai_provider_select">{{ __('Select Active AI Engine') }}</label>
            <div class="flex flex-col sm:flex-row gap-2 min-w-0">
                <select id="ai_provider_select" name="ai_provider" class="fc-select min-h-[44px] flex-1 min-w-0">
                    <option value="rest_llm" {{ $isPrimaryRest ? 'selected' : '' }}>{{ __('Primary REST LLM') }}</option>
                    <option value="custom" {{ !$isPrimaryRest ? 'selected' : '' }}>{{ __('OpenAI Compatible') }}</option>
                </select>
                <button id="btnSwitchEngine" type="submit" class="fc-btn fc-btn-primary min-h-[44px] shrink-0">
                    <i class="fas fa-sync-alt" aria-hidden="true"></i>
                    <span>{{ __('Switch Engine') }}</span>
                </button>
            </div>
        </form>

        <form id="formAiSettings" method="POST" action="{{ route('admin.settings.update', [], false) }}" class="space-y-4 min-w-0">
            @csrf
            @method('PUT')

            @include('admin.system_settings.partials.llm-primary-section')
            @include('admin.system_settings.partials.llm-compatible-section')

            <div id="aiTestFeedback" class="d-none alert rounded-xl border px-3.5 py-2.5 text-xs"></div>

            <div class="flex flex-wrap items-center justify-between gap-2.5 pt-3 border-t border-border-subtle">
                <button id="btnTestAiConnection" type="button" class="fc-btn fc-btn-ghost min-h-[44px]">
                    <i class="fas fa-satellite-dish text-cyan-glow" aria-hidden="true"></i>
                    <span>{{ __('Check Connection') }}</span>
                </button>
                <button id="btnSaveAiSettings" type="submit" class="fc-btn fc-btn-primary min-h-[44px]">
                    <i class="fas fa-save" aria-hidden="true"></i>
                    <span>{{ __('Save Settings') }}</span>
                </button>
            </div>
        </form>
    </div>
</x-ui.card>
