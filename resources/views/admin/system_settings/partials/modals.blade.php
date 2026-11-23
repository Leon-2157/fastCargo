@php
    $currentAi = $aiConfig['active_provider'] ?? 'custom';
    $isPrimaryRest = in_array($currentAi, ['rest_llm', 'gemini'], true);
@endphp

<x-ui.modal id="unsavedAiChangesModal" title="Unsaved Configuration Changes" subtitle="Verify and persist your edits before switching engines" size="md">
    <div class="space-y-3">
        <x-ui.alert type="warning" :dismissible="false">
            <strong>Unsaved AI changes detected:</strong> If you switch engines now, your edited values will be discarded. Run <strong>Test Connection</strong> and click <strong>Save Settings</strong> first.
        </x-ui.alert>
    </div>

    <x-slot:footer>
        <button type="button" class="fc-btn fc-btn-primary min-h-[44px]" data-bs-dismiss="modal" data-fc-dismiss="modal" onclick="focusTestButton()">
            <i class="fas fa-satellite-dish" aria-hidden="true"></i>
            <span>Back to Test &amp; Save</span>
        </button>
        <button type="button" class="fc-btn fc-btn-danger min-h-[44px]" id="btnConfirmSwitchAnyway">
            Switch Engine Anyway
        </button>
    </x-slot:footer>
</x-ui.modal>

<x-ui.modal id="modalAddAiModel" title="Register AI Model" subtitle="Add a model identifier and token limits to the active engine registry" size="md">
    <div class="space-y-4">
        <div class="inline-flex items-center gap-2 rounded-lg border border-cyan-glow/35 bg-cyan-glow/10 px-3 py-1.5 text-xs font-semibold text-cyan-glow">
            <i class="fas fa-plus-circle" aria-hidden="true"></i>
            <span id="modalAddAiTitleText">Add New AI Model ({{ $isPrimaryRest ? 'Primary REST LLM' : 'OpenAI Compatible' }})</span>
        </div>

        <div id="modalAddAiAlert" class="d-none alert rounded-xl border border-crimson-glow/40 bg-crimson-glow/10 px-3.5 py-2.5 text-xs text-ink-primary"></div>

        <form id="formAddAiModel" class="space-y-3">
            <input type="hidden" id="add_model_target_engine" name="engine" value="{{ $isPrimaryRest ? 'native_rest_llm' : 'openai_compatible' }}">

            <div>
                <label class="fc-label" for="new_model_name">Model Identifier</label>
                <input type="text" id="new_model_name" class="fc-input min-h-[44px] font-mono text-xs" placeholder="e.g. gpt-4o-mini, gemini-2.5-pro" required>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                <div>
                    <label class="fc-label text-[11px]" for="new_model_completion_tokens">Max Completion</label>
                    <input type="number" id="new_model_completion_tokens" class="fc-input min-h-[44px] font-mono tabular-nums text-xs" value="4096" min="1">
                </div>
                <div>
                    <label class="fc-label text-[11px]" for="new_model_output_tokens">Max Output</label>
                    <input type="number" id="new_model_output_tokens" class="fc-input min-h-[44px] font-mono tabular-nums text-xs" value="2048" min="1">
                </div>
                <div>
                    <label class="fc-label text-[11px]" for="new_model_max_tokens">Max Token</label>
                    <input type="number" id="new_model_max_tokens" class="fc-input min-h-[44px] font-mono tabular-nums text-xs" value="8192" min="1">
                </div>
            </div>
        </form>
    </div>

    <x-slot:footer>
        <button type="button" class="fc-btn fc-btn-ghost min-h-[44px]" data-bs-dismiss="modal" data-fc-dismiss="modal">Cancel</button>
        <button type="button" class="fc-btn fc-btn-primary min-h-[44px]" id="btnSubmitAddAiModel">
            <i class="fas fa-save" aria-hidden="true"></i>
            <span>Save Model</span>
        </button>
    </x-slot:footer>
</x-ui.modal>

<x-ui.modal id="modalWebhookListenerGuide" title="Mobile Notification Webhook Listener — QRIS Auto-Settlement" subtitle="Zero-cost Android notification forwarding to FastCargo payment webhook" size="lg">
    <div class="space-y-4">
        <x-ui.alert type="info" :dismissible="false">
            <strong>Zero-Cost Listener:</strong> An Android or mobile notification forwarder relays incoming QRIS payment notifications directly to the FastCargo webhook endpoint in real time.
        </x-ui.alert>

        <div class="fc-surface-elevated p-3.5 space-y-1">
            <div class="text-xs font-semibold text-ink-primary">1. Notification Trigger</div>
            <p class="text-xs text-ink-secondary leading-relaxed">
                Select <strong>Device Events &rarr; Notification &rarr; Notification Received</strong> and pick your merchant payment apps.
            </p>
        </div>

        <div class="fc-surface-elevated p-3.5 space-y-2">
            <label class="fc-label mb-0" for="webhook-guide-url">2. Action &rarr; HTTP POST Endpoint URL</label>
            <div class="flex flex-col sm:flex-row gap-2">
                <input type="text" id="webhook-guide-url" class="fc-input min-h-[44px] flex-1 min-w-0 font-mono text-xs" value="{{ $paygConfig['webhook_url'] }}" readonly>
                <button type="button" class="fc-btn fc-btn-ghost min-h-[44px] shrink-0 text-cyan-glow border-cyan-glow/35" id="btn-copy-webhook-guide-url">
                    <i class="fas fa-copy" aria-hidden="true"></i>
                    <span>Copy URL</span>
                </button>
            </div>
        </div>

        <div class="fc-surface-elevated p-3.5 space-y-2">
            <div class="text-xs font-semibold text-ink-primary">3. HTTP Headers (Required)</div>
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="font-mono text-xs text-ink-secondary break-all">
                    X-PayG-Secret: <span id="webhook-guide-secret-preview" class="font-semibold text-cyan-glow">Loading...</span>
                </div>
                <button type="button" class="fc-btn fc-btn-ghost min-h-[44px] sm:min-h-[34px] text-xs" id="btn-copy-webhook-guide-secret">
                    <i class="fas fa-key" aria-hidden="true"></i>
                    <span>Copy Secret</span>
                </button>
            </div>
            <p class="text-[11px] text-ink-muted">
                Alternative for custom integrations: pass HMAC header <code class="font-mono text-ink-secondary">X-PayG-Signature: sha256=&lt;hmac&gt;</code> signed with the same secret.
            </p>
        </div>

        <div class="fc-surface-elevated p-3.5 space-y-2">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="text-xs font-semibold text-ink-primary">4. Query Parameters or JSON Body</div>
                <button type="button" class="fc-btn fc-btn-ghost min-h-[44px] sm:min-h-[34px] text-xs text-cyan-glow border-cyan-glow/35" id="btn-copy-webhook-guide-params">
                    <i class="fas fa-copy" aria-hidden="true"></i>
                    <span>Copy Parameters</span>
                </button>
            </div>
            <pre id="webhook-guide-params-template" class="rounded-xl border border-border-subtle bg-canvas/90 p-3 font-mono text-xs text-ink-primary whitespace-pre-wrap">notification_text={notification}
app_package=[not_app_package]
title=[not_title]</pre>
            <p class="text-[11px] text-ink-muted">
                Supported IDR formats: <code class="font-mono text-ink-secondary">Rp150.342</code>, <code class="font-mono text-ink-secondary">Rp 150.342,00</code>, <code class="font-mono text-ink-secondary">IDR 1.250.342</code>, <code class="font-mono text-ink-secondary">Rp50,001</code>.
            </p>
        </div>

        <div class="fc-surface-elevated p-3.5 space-y-2">
            <div class="text-xs font-semibold text-ink-primary">
                <i class="fas fa-vial text-cyan-glow mr-1" aria-hidden="true"></i> Live Webhook Dry-Run / Test Matcher
            </div>
            <p class="text-[11px] text-ink-muted">
                Test IDR amount extraction and check whether a matching UNPAID invoice exists (read-only; does not mutate payment status).
            </p>
            <div class="flex flex-col sm:flex-row gap-2">
                <input type="text" id="webhook-guide-dryrun-text" class="fc-input min-h-[44px] flex-1 min-w-0 text-xs" value="Kamu menerima pembayaran QRIS sebesar Rp150.342" aria-label="Notification payload text for extraction check">
                <button type="button" class="fc-btn fc-btn-primary min-h-[44px] shrink-0" id="btn-run-webhook-guide-dryrun">
                    <i class="fas fa-play" aria-hidden="true"></i>
                    <span>Test Matcher</span>
                </button>
            </div>
            <div id="webhook-guide-dryrun-result" class="d-none alert rounded-xl border px-3.5 py-2.5 text-xs" role="status"></div>
        </div>
    </div>

    <x-slot:footer>
        <button type="button" class="fc-btn fc-btn-ghost min-h-[44px]" data-bs-dismiss="modal" data-fc-dismiss="modal">Close</button>
    </x-slot:footer>
</x-ui.modal>
