@php
    $selectedPrimaryModel = old('rest_llm_model', $aiConfig['rest_llm_model'] ?? $aiConfig['gemini_model']);
    $primaryModels = $aiModelsRegistry['native_rest_llm'] ?? $aiModelsRegistry['google_gemini_api'] ?? [];
    $hasSelectedPrimary = collect($primaryModels)->contains('model', $selectedPrimaryModel);
@endphp

<div id="aiSectionPrimaryLlm" class="space-y-4 min-w-0 {{ $isPrimaryRest ? '' : 'd-none' }}">
    <div class="flex items-center gap-2 text-xs font-semibold uppercase tracking-wider text-cyan-glow">
        <i class="fas fa-microchip" aria-hidden="true"></i>
        <span>Primary REST LLM</span>
    </div>

    <div class="min-w-0">
        <label class="fc-label" for="rest_llm_api_key">Primary REST LLM API Key</label>
        <input
            id="rest_llm_api_key"
            type="password"
            name="rest_llm_api_key"
            value="{{ old('rest_llm_api_key', $aiConfig['rest_llm_api_key'] ?? $aiConfig['gemini_api_key']) }}"
            class="fc-input min-h-[44px] font-mono ai-dirty-tracker"
            autocomplete="new-password"
            placeholder="Enter Primary REST LLM API key"
        >
    </div>

    <div class="min-w-0">
        <label class="fc-label" for="dropdownPrimaryModelBtn">Model Identifier</label>
        <input type="hidden" id="rest_llm_model" name="rest_llm_model" value="{{ $selectedPrimaryModel }}" class="ai-dirty-tracker">

        <div class="flex flex-col sm:flex-row gap-2 min-w-0">
            <div class="relative flex-1 min-w-0" data-fc-dropdown>
                <button
                    class="fc-btn fc-btn-ghost min-h-[44px] w-full justify-between text-left"
                    type="button"
                    id="dropdownPrimaryModelBtn"
                    data-bs-toggle="dropdown"
                    data-fc-toggle="dropdown"
                    aria-expanded="false"
                    aria-haspopup="listbox"
                >
                    <span id="rest_llm_model_label" class="truncate font-mono text-xs text-ink-primary">
                        {{ $selectedPrimaryModel ?: 'Select Primary Model' }}
                    </span>
                    <x-icon name="chevron-down" :size="15" class="text-ink-muted shrink-0" />
                </button>

                <ul
                    class="dropdown-menu absolute left-0 top-full mt-1.5 z-40 w-full max-h-[260px] overflow-y-auto rounded-xl border border-border-strong bg-surface-0/95 backdrop-blur-xl p-1.5 shadow-hud space-y-1"
                    id="dropdownPrimaryModelList"
                    aria-labelledby="dropdownPrimaryModelBtn"
                >
                    @if (!$hasSelectedPrimary && !empty($selectedPrimaryModel))
                        <li class="flex items-center justify-between gap-1 px-1 py-0.5 model-item" data-engine="native_rest_llm" data-model="{{ $selectedPrimaryModel }}">
                            <a
                                class="flex-1 min-w-0 min-h-[44px] flex items-center rounded-lg px-2.5 py-2 text-xs bg-cyan-glow/15 text-cyan-glow font-semibold transition"
                                href="#"
                                data-action="select-model"
                                data-engine="native_rest_llm"
                                data-model="{{ $selectedPrimaryModel }}"
                                data-completion="4096"
                                data-output="2048"
                                data-max="8192"
                            >
                                <span class="truncate">{{ $selectedPrimaryModel }} (Active)</span>
                            </a>
                            <button
                                type="button"
                                class="inline-flex min-h-[44px] min-w-[44px] shrink-0 items-center justify-center rounded-lg text-[#FDA4AF] hover:bg-crimson-glow/15 hover:text-white transition btn-delete-ai-model"
                                data-action="delete-model"
                                data-engine="native_rest_llm"
                                data-model="{{ $selectedPrimaryModel }}"
                                title="Remove model {{ $selectedPrimaryModel }}"
                                aria-label="Remove model {{ $selectedPrimaryModel }}"
                            >
                                <i class="fas fa-trash-alt" aria-hidden="true"></i>
                            </button>
                        </li>
                    @endif
                    @foreach ($primaryModels as $m)
                        @php $isActiveModel = $selectedPrimaryModel === $m['model']; @endphp
                        <li class="flex items-center justify-between gap-1 px-1 py-0.5 model-item" data-engine="native_rest_llm" data-model="{{ $m['model'] }}">
                            <a
                                class="flex-1 min-w-0 min-h-[44px] flex items-center rounded-lg px-2.5 py-2 text-xs transition {{ $isActiveModel ? 'bg-cyan-glow/15 text-cyan-glow font-semibold' : 'text-ink-secondary hover:bg-surface-2 hover:text-ink-primary' }}"
                                href="#"
                                data-action="select-model"
                                data-engine="native_rest_llm"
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
                                data-engine="native_rest_llm"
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

            <button type="button" class="fc-btn fc-btn-ghost min-h-[44px] shrink-0 text-cyan-glow border-cyan-glow/35 hover:border-cyan-glow" id="btnAddPrimaryModel">
                <i class="fas fa-plus" aria-hidden="true"></i>
                <span>Add Model</span>
            </button>
        </div>

        <button type="button" id="btnDeletePrimaryModel" class="d-none" aria-hidden="true"></button>
    </div>
</div>
