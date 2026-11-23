@php
    $currentMailAi = old('mail_ai_provider', $mailAiProvider ?? 'default');
    $knownMailValues = ['disabled', 'default', 'rest_llm', 'gemini', 'custom'];
    foreach ($aiModelsRegistry['native_rest_llm'] ?? $aiModelsRegistry['google_gemini_api'] ?? [] as $gm) {
        $knownMailValues[] = 'native_rest_llm::' . $gm['model'];
    }
    foreach ($aiModelsRegistry['openai_compatible'] ?? [] as $cm) {
        $knownMailValues[] = 'openai_compatible::' . $cm['model'];
    }
    $smtpBadgeClass = $mailConfig['is_password_configured'] ? 'fc-badge fc-badge-emerald' : 'fc-badge fc-badge-crimson';
    $smtpBadgeHtml = $mailConfig['is_password_configured']
        ? '<i class="fas fa-check-circle" aria-hidden="true"></i> Credentials Configured'
        : '<i class="fas fa-exclamation-triangle" aria-hidden="true"></i> Credentials Not Set';
@endphp

<x-ui.card title="Mail Delivery" subtitle="Outbound SMTP relay, system log driver, and AI email integration" icon="send" padding="p-5">
    <x-slot:actions>
        <div class="flex flex-wrap items-center gap-1.5">
            <span id="badge-mail-driver" class="fc-badge fc-badge-slate">Driver: {{ strtoupper($mailConfig['mail_mailer']) }}</span>
            @if ($mailConfig['mail_mailer'] === 'log')
                <span id="badge-mail-status" class="fc-badge fc-badge-cyan" data-smtp-class="{{ $smtpBadgeClass }}" data-smtp-html="{{ $smtpBadgeHtml }}">
                    <i class="fas fa-file-alt" aria-hidden="true"></i> System Log Active
                </span>
            @else
                <span id="badge-mail-status" class="{{ $smtpBadgeClass }}" data-smtp-class="{{ $smtpBadgeClass }}" data-smtp-html="{{ $smtpBadgeHtml }}">
                    {!! $smtpBadgeHtml !!}
                </span>
            @endif
        </div>
    </x-slot:actions>

    <form method="POST" action="{{ route('admin.settings.update', [], false) }}" class="space-y-4 min-w-0">
        @csrf
        @method('PUT')

        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 min-w-0">
            <div class="min-w-0">
                <label class="fc-label" for="mail_mailer">
                    <i class="fas fa-paper-plane mr-1 text-cyan-glow" aria-hidden="true"></i> Mail Delivery
                </label>
                <select id="mail_mailer" name="mail_mailer" class="fc-select min-h-[44px]">
                    <option value="smtp" {{ old('mail_mailer', $mailConfig['mail_mailer']) === 'smtp' ? 'selected' : '' }}>SMTP</option>
                    <option value="log" {{ old('mail_mailer', $mailConfig['mail_mailer']) === 'log' ? 'selected' : '' }}>System Log</option>
                </select>
            </div>
            <div class="min-w-0">
                <label class="fc-label" for="mail_ai_provider">
                    <i class="fas fa-robot mr-1 text-cyan-glow" aria-hidden="true"></i> AI Integration
                </label>
                <select id="mail_ai_provider" name="mail_ai_provider" class="fc-select min-h-[44px]">
                    <option value="disabled" {{ $currentMailAi === 'disabled' ? 'selected' : '' }}>Disabled</option>
                    <option value="default" {{ $currentMailAi === 'default' ? 'selected' : '' }}>Auto (Active: {{ $aiConfig['active_label'] }})</option>
                    @foreach ($aiModelsRegistry['native_rest_llm'] ?? $aiModelsRegistry['google_gemini_api'] ?? [] as $m)
                        <option value="native_rest_llm::{{ $m['model'] }}" {{ $currentMailAi === 'native_rest_llm::' . $m['model'] ? 'selected' : '' }}>
                            [Primary REST LLM] {{ $m['model'] }}
                        </option>
                    @endforeach
                    @foreach ($aiModelsRegistry['openai_compatible'] ?? [] as $m)
                        <option value="openai_compatible::{{ $m['model'] }}" {{ $currentMailAi === 'openai_compatible::' . $m['model'] ? 'selected' : '' }}>
                            [OpenAI Compatible] {{ $m['model'] }}
                        </option>
                    @endforeach
                    @if (in_array($currentMailAi, ['rest_llm', 'gemini', 'custom'], true))
                        <option value="{{ $currentMailAi }}" selected>
                            [Legacy] {{ in_array($currentMailAi, ['rest_llm', 'gemini'], true) ? 'Primary REST LLM' : $aiConfig['custom_ai_provider_name'] ?? 'Custom AI' }}
                        </option>
                    @endif
                    @if (!in_array($currentMailAi, $knownMailValues, true) && !empty($currentMailAi))
                        <option value="{{ $currentMailAi }}" selected>[Unlisted] {{ $currentMailAi }}</option>
                    @endif
                </select>
            </div>
        </div>

        <div id="smtpServerGroup" class="fc-surface-elevated p-3.5 space-y-3 min-w-0 {{ $mailConfig['mail_mailer'] === 'log' ? 'd-none' : '' }}">
            <div class="flex flex-wrap items-center justify-between gap-2 pb-2 border-b border-border-subtle">
                <span class="text-[11px] font-semibold uppercase tracking-wider text-ink-primary">
                    <i class="fas fa-server mr-1 text-cyan-glow" aria-hidden="true"></i> 1. Server Connection
                </span>
                <button
                    type="button"
                    class="fc-btn fc-btn-ghost min-h-[44px] sm:min-h-[34px] text-xs text-cyan-glow border-cyan-glow/35 hover:border-cyan-glow"
                    id="btn-apply-mail-defaults"
                    data-host="{{ (string) config('mail.mailers.smtp.host', '') }}"
                    data-port="{{ (string) config('mail.mailers.smtp.port', '587') }}"
                    data-encryption="{{ (string) config('mail.mailers.smtp.encryption', 'tls') }}"
                    data-username="{{ (string) config('mail.mailers.smtp.username', '') }}"
                    data-from-address="{{ (string) config('mail.from.address', 'noreply@example.com') }}"
                    data-from-name="{{ (string) config('mail.from.name', config('app.name', 'FastCargo')) }}"
                >
                    <i class="fas fa-magic" aria-hidden="true"></i>
                    <span>Apply Config Defaults</span>
                </button>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-12 gap-2.5 min-w-0">
                <div class="sm:col-span-6 min-w-0">
                    <label class="fc-label" for="mail_host">SMTP Host</label>
                    <input id="mail_host" type="text" name="mail_host" value="{{ old('mail_host', $mailConfig['mail_host']) }}" class="fc-input min-h-[44px] font-mono text-xs" placeholder="smtp.example.com">
                </div>
                <div class="sm:col-span-3 min-w-0">
                    <label class="fc-label" for="mail_port">Port</label>
                    <input id="mail_port" type="number" name="mail_port" value="{{ old('mail_port', $mailConfig['mail_port']) }}" class="fc-input min-h-[44px] font-mono tabular-nums text-xs" placeholder="587">
                </div>
                <div class="sm:col-span-3 min-w-0">
                    <label class="fc-label" for="mail_encryption">Encryption</label>
                    <select id="mail_encryption" name="mail_encryption" class="fc-select min-h-[44px] text-xs">
                        <option value="tls" {{ $mailConfig['mail_encryption'] === 'tls' ? 'selected' : '' }}>TLS (587)</option>
                        <option value="ssl" {{ $mailConfig['mail_encryption'] === 'ssl' ? 'selected' : '' }}>SSL (465)</option>
                        <option value="none" {{ $mailConfig['mail_encryption'] === 'none' ? 'selected' : '' }}>None</option>
                    </select>
                </div>
            </div>
        </div>

        <div class="fc-surface-elevated p-3.5 space-y-3 min-w-0">
            <div class="pb-2 border-b border-border-subtle">
                <span class="text-[11px] font-semibold uppercase tracking-wider text-ink-primary">
                    <i class="fas fa-shield-alt mr-1 text-cyan-glow" aria-hidden="true"></i> Sender Identity
                </span>
            </div>

            <div id="smtpCredentialsRow" class="grid grid-cols-1 sm:grid-cols-2 gap-2.5 min-w-0 {{ $mailConfig['mail_mailer'] === 'log' ? 'd-none' : '' }}">
                <div class="min-w-0">
                    <label class="fc-label" for="mail_username">SMTP Username</label>
                    <input id="mail_username" type="text" name="mail_username" value="{{ old('mail_username', $mailConfig['mail_username']) }}" class="fc-input min-h-[44px] font-mono text-xs" placeholder="smtp-user">
                </div>
                <div class="min-w-0">
                    <label class="fc-label" for="mail_password">SMTP Password / API Token</label>
                    <input id="mail_password" type="password" name="mail_password" value="{{ old('mail_password', $mailConfig['mail_password'] ?? '') }}" class="fc-input min-h-[44px] font-mono text-xs" autocomplete="new-password" placeholder="Enter SMTP password or token">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5 min-w-0">
                <div class="min-w-0">
                    <label class="fc-label" for="mail_from_address">From Address</label>
                    <input id="mail_from_address" type="email" name="mail_from_address" value="{{ old('mail_from_address', $mailConfig['mail_from_address']) }}" class="fc-input min-h-[44px] font-mono text-xs" placeholder="noreply@example.com">
                </div>
                <div class="min-w-0">
                    <label class="fc-label" for="mail_from_name">From Sender Name</label>
                    <input id="mail_from_name" type="text" name="mail_from_name" value="{{ old('mail_from_name', $mailConfig['mail_from_name']) }}" class="fc-input min-h-[44px] text-xs" placeholder="FastCargo">
                </div>
            </div>
        </div>

        <div class="pt-1">
            <button type="submit" class="fc-btn min-h-[44px] px-5 bg-[#047857] hover:bg-[#065F46] text-white border border-emerald-glow/40">
                <i class="fas fa-save" aria-hidden="true"></i>
                <span>Save Settings</span>
            </button>
        </div>
    </form>
</x-ui.card>
