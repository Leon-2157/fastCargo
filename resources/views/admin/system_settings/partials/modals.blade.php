@php
    $currentAi = $aiConfig['active_provider'] ?? 'custom';
    $isPrimaryRest = in_array($currentAi, ['rest_llm', 'gemini'], true);
@endphp

<x-ui.modal id="unsavedAiChangesModal" :title="__('Unsaved Configuration Changes')" :subtitle="__('Verify and persist your edits before switching engines')" size="md">
    <div class="space-y-3">
        <x-ui.alert type="warning" :dismissible="false">
            <strong>{{ __('Unsaved AI changes detected:') }}</strong> {{ __('If you switch engines now, your edited values will be discarded. Run') }} <strong>{{ __('Check Connection') }}</strong> {{ __('and click') }} <strong>{{ __('Save Settings') }}</strong> {{ __('first.') }}
        </x-ui.alert>
    </div>

    <x-slot:footer>
        <button type="button" class="fc-btn fc-btn-primary min-h-[44px]" data-bs-dismiss="modal" data-fc-dismiss="modal" onclick="focusTestButton()">
            <i class="fas fa-satellite-dish" aria-hidden="true"></i>
            <span>{{ __('Back to Settings') }}</span>
        </button>
        <button type="button" class="fc-btn fc-btn-danger min-h-[44px]" id="btnConfirmSwitchAnyway">
            {{ __('Switch Engine Anyway') }}
        </button>
    </x-slot:footer>
</x-ui.modal>

<x-ui.modal id="modalAddAiModel" :title="__('Register AI Model')" :subtitle="__('Add a model identifier and token limits to the active engine registry')" size="md">
    <div class="space-y-4">
        <div class="inline-flex items-center gap-2 rounded-lg border border-cyan-glow/35 bg-cyan-glow/10 px-3 py-1.5 text-xs font-semibold text-cyan-glow">
            <i class="fas fa-plus-circle" aria-hidden="true"></i>
            <span id="modalAddAiTitleText">{{ __('Add New AI Model (:engine)', ['engine' => $isPrimaryRest ? __('Primary REST LLM') : __('OpenAI Compatible')]) }}</span>
        </div>

        <div id="modalAddAiAlert" class="d-none alert rounded-xl border border-crimson-glow/40 bg-crimson-glow/10 px-3.5 py-2.5 text-xs text-ink-primary"></div>

        <form id="formAddAiModel" class="space-y-3">
            <input type="hidden" id="add_model_target_engine" name="engine" value="{{ $isPrimaryRest ? 'native_rest_llm' : 'openai_compatible' }}">

            <div>
                <label class="fc-label" for="new_model_name">{{ __('Model Identifier') }}</label>
                <input type="text" id="new_model_name" class="fc-input min-h-[44px] font-mono text-xs" placeholder="{{ __('e.g. gpt-4o-mini, gemini-2.5-pro') }}" required>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                <div>
                    <label class="fc-label text-[11px]" for="new_model_completion_tokens">{{ __('Max Completion') }}</label>
                    <input type="number" id="new_model_completion_tokens" class="fc-input min-h-[44px] font-mono tabular-nums text-xs" value="4096" min="1">
                </div>
                <div>
                    <label class="fc-label text-[11px]" for="new_model_output_tokens">{{ __('Max Output') }}</label>
                    <input type="number" id="new_model_output_tokens" class="fc-input min-h-[44px] font-mono tabular-nums text-xs" value="2048" min="1">
                </div>
                <div>
                    <label class="fc-label text-[11px]" for="new_model_max_tokens">{{ __('Max Token') }}</label>
                    <input type="number" id="new_model_max_tokens" class="fc-input min-h-[44px] font-mono tabular-nums text-xs" value="8192" min="1">
                </div>
            </div>
        </form>
    </div>

    <x-slot:footer>
        <button type="button" class="fc-btn fc-btn-ghost min-h-[44px]" data-bs-dismiss="modal" data-fc-dismiss="modal">{{ __('Cancel') }}</button>
        <button type="button" class="fc-btn fc-btn-primary min-h-[44px]" id="btnSubmitAddAiModel">
            <i class="fas fa-save" aria-hidden="true"></i>
            <span>{{ __('Save Model') }}</span>
        </button>
    </x-slot:footer>
</x-ui.modal>

<x-ui.modal id="modalWebhookListenerGuide" :title="__('Mobile Notification Webhook Listener - QRIS Auto-Settlement')" :subtitle="__('Zero-cost Android notification forwarding to FastCargo payment webhook')" size="lg">
    <div class="space-y-4">
        <x-ui.alert type="info" :dismissible="false">
            <strong>{{ __('Zero-Cost Listener:') }}</strong> {{ __('An Android or mobile notification forwarder relays incoming QRIS payment notifications directly to the FastCargo webhook endpoint in real time.') }}
        </x-ui.alert>

        <div class="fc-surface-elevated p-3.5 space-y-1">
            <div class="text-xs font-semibold text-ink-primary">{{ __('1. Notification Trigger') }}</div>
            <p class="text-xs text-ink-secondary leading-relaxed">
                {{ __('Select') }} <strong>{{ __('Device Events → Notification → Notification Received') }}</strong> {{ __('and pick your merchant payment apps.') }}
            </p>
        </div>

        <div class="fc-surface-elevated p-3.5 space-y-2">
            <label class="fc-label mb-0" for="webhook-guide-url">{{ __('2. Action → HTTP POST Endpoint URL') }}</label>
            <div class="flex flex-col sm:flex-row gap-2">
                <input type="text" id="webhook-guide-url" class="fc-input min-h-[44px] flex-1 min-w-0 font-mono text-xs" value="{{ $paygConfig['webhook_url'] }}" readonly>
                <button type="button" class="fc-btn fc-btn-ghost min-h-[44px] shrink-0 text-cyan-glow border-cyan-glow/35" id="btn-copy-webhook-guide-url">
                    <i class="fas fa-copy" aria-hidden="true"></i>
                    <span>{{ __('Copy URL') }}</span>
                </button>
            </div>
        </div>

        <div class="fc-surface-elevated p-3.5 space-y-2">
            <div class="text-xs font-semibold text-ink-primary">{{ __('3. HTTP Headers (Required)') }}</div>
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="font-mono text-xs text-ink-secondary break-all">
                    X-PayG-Secret: <span id="webhook-guide-secret-preview" class="font-semibold text-cyan-glow">{{ __('Configured gateway secret') }}</span>
                </div>
                <button type="button" class="fc-btn fc-btn-ghost min-h-[44px] sm:min-h-[34px] text-xs" id="btn-copy-webhook-guide-secret">
                    <i class="fas fa-key" aria-hidden="true"></i>
                    <span>{{ __('Copy Secret') }}</span>
                </button>
            </div>
            <p class="text-[11px] text-ink-muted">
                {{ __('Alternative for custom integrations: pass HMAC header') }} <code class="font-mono text-ink-secondary">X-PayG-Signature: sha256=&lt;hmac&gt;</code> {{ __('signed with the same secret.') }}
            </p>
        </div>

        <div class="fc-surface-elevated p-3.5 space-y-2">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="text-xs font-semibold text-ink-primary">{{ __('4. Query Parameters or JSON Body') }}</div>
                <button type="button" class="fc-btn fc-btn-ghost min-h-[44px] sm:min-h-[34px] text-xs text-cyan-glow border-cyan-glow/35" id="btn-copy-webhook-guide-params">
                    <i class="fas fa-copy" aria-hidden="true"></i>
                    <span>{{ __('Copy Parameters') }}</span>
                </button>
            </div>
            <pre id="webhook-guide-params-template" class="rounded-xl border border-border-subtle bg-canvas/90 p-3 font-mono text-xs text-ink-primary whitespace-pre-wrap">notification_text={notification}
app_package=[not_app_package]
title=[not_title]</pre>
            <p class="text-[11px] text-ink-muted">
                {{ __('Supported IDR formats:') }} <code class="font-mono text-ink-secondary">Rp150.342</code>, <code class="font-mono text-ink-secondary">Rp 150.342,00</code>, <code class="font-mono text-ink-secondary">IDR 1.250.342</code>, <code class="font-mono text-ink-secondary">Rp50,001</code>.
            </p>
        </div>

        <div class="fc-surface-elevated p-3.5 space-y-2">
            <div class="text-xs font-semibold text-ink-primary">
                <i class="fas fa-vial text-cyan-glow mr-1" aria-hidden="true"></i> {{ __('Webhook Match Preview') }}
            </div>
            <p class="text-[11px] text-ink-muted">
                {{ __('Preview the extracted IDR amount and the matching unpaid invoice.') }}
            </p>
            <div class="flex flex-col sm:flex-row gap-2">
                <input type="text" id="webhook-guide-dryrun-text" class="fc-input min-h-[44px] flex-1 min-w-0 text-xs" aria-label="{{ __('Notification payload text for extraction check') }}">
                <button type="button" class="fc-btn fc-btn-primary min-h-[44px] shrink-0" id="btn-run-webhook-guide-dryrun">
                    <i class="fas fa-play" aria-hidden="true"></i>
                    <span>{{ __('Preview Match') }}</span>
                </button>
            </div>
            <div id="webhook-guide-dryrun-result" class="d-none alert rounded-xl border px-3.5 py-2.5 text-xs" role="status"></div>
        </div>
    </div>

    <x-slot:footer>
        <button type="button" class="fc-btn fc-btn-ghost min-h-[44px]" data-bs-dismiss="modal" data-fc-dismiss="modal">{{ __('Close') }}</button>
    </x-slot:footer>
</x-ui.modal>
<dialog id="payg-secret-auth-dialog" aria-labelledby="payg-secret-auth-title"
    class="m-auto w-[calc(100%_-_2rem)] max-w-md rounded-xl border border-border-subtle bg-surface-1 p-5 text-ink-primary backdrop:bg-black/70">
    <form id="payg-secret-auth-form" method="dialog" class="grid gap-4">
        <h2 id="payg-secret-auth-title" class="font-display text-lg font-semibold">{{ __('Confirm your admin password') }}</h2>
        <x-ui.input id="payg-secret-password" name="password" type="password" :label="__('Current password')"
            autocomplete="current-password" required aria-describedby="payg-secret-auth-error" />
        <p id="payg-secret-auth-error" class="hidden text-sm text-crimson-glow" role="alert"></p>
        <div class="flex flex-wrap justify-end gap-2">
            <x-ui.button type="button" variant="secondary" id="cancel-payg-secret-auth">{{ __('Cancel') }}</x-ui.button>
            <x-ui.button type="submit" id="submit-payg-secret-auth">{{ __('Confirm') }}</x-ui.button>
        </div>
    </form>
</dialog>
