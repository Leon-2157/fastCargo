@php
    $selectedGeminiModel = old('gemini_model', $aiConfig['gemini_model']);
    $geminiModels = $aiModelsRegistry['google_gemini_api'] ?? [];
    $hasSelectedGemini = collect($geminiModels)->contains('model', $selectedGeminiModel);
@endphp

<div id="aiSectionGemini" class="space-y-4 min-w-0 {{ $isGemini ? '' : 'd-none' }}">
    <div class="flex items-center gap-2 text-xs font-semibold uppercase tracking-wider text-cyan-glow">
        <i class="fas fa-microchip" aria-hidden="true"></i>
        <span>Primary REST LLM</span>
    </div>

    <div class="min-w-0">
        <label class="fc-label" for="gemini_api_key">Primary REST LLM API Key</label>
        <input
            id="gemini_api_key"
            type="password"
            name="gemini_api_key"
            value="{{ old('gemini_api_key', $aiConfig['gemini_api_key']) }}"
            class="fc-input min-h-[44px] font-mono ai-dirty-tracker"
            autocomplete="new-password"
            placeholder="Enter Primary REST LLM API key"
        >
    </div>

    <div class="min-w-0">
        <label class="fc-label" for="dropdownGeminiModelBtn">Model Identifier</label>
        <input type="hidden" id="gemini_model" name="gemini_model" value="{{ $selectedGeminiModel }}" class="ai-dirty-tracker">

        <div class="flex flex-col sm:flex-row gap-2 min-w-0">
            <div class="relative flex-1 min-w-0" data-fc-dropdown>
                <button
                    class="fc-btn fc-btn-ghost min-h-[44px] w-full justify-between text-left"
                    type="button"
                    id="dropdownGeminiModelBtn"
                    data-bs-toggle="dropdown"
                    data-fc-toggle="dropdown"
                    aria-expanded="false"
                    aria-haspopup="listbox"
                >
                    <span id="gemini_model_label" class="truncate font-mono text-xs text-ink-primary">
                        {{ $selectedGeminiModel ?: 'Select Primary Model' }}
                    </span>
                    <x-icon name="chevron-down" :size="15" class="text-ink-muted shrink-0" />
                </button>

                <ul
                    class="dropdown-menu absolute left-0 top-full mt-1.5 z-40 w-full max-h-[260px] overflow-y-auto rounded-xl border border-border-strong bg-surface-0/95 backdrop-blur-xl p-1.5 shadow-hud space-y-1"
                    id="dropdownGeminiModelList"
                    aria-labelledby="dropdownGeminiModelBtn"
                >
                    @if (!$hasSelectedGemini && !empty($selectedGeminiModel))
                        <li class="flex items-center justify-between gap-1 px-1 py-0.5 model-item" data-engine="google_gemini_api" data-model="{{ $selectedGeminiModel }}">
                            <a
                                class="flex-1 min-w-0 min-h-[44px] flex items-center rounded-lg px-2.5 py-2 text-xs bg-cyan-glow/15 text-cyan-glow font-semibold transition"
                                href="#"
                                data-action="select-model"
                                data-engine="google_gemini_api"
                                data-model="{{ $selectedGeminiModel }}"
                                data-completion="4096"
                                data-output="2048"
                                data-max="8192"
                            >
                                <span class="truncate">{{ $selectedGeminiModel }} (Active)</span>
                            </a>
                            <button
                                type="button"
                                class="inline-flex min-h-[44px] min-w-[44px] shrink-0 items-center justify-center rounded-lg text-[#FDA4AF] hover:bg-crimson-glow/15 hover:text-white transition btn-delete-ai-model"
                                data-action="delete-model"
                                data-engine="google_gemini_api"
                                data-model="{{ $selectedGeminiModel }}"
                                title="Remove model {{ $selectedGeminiModel }}"
                                aria-label="Remove model {{ $selectedGeminiModel }}"
                            >
                                <i class="fas fa-trash-alt" aria-hidden="true"></i>
                            </button>
                        </li>
                    @endif
                    @foreach ($geminiModels as $m)
                        @php $isActiveModel = $selectedGeminiModel === $m['model']; @endphp
                        <li class="flex items-center justify-between gap-1 px-1 py-0.5 model-item" data-engine="google_gemini_api" data-model="{{ $m['model'] }}">
                            <a
                                class="flex-1 min-w-0 min-h-[44px] flex items-center rounded-lg px-2.5 py-2 text-xs transition {{ $isActiveModel ? 'bg-cyan-glow/15 text-cyan-glow font-semibold' : 'text-ink-secondary hover:bg-surface-2 hover:text-ink-primary' }}"
                                href="#"
                                data-action="select-model"
                                data-engine="google_gemini_api"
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
                                data-engine="google_gemini_api"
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

            <button type="button" class="fc-btn fc-btn-ghost min-h-[44px] shrink-0 text-cyan-glow border-cyan-glow/35 hover:border-cyan-glow" id="btnAddGeminiModel">
                <i class="fas fa-plus" aria-hidden="true"></i>
                <span>Add Model</span>
            </button>
        </div>

        <button type="button" id="btnDeleteGeminiModel" class="d-none" aria-hidden="true"></button>
    </div>
</div>
