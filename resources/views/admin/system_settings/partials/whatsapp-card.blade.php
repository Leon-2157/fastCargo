@php
    $isReachable = (bool) ($waConfig['gatewayStatus']['reachable'] ?? false);
    $isConnected = (bool) ($waConfig['isConnected'] ?? false);
    $waPhone = $waConfig['gatewayStatus']['user']['phone'] ?? '';
    $waName = $waConfig['gatewayStatus']['user']['name'] ?? '';

    $currentWaAi = old('wa_ai_provider', $waAiProvider ?? 'default');
    $knownWaValues = ['disabled', 'default', 'rest_llm', 'gemini', 'custom'];
    foreach ($aiModelsRegistry['native_rest_llm'] ?? $aiModelsRegistry['google_gemini_api'] ?? [] as $gm) {
        $knownWaValues[] = 'native_rest_llm::' . $gm['model'];
    }
    foreach ($aiModelsRegistry['openai_compatible'] ?? [] as $cm) {
        $knownWaValues[] = 'openai_compatible::' . $cm['model'];
    }
@endphp

<x-ui.card :heading-level="2" :title="__('WhatsApp Gateway')" :subtitle="__('Real-time device session, QR pairing, and bot AI routing')" icon="send" padding="p-5">
    <x-slot:actions>
        <div id="wag-status-badge">
            @if (!$isReachable)
                <span class="fc-badge fc-badge-crimson"><i class="fas fa-plug" aria-hidden="true"></i> {{ __('Offline') }}</span>
            @elseif($isConnected)
                <span class="fc-badge fc-badge-emerald"><i class="fas fa-check-circle" aria-hidden="true"></i> {{ __('Connected') }}</span>
            @else
                <span class="fc-badge fc-badge-amber"><i class="fas fa-qrcode" aria-hidden="true"></i> {{ __('Pairing Needed') }}</span>
            @endif
        </div>
    </x-slot:actions>

    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 min-w-0">
        <div id="wag-left-box" class="fc-surface-elevated p-4 flex flex-col items-center justify-center text-center min-h-[220px] min-w-0">
            @if ($waConfig['qrSvg'])
                <div class="p-2 bg-white rounded-xl border border-border-strong mb-2 inline-flex items-center justify-center w-[132px] h-[132px] [&_svg]:w-full [&_svg]:h-full">
                    {!! $waConfig['qrSvg'] !!}
                </div>
                <div class="text-xs font-semibold text-ink-primary">
                    <i class="fas fa-qrcode mr-1 text-cyan-glow" aria-hidden="true"></i> {{ __('Scan WhatsApp QR') }}
                </div>
                <div class="text-[11px] text-ink-muted mt-0.5">{{ __('Open WhatsApp > Linked Devices') }}</div>
            @elseif($isConnected)
                <div class="text-[#6EE7B7] mb-2">
                    <i class="fab fa-whatsapp fa-2x" aria-hidden="true"></i>
                </div>
                <span class="fc-badge fc-badge-emerald mb-1.5">
                    <i class="fas fa-check-circle" aria-hidden="true"></i> {{ __('Session Connected') }}
                </span>
                <div class="text-xs font-semibold text-ink-primary">
                    {{ !empty($waName) ? $waName : (!empty($waPhone) ? 'WhatsApp (+' . $waPhone . ')' : __('Device Connected')) }}
                </div>
                <code class="font-mono text-[11px] text-ink-secondary mt-0.5">+{{ $waPhone }}</code>
            @elseif(!$isReachable)
                <div class="text-[#FDA4AF] mb-2">
                    <i class="fas fa-plug fa-2x" aria-hidden="true"></i>
                </div>
                <span class="fc-badge fc-badge-crimson mb-1.5">{{ __('waG Offline') }}</span>
                <div class="text-[11px] text-ink-muted">{{ __('Service unreachable') }}</div>
            @else
                <i class="fas fa-circle-notch fa-spin text-amber-glow text-xl mb-2" aria-hidden="true"></i>
                <div class="text-xs font-semibold text-ink-primary">{{ __('Waiting for QR Code...') }}</div>
            @endif
        </div>

        <div class="flex flex-col justify-between gap-3 min-w-0">
            <div id="wag-right-box" class="fc-surface-elevated p-3.5 flex flex-col justify-between gap-3 flex-1 min-w-0">
                <div class="space-y-2.5">
                    <div class="flex items-center justify-between gap-2 pb-2 border-b border-border-subtle">
                        <span class="text-[11px] font-semibold uppercase tracking-wider text-ink-muted">
                            <i class="fas fa-info-circle mr-1 text-cyan-glow" aria-hidden="true"></i> {{ __('Session Details') }}
                        </span>
                        <button
                            type="button"
                            class="fc-btn fc-btn-danger min-h-[44px] sm:min-h-[32px] px-2.5 py-1 text-[11px]"
                            onclick="if (confirm(@js(__('Disconnect WhatsApp and require a new pairing?')))) document.getElementById('formWaResetDirect').submit();"
                            title="{{ __('Disconnect and reset WhatsApp session') }}"
                        >
                            <i class="fas fa-redo" aria-hidden="true"></i>
                            <span>{{ __('Reset Session') }}</span>
                        </button>
                    </div>

                    <div>
                        <div class="text-[11px] text-ink-muted">{{ __('Service Status') }}</div>
                        <div id="wag-detail-status" class="text-xs font-semibold {{ $isConnected ? 'text-[#6EE7B7]' : ($isReachable ? 'text-[#FCD34D]' : 'text-[#FDA4AF]') }}">
                            <i class="fas {{ $isConnected ? 'fa-check-circle' : ($isReachable ? 'fa-hourglass-half' : 'fa-times-circle') }} mr-1" aria-hidden="true"></i>
                            {{ $isConnected ? __('Online') : ($isReachable ? __('Awaiting Pairing') : __('Offline / Disconnected')) }}
                        </div>
                    </div>

                    <div>
                        <div class="text-[11px] text-ink-muted">{{ __('Active Number') }}</div>
                        <div id="wag-detail-phone" class="text-xs font-semibold text-ink-primary">
                            @if (!empty($waPhone))
                                <code class="font-mono text-ink-primary">+{{ $waPhone }}</code>
                            @else
                                <span class="text-ink-muted italic">{{ __('Not Connected') }}</span>
                            @endif
                        </div>
                    </div>

                    <div>
                        <div class="text-[11px] text-ink-muted">{{ __('Last seen connected') }}</div>
                        <div id="wag-last-seen" class="text-xs font-mono tabular-nums text-ink-secondary">
                            <i class="far fa-clock mr-1" aria-hidden="true"></i>
                            {{ $waConfig['lastSeen'] ?? '—' }}
                        </div>
                    </div>
                </div>

                <div class="pt-2 border-t border-border-subtle flex items-center justify-between gap-2 text-[11px]">
                    <span class="text-ink-muted shrink-0">{{ __('Gateway:') }}</span>
                    <code class="font-mono text-ink-secondary truncate">{{ $waConfig['gatewayBaseUrl'] }}</code>
                </div>
            </div>

            <div class="fc-surface-elevated p-3.5 min-w-0">
                <form id="formWaAiSettings" method="POST" action="{{ route('admin.settings.update', [], false) }}" class="space-y-2">
                    @csrf
                    @method('PUT')
                    <div class="flex items-center justify-between gap-2">
                        <label class="fc-label mb-0" for="wa_ai_provider">
                            <i class="fas fa-robot mr-1 text-cyan-glow" aria-hidden="true"></i> {{ __('AI Integration') }}
                        </label>
                        <button type="submit" class="fc-btn fc-btn-primary min-h-[44px] sm:min-h-[34px] px-3 py-1 text-xs">
                            <i class="fas fa-save" aria-hidden="true"></i>
                            <span>{{ __('Save') }}</span>
                        </button>
                    </div>
                    <select id="wa_ai_provider" name="wa_ai_provider" class="fc-select min-h-[44px] text-xs">
                        <option value="disabled" {{ $currentWaAi === 'disabled' ? 'selected' : '' }}>{{ __('Disabled') }}</option>
                        <option value="default" {{ $currentWaAi === 'default' ? 'selected' : '' }}>{{ __('Auto (Active: :label)', ['label' => $aiConfig['active_label']]) }}</option>
                        @foreach ($aiModelsRegistry['native_rest_llm'] ?? $aiModelsRegistry['google_gemini_api'] ?? [] as $m)
                            <option value="native_rest_llm::{{ $m['model'] }}" {{ $currentWaAi === 'native_rest_llm::' . $m['model'] ? 'selected' : '' }}>
                                [{{ __('Primary REST LLM') }}] {{ $m['model'] }}
                            </option>
                        @endforeach
                        @foreach ($aiModelsRegistry['openai_compatible'] ?? [] as $m)
                            <option value="openai_compatible::{{ $m['model'] }}" {{ $currentWaAi === 'openai_compatible::' . $m['model'] ? 'selected' : '' }}>
                                [{{ __('OpenAI Compatible') }}] {{ $m['model'] }}
                            </option>
                        @endforeach
                        @if (in_array($currentWaAi, ['rest_llm', 'gemini', 'custom'], true))
                            <option value="{{ $currentWaAi }}" selected>
                                [{{ __('Legacy') }}] {{ in_array($currentWaAi, ['rest_llm', 'gemini'], true) ? __('Primary REST LLM') : ($aiConfig['custom_ai_provider_name'] ?? __('Custom AI')) }}
                            </option>
                        @endif
                        @if (!in_array($currentWaAi, $knownWaValues, true) && !empty($currentWaAi))
                            <option value="{{ $currentWaAi }}" selected>[{{ __('Unlisted') }}] {{ $currentWaAi }}</option>
                        @endif
                    </select>
                </form>
            </div>
        </div>
    </div>

    <form id="formWaResetDirect" method="POST" action="{{ route('admin.wa.reset', [], false) }}" class="d-none">
        @csrf
    </form>
</x-ui.card>
