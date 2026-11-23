<div id="aiChatRoot">
    @if(!$isOpen)
        <button
            wire:click="toggleChat"
            type="button"
            data-ai-launcher
            class="fc-btn fc-btn-primary fixed bottom-4 right-4 z-40 inline-flex min-h-[44px] items-center gap-2 px-4 py-2.5 text-xs font-mono uppercase tracking-[0.12em] shadow-glow-cyan focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow focus-visible:ring-offset-2 focus-visible:ring-offset-canvas"
            aria-label="Open FastCargo AI Copilot"
            aria-expanded="false"
        >
            <span class="relative flex h-2.5 w-2.5 shrink-0 items-center justify-center" aria-hidden="true">
                <span class="fc-beacon absolute inset-0 rounded-full bg-cyan-glow"></span>
                <span class="relative h-2 w-2 rounded-full bg-emerald-glow"></span>
            </span>
            <x-icon name="sparkle" :size="16" />
            <span>AI COMMS // ONLINE</span>
        </button>
    @endif

    @if($isOpen)
        <section
            id="aiDialog"
            role="dialog"
            aria-label="FastCargo AI Copilot"
            tabindex="-1"
            class="fc-glass-panel fc-spacex-frame fixed bottom-4 right-4 z-40 flex w-[calc(100vw-2rem)] sm:w-96 max-w-md max-h-[calc(100dvh-2rem)] flex-col overflow-hidden rounded-xl"
        >
            <span class="fc-corner-tl" aria-hidden="true"></span>
            <span class="fc-corner-tr" aria-hidden="true"></span>
            <span class="fc-corner-bl" aria-hidden="true"></span>
            <span class="fc-corner-br" aria-hidden="true"></span>

            <header class="flex items-center justify-between gap-3 border-b border-border-hairline bg-surface-0/70 px-4 py-3 min-w-0">
                <div class="flex items-center gap-2.5 min-w-0">
                    <span class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-xl border border-cyan-glow/35 bg-cyan-glow/15 text-cyan-glow">
                        <x-icon name="sparkle" :size="18" />
                    </span>
                    <div class="min-w-0">
                        <p class="fc-micro-label text-cyan-glow">AI COMMS // TERMINAL</p>
                        <h2 class="font-display text-sm font-semibold text-ink-primary truncate">FastCargo AI Copilot</h2>
                        <p class="font-mono text-[10px] text-ink-muted truncate">Engine: {{ $activeEngine }}</p>
                    </div>
                </div>
                <div class="flex shrink-0 items-center gap-2">
                <x-ui.button type="button" variant="secondary" size="sm" wire:click="clearChat"
                    wire:confirm="Clear this conversation?" wire:loading.attr="disabled">Clear Chat</x-ui.button>
                <button
                    wire:click="toggleChat"
                    type="button"
                    data-ai-close
                    aria-label="Close FastCargo AI Copilot"
                    class="inline-flex min-h-[44px] min-w-[44px] shrink-0 items-center justify-center rounded-xl border border-border-subtle bg-surface-2/70 text-ink-secondary transition hover:border-border-strong hover:text-ink-primary focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow"
                >
                    <x-icon name="chevron-down" :size="18" />
                </button>
                </div>
            </header>

            <div class="flex flex-wrap gap-2 border-b border-border-subtle bg-surface-0/55 px-3.5 py-2.5">
                @foreach($quickPrompts as $key => $preset)
                    <button
                        type="button"
                        wire:click="runQuickPrompt('{{ $key }}')"
                        wire:loading.attr="disabled"
                        class="inline-flex min-h-[44px] items-center rounded-lg border border-cyan-glow/35 bg-cyan-glow/10 px-3 py-1.5 text-xs font-medium text-[#7DD3FC] transition hover:bg-cyan-glow/20 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow disabled:opacity-60"
                    >
                        {{ $preset['label'] }}
                    </button>
                @endforeach
            </div>

            <div
                id="aiMessageContainer"
                role="log"
                aria-live="polite"
                aria-label="AI Copilot conversation"
                class="flex-1 min-h-[220px] max-h-[340px] space-y-3 overflow-y-auto bg-surface-0/55 p-3.5"
            >
                @foreach($messages as $msg)
                    @if($msg['role'] === 'assistant')
                        <div class="flex items-start gap-2.5 min-w-0">
                            <span class="mt-0.5 inline-flex h-7 w-7 shrink-0 items-center justify-center rounded-lg border border-cyan-glow/35 bg-cyan-glow/12 text-cyan-glow">
                                <x-icon name="radar" :size="14" />
                            </span>
                            <div class="min-w-0 max-w-[82%] rounded-2xl rounded-tl-sm border border-border-hairline bg-surface-1 px-3.5 py-2.5 text-sm text-ink-primary">
                                @php
                                    $safeChatHtml = e($msg['content']);
                                    $safeChatHtml = preg_replace('/\*\*(.+?)\*\*/s', '<strong>$1</strong>', $safeChatHtml) ?? $safeChatHtml;
                                    $safeChatHtml = preg_replace('/`([^`]+)`/', '<code class="rounded bg-surface-2 px-1 py-0.5 font-mono text-xs text-cyan-glow">$1</code>', $safeChatHtml) ?? $safeChatHtml;
                                @endphp
                                <div class="break-words leading-relaxed">{!! nl2br($safeChatHtml) !!}</div>
                                <div class="mt-1 text-right font-mono text-[10px] tabular-nums text-ink-muted">{{ $msg['time'] }}</div>
                            </div>
                        </div>
                    @else
                        <div class="flex justify-end min-w-0">
                            <div class="min-w-0 max-w-[82%] rounded-2xl rounded-tr-sm border border-cyan-glow/50 bg-cyan-deep/35 px-3.5 py-2.5 text-sm text-ink-primary">
                                <div class="break-words leading-relaxed">{{ $msg['content'] }}</div>
                                <div class="mt-1 text-right font-mono text-[10px] tabular-nums text-[#E0F2FE]">{{ $msg['time'] }}</div>
                            </div>
                        </div>
                    @endif
                @endforeach

                <div wire:loading.flex wire:target="sendMessage,runQuickPrompt" class="items-center gap-2.5 rounded-xl border border-cyan-glow/35 bg-surface-1 px-3 py-2 text-xs text-[#7DD3FC]">
                    <span class="inline-flex items-end gap-0.5 h-3.5 shrink-0" aria-hidden="true">
                        <span class="w-0.5 h-2 bg-cyan-glow animate-pulse"></span>
                        <span class="w-0.5 h-3.5 bg-cyan-glow animate-pulse [animation-delay:120ms]"></span>
                        <span class="w-0.5 h-2.5 bg-cyan-glow animate-pulse [animation-delay:240ms]"></span>
                        <span class="w-0.5 h-3 bg-emerald-glow animate-pulse [animation-delay:360ms]"></span>
                    </span>
                    <span class="font-mono text-[11px] tracking-wider uppercase">SYS // PROCESSING TELEMETRY...</span>
                </div>
            </div>

            <footer class="border-t border-border-subtle bg-surface-0/75 px-3.5 py-2.5">
                <form wire:submit.prevent="sendMessage" class="flex items-center gap-2 min-w-0">
                    <input
                        id="aiChatInput"
                        name="userMessage"
                        type="text"
                        wire:model.defer="userMessage"
                        class="fc-input min-h-[44px] min-w-0 flex-1"
                        placeholder="Ask anything about your operations..."
                        aria-label="Ask anything about your operations"
                        autocomplete="off"
                        required
                    >
                    <button
                        type="submit"
                        wire:loading.attr="disabled"
                        aria-label="Send message"
                        class="fc-btn fc-btn-primary inline-flex min-h-[44px] min-w-[44px] shrink-0 items-center justify-center focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow disabled:opacity-60"
                    >
                        <x-icon name="send" :size="17" />
                    </button>
                </form>
            </footer>
        </section>
    @endif

    <script>
        (() => {
            const focusEl = (el) => (el && typeof el.focus === 'function' ? (el.focus({ preventScroll: true }), true) : false);
            if (!window.__fcAiChatState) {
                const state = window.__fcAiChatState = { returnFocus: false, focusDialog: false };
                document.addEventListener('click', (ev) => {
                    const t = ev.target instanceof Element ? ev.target : null;
                    if (t?.closest('[data-ai-launcher]')) state.focusDialog = true;
                    else if (t?.closest('[data-ai-close]')) state.returnFocus = true;
                });
                document.addEventListener('keydown', (ev) => {
                    const dialog = ev.key === 'Escape' ? document.getElementById('aiDialog') : null;
                    if (!dialog || (document.querySelector('.modal.show') && !(ev.target instanceof Node && dialog.contains(ev.target)))) return;
                    ev.preventDefault();
                    state.returnFocus = true;
                    const closeBtn = dialog.querySelector('[data-ai-close]');
                    if (closeBtn) closeBtn.click();
                    else window.Livewire?.find(dialog.closest('[wire\\:id]')?.getAttribute('wire:id'))?.toggleChat();
                    requestAnimationFrame(() => { if (state.returnFocus && focusEl(document.querySelector('[data-ai-launcher]'))) state.returnFocus = false; });
                });
                document.addEventListener('livewire:init', () => {
                    Livewire.on('ai-chat-updated', () => setTimeout(() => {
                        const el = document.getElementById('aiMessageContainer');
                        if (el) el.scrollTop = el.scrollHeight;
                    }, 50));
                });
            }
            const root = document.getElementById('aiChatRoot');
            if (root && !root.dataset.fcObserved && typeof MutationObserver !== 'undefined') {
                root.dataset.fcObserved = '1';
                const state = window.__fcAiChatState;
                new MutationObserver(() => {
                    if (state.returnFocus && focusEl(root.querySelector('[data-ai-launcher]'))) state.returnFocus = false;
                    if (state.focusDialog && focusEl(root.querySelector('#aiChatInput') || root.querySelector('#aiDialog'))) state.focusDialog = false;
                }).observe(root, { childList: true, subtree: true });
            }
        })();
    </script>
</div>
