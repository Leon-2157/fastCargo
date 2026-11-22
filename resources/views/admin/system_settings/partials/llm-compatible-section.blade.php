@php
    $selectedCustomModel = old('custom_ai_model', $aiConfig['custom_ai_model']);
    $customModels = $aiModelsRegistry['openai_compatible'] ?? [];
    $hasSelectedCustom = collect($customModels)->contains('model', $selectedCustomModel);
@endphp

<div id="aiSectionCustom" class="space-y-4 min-w-0 {{ $isPrimaryRest ? 'd-none' : '' }}">
    <div class="flex items-center gap-2 text-xs font-semibold uppercase tracking-wider text-indigo-glow">
        <i class="fas fa-server" aria-hidden="true"></i>
        <span>OpenAI Compatible</span>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 min-w-0">
        <div class="min-w-0">
            <label class="fc-label" for="custom_ai_provider_name">Provider Name</label>
            <input
                id="custom_ai_provider_name"
                type="text"
                name="custom_ai_provider_name"
                value="{{ old('custom_ai_provider_name', $aiConfig['custom_ai_provider_name']) }}"
                class="fc-input min-h-[44px] ai-dirty-tracker"
                placeholder="e.g. OpenAI Official, Local Ollama, Custom Gateway"
            >
        </div>
        <div class="min-w-0">
            <label class="fc-label" for="custom_ai_api_key">API Key</label>
            <input
                id="custom_ai_api_key"
                type="password"
                name="custom_ai_api_key"
                value="{{ old('custom_ai_api_key', $aiConfig['custom_ai_api_key']) }}"
                class="fc-input min-h-[44px] font-mono ai-dirty-tracker"
                autocomplete="new-password"
                placeholder="Enter API Key"
            >
        </div>
    </div>

    <div class="min-w-0">
        <label class="fc-label" for="custom_ai_base_url">Base URL</label>
        <input
            id="custom_ai_base_url"
            type="url"
            name="custom_ai_base_url"
            value="{{ old('custom_ai_base_url', $aiConfig['custom_ai_base_url']) }}"
            class="fc-input min-h-[44px] font-mono ai-dirty-tracker"
            placeholder="http://localhost:11434/v1 or https://api.openai.com/v1"
        >
    </div>

    <div class="pt-2 border-t border-border-subtle min-w-0">
        <label class="fc-label" for="dropdownCustomModelBtn">Model Name</label>
        <input type="hidden" id="custom_ai_model" name="custom_ai_model" value="{{ $selectedCustomModel }}" class="ai-dirty-tracker">

        <div class="flex flex-col sm:flex-row gap-2 min-w-0">
            <div class="relative flex-1 min-w-0" data-fc-dropdown>
                <button
                    class="fc-btn fc-btn-ghost min-h-[44px] w-full justify-between text-left"
                    type="button"
                    id="dropdownCustomModelBtn"
                    data-bs-toggle="dropdown"
                    data-fc-toggle="dropdown"
                    aria-expanded="false"
                    aria-haspopup="listbox"
                >
                    <span id="custom_ai_model_label" class="truncate font-mono text-xs text-ink-primary">
                        {{ $selectedCustomModel ?: 'Select AI Model' }}
                    </span>
                    <x-icon name="chevron-down" :size="15" class="text-ink-muted shrink-0" />
                </button>

                <ul
                    class="dropdown-menu absolute left-0 top-full mt-1.5 z-40 w-full max-h-[260px] overflow-y-auto rounded-xl border border-border-strong bg-surface-0/95 backdrop-blur-xl p-1.5 shadow-hud space-y-1"
                    id="dropdownCustomModelList"
                    aria-labelledby="dropdownCustomModelBtn"
                >
                    @if (!$hasSelectedCustom && !empty($selectedCustomModel))
                        <li class="flex items-center justify-between gap-1 px-1 py-0.5 model-item" data-engine="openai_compatible" data-model="{{ $selectedCustomModel }}">
                            <a
                                class="flex-1 min-w-0 min-h-[44px] flex items-center rounded-lg px-2.5 py-2 text-xs bg-cyan-glow/15 text-cyan-glow font-semibold transition"
                                href="#"
                                data-action="select-model"
                                data-engine="openai_compatible"
                                data-model="{{ $selectedCustomModel }}"
                                data-completion="{{ $aiConfig['custom_ai_max_completion_tokens'] ?? 4096 }}"
                                data-output="{{ $aiConfig['custom_ai_max_output_tokens'] ?? 2048 }}"
                                data-max="{{ $aiConfig['custom_ai_max_tokens'] ?? 8192 }}"
                            >
                                <span class="truncate">{{ $selectedCustomModel }} (Active)</span>
                            </a>
                            <button
                                type="button"
                                class="inline-flex min-h-[44px] min-w-[44px] shrink-0 items-center justify-center rounded-lg text-[#FDA4AF] hover:bg-crimson-glow/15 hover:text-white transition btn-delete-ai-model"
                                data-action="delete-model"
                                data-engine="openai_compatible"
                                data-model="{{ $selectedCustomModel }}"
                                title="Remove model {{ $selectedCustomModel }}"
                                aria-label="Remove model {{ $selectedCustomModel }}"
                            >
                                <i class="fas fa-trash-alt" aria-hidden="true"></i>
                            </button>
                        </li>
                    @endif
                    @foreach ($customModels as $m)
                        @php $isActiveCustom = $selectedCustomModel === $m['model']; @endphp
                        <li class="flex items-center justify-between gap-1 px-1 py-0.5 model-item" data-engine="openai_compatible" data-model="{{ $m['model'] }}">
                            <a
                                class="flex-1 min-w-0 min-h-[44px] flex items-center rounded-lg px-2.5 py-2 text-xs transition {{ $isActiveCustom ? 'bg-cyan-glow/15 text-cyan-glow font-semibold' : 'text-ink-secondary hover:bg-surface-2 hover:text-ink-primary' }}"
                                href="#"
                                data-action="select-model"
                                data-engine="openai_compatible"
                                data-model="{{ $m['model'] }}"
                                data-completion="{{ $m['completion_tokens'] ?? 4096 }}"
                                data-output="{{ $m['output_tokens'] ?? 2048 }}"
                                data-max="{{ $m['max_tokens'] ?? 8192 }}"
                            >
                                <span class="truncate">{{ $m['model'] }}</span>
                            </a>
                            <button
                                type="button"
                                class="inline-flex min-h-[44px] min-w-[44px] shrink-0 items-center justify-center rounded-lg text-[#FDA4AF] hover:bg-crimson-glow/15 hover:text-white transition btn-delete-ai-model"
                                data-action="delete-model"
                                data-engine="openai_compatible"
                                data-model="{{ $m['model'] }}"
                                title="Remove model {{ $m['model'] }}"
                                aria-label="Remove model {{ $m['model'] }}"
                            >
                                <i class="fas fa-trash-alt" aria-hidden="true"></i>
                            </button>
                        </li>
                    @endforeach
                </ul>
            </div>

            <button type="button" class="fc-btn fc-btn-ghost min-h-[44px] shrink-0 text-cyan-glow border-cyan-glow/35 hover:border-cyan-glow" id="btnAddCustomModel">
                <i class="fas fa-plus" aria-hidden="true"></i>
                <span>Add Model</span>
            </button>
        </div>

        <button type="button" id="btnDeleteCustomModel" class="d-none" aria-hidden="true"></button>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5 min-w-0">
        <div class="min-w-0">
            <label class="fc-label text-[11px]" for="custom_ai_max_completion_tokens">Max Completion Token</label>
            <input id="custom_ai_max_completion_tokens" type="number" name="custom_ai_max_completion_tokens" value="{{ old('custom_ai_max_completion_tokens', $aiConfig['custom_ai_max_completion_tokens']) }}" class="fc-input min-h-[44px] font-mono tabular-nums ai-dirty-tracker" placeholder="4096">
        </div>
        <div class="min-w-0">
            <label class="fc-label text-[11px]" for="custom_ai_max_output_tokens">Max Output Token</label>
            <input id="custom_ai_max_output_tokens" type="number" name="custom_ai_max_output_tokens" value="{{ old('custom_ai_max_output_tokens', $aiConfig['custom_ai_max_output_tokens']) }}" class="fc-input min-h-[44px] font-mono tabular-nums ai-dirty-tracker" placeholder="2048">
        </div>
        <div class="min-w-0">
            <label class="fc-label text-[11px]" for="custom_ai_max_tokens">Max Token</label>
            <input id="custom_ai_max_tokens" type="number" name="custom_ai_max_tokens" value="{{ old('custom_ai_max_tokens', $aiConfig['custom_ai_max_tokens']) }}" class="fc-input min-h-[44px] font-mono tabular-nums ai-dirty-tracker" placeholder="8192">
        </div>
    </div>
</div>
