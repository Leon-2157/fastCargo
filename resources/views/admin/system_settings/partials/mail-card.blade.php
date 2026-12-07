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
        ? '<i class="fas fa-check-circle" aria-hidden="true"></i> ' . e(__('Credentials Configured'))
        : '<i class="fas fa-exclamation-triangle" aria-hidden="true"></i> ' . e(__('Credentials Not Set'));
@endphp

<x-ui.card :heading-level="2" :title="__('Mail Delivery')" :subtitle="__('Outbound SMTP relay, system log driver, and AI email integration')" icon="send" padding="p-5">
    <x-slot:actions>
        <div class="flex flex-wrap items-center gap-1.5">
            <span id="badge-mail-driver" class="fc-badge fc-badge-slate">{{ __('Driver: :driver', ['driver' => strtoupper($mailConfig['mail_mailer'])]) }}</span>
            @if ($mailConfig['mail_mailer'] === 'log')
                <span id="badge-mail-status" class="fc-badge fc-badge-cyan" data-smtp-class="{{ $smtpBadgeClass }}" data-smtp-html="{{ $smtpBadgeHtml }}">
                    <i class="fas fa-file-alt" aria-hidden="true"></i> {{ __('System Log Active') }}
                </span>
            @elseif ($mailConfig['mail_mailer'] === 'resend')
                <span id="badge-mail-status" class="fc-badge fc-badge-slate" data-smtp-class="{{ $smtpBadgeClass }}" data-smtp-html="{{ $smtpBadgeHtml }}">
                    {{ $mailConfig['is_resend_configured'] ? __('Resend key configured') : __('Resend key missing') }}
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

        @unless(\App\Modules\Shared\Services\SettingsMode::locked())
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 min-w-0">
            <div class="min-w-0">
                <label class="fc-label" for="mail_mailer">
                    <i class="fas fa-paper-plane mr-1 text-cyan-glow" aria-hidden="true"></i> {{ __('Mail Delivery') }}
                </label>
                <select id="mail_mailer" data-resend-status="{{ $mailConfig['is_resend_configured'] ? __('Resend key configured') : __('Resend key missing') }}" name="mail_mailer" class="fc-select min-h-[44px]">
                    <option value="smtp" {{ old('mail_mailer', $mailConfig['mail_mailer']) === 'smtp' ? 'selected' : '' }}>{{ __('SMTP') }}</option>
                    <option value="log" {{ old('mail_mailer', $mailConfig['mail_mailer']) === 'log' ? 'selected' : '' }}>{{ __('System Log') }}</option>
                    <option value="resend" @selected(old('mail_mailer', $mailConfig['mail_mailer']) === 'resend')>{{ __('Resend') }}</option>
                </select>
            </div>
            <div class="min-w-0">
                <label class="fc-label" for="mail_ai_provider">
                    <i class="fas fa-robot mr-1 text-cyan-glow" aria-hidden="true"></i> {{ __('AI Integration') }}
                </label>
                <select id="mail_ai_provider" name="mail_ai_provider" class="fc-select min-h-[44px]">
                    <option value="disabled" {{ $currentMailAi === 'disabled' ? 'selected' : '' }}>{{ __('Disabled') }}</option>
                    <option value="default" {{ $currentMailAi === 'default' ? 'selected' : '' }}>{{ __('Auto (Active: :label)', ['label' => $aiConfig['active_label']]) }}</option>
                    @foreach ($aiModelsRegistry['native_rest_llm'] ?? $aiModelsRegistry['google_gemini_api'] ?? [] as $m)
                        <option value="native_rest_llm::{{ $m['model'] }}" {{ $currentMailAi === 'native_rest_llm::' . $m['model'] ? 'selected' : '' }}>
                            [{{ __('Primary REST LLM') }}] {{ $m['model'] }}
                        </option>
                    @endforeach
                    @foreach ($aiModelsRegistry['openai_compatible'] ?? [] as $m)
                        <option value="openai_compatible::{{ $m['model'] }}" {{ $currentMailAi === 'openai_compatible::' . $m['model'] ? 'selected' : '' }}>
                            [{{ __('OpenAI Compatible') }}] {{ $m['model'] }}
                        </option>
                    @endforeach
                    @if (in_array($currentMailAi, ['rest_llm', 'gemini', 'custom'], true))
                        <option value="{{ $currentMailAi }}" selected>
                            [{{ __('Legacy') }}] {{ in_array($currentMailAi, ['rest_llm', 'gemini'], true) ? __('Primary REST LLM') : ($aiConfig['custom_ai_provider_name'] ?? __('Custom AI')) }}
                        </option>
                    @endif
                    @if (!in_array($currentMailAi, $knownMailValues, true) && !empty($currentMailAi))
                        <option value="{{ $currentMailAi }}" selected>[{{ __('Unlisted') }}] {{ $currentMailAi }}</option>
                    @endif
                </select>
            </div>
        </div>

        <div id="smtpServerGroup" class="fc-surface-elevated p-3.5 space-y-3 min-w-0 {{ $mailConfig['mail_mailer'] === 'log' ? 'd-none' : '' }}">
            <div class="flex flex-wrap items-center justify-between gap-2 pb-2 border-b border-border-subtle">
                <span class="text-[11px] font-semibold uppercase tracking-wider text-ink-primary">
                    <i class="fas fa-server mr-1 text-cyan-glow" aria-hidden="true"></i> {{ __('1. Server Connection') }}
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
                    <span>{{ __('Apply Config Defaults') }}</span>
                </button>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-12 gap-2.5 min-w-0">
                <div class="sm:col-span-6 min-w-0">
                    <label class="fc-label" for="mail_host">{{ __('SMTP Host') }}</label>
                    <input id="mail_host" type="text" name="mail_host" value="{{ old('mail_host', $mailConfig['mail_host']) }}" class="fc-input min-h-[44px] font-mono text-xs" placeholder="smtp.example.com">
                </div>
                <div class="sm:col-span-3 min-w-0">
                    <label class="fc-label" for="mail_port">{{ __('Port') }}</label>
                    <input id="mail_port" type="number" name="mail_port" value="{{ old('mail_port', $mailConfig['mail_port']) }}" class="fc-input min-h-[44px] font-mono tabular-nums text-xs" placeholder="587">
                </div>
                <div class="sm:col-span-3 min-w-0">
                    <label class="fc-label" for="mail_encryption">{{ __('Encryption') }}</label>
                    @php $selectedMailEnc = old('mail_encryption', $mailConfig['mail_encryption']); @endphp
                    <select id="mail_encryption" name="mail_encryption" class="fc-select min-h-[44px] text-xs">
                        <option value="tls" {{ $selectedMailEnc === 'tls' ? 'selected' : '' }}>{{ __('TLS (587)') }}</option>
                        <option value="ssl" {{ $selectedMailEnc === 'ssl' ? 'selected' : '' }}>{{ __('SSL (465)') }}</option>
                        <option value="none" {{ $selectedMailEnc === 'none' ? 'selected' : '' }}>{{ __('None') }}</option>
                    </select>
                </div>
            </div>
        </div>

        <div class="fc-surface-elevated p-3.5 space-y-3 min-w-0">
            <div class="pb-2 border-b border-border-subtle">
                <span class="text-[11px] font-semibold uppercase tracking-wider text-ink-primary">
                    <i class="fas fa-shield-alt mr-1 text-cyan-glow" aria-hidden="true"></i> {{ __('Sender Identity') }}
                </span>
            </div>

            <div id="smtpCredentialsRow" class="grid grid-cols-1 sm:grid-cols-2 gap-2.5 min-w-0 {{ $mailConfig['mail_mailer'] === 'log' ? 'd-none' : '' }}">
                <div class="min-w-0">
                    <label class="fc-label" for="mail_username">{{ __('SMTP Username') }}</label>
                    <input id="mail_username" type="text" name="mail_username" value="{{ old('mail_username', $mailConfig['mail_username']) }}" class="fc-input min-h-[44px] font-mono text-xs" placeholder="smtp-user">
                </div>
                <div class="min-w-0">
                    <label class="fc-label" for="mail_password">{{ __('SMTP Password / API Token') }}</label>
                    <input id="mail_password" type="password" name="mail_password" value="{{ old('mail_password', $mailConfig['mail_password'] ?? '') }}" class="fc-input min-h-[44px] font-mono text-xs" autocomplete="new-password" placeholder="{{ __('Enter SMTP password or token') }}">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5 min-w-0">
                <div class="min-w-0">
                    <label class="fc-label" for="mail_from_address">{{ __('From Address') }}</label>
                    <input id="mail_from_address" type="email" name="mail_from_address" value="{{ old('mail_from_address', $mailConfig['mail_from_address']) }}" class="fc-input min-h-[44px] font-mono text-xs" placeholder="noreply@example.com">
                </div>
                <div class="min-w-0">
                    <label class="fc-label" for="mail_from_name">{{ __('From Sender Name') }}</label>
                    <input id="mail_from_name" type="text" name="mail_from_name" value="{{ old('mail_from_name', $mailConfig['mail_from_name']) }}" class="fc-input min-h-[44px] text-xs" placeholder="FastCargo">
                </div>
            </div>
        </div>

        <fieldset id="mail-resend-fields" class="fc-surface-elevated p-3.5 {{ old('mail_mailer', $mailConfig['mail_mailer']) === 'resend' ? '' : 'd-none' }}">
            <legend class="px-1 text-sm font-semibold">{{ __('Resend') }}</legend>
            <x-ui.input name="mail_resend_key" type="password" :label="__('Resend API key')"
                :value="$mailConfig['mail_resend_key']" autocomplete="new-password" :error="$errors->first('mail_resend_key')" />
        </fieldset>
        @endunless
        <fieldset class="fc-surface-elevated grid gap-3 p-3.5">
            <legend class="px-1 text-sm font-semibold">{{ __('Escrow fee distribution') }}</legend>
            <p class="text-xs text-ink-secondary">{{ __('The three percentages must total 100%.') }}</p>
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                @foreach (['platform_fee_percent' => __('Platform fee (%)'), 'operator_pool_percent' => __('Operator pool (%)'), 'port_dues_percent' => __('Port dues (%)')] as $key => $label)
                    <x-ui.input :name="$key" type="number" min="0" max="100" step="0.01" required
                        :label="$label" :value="old($key, $feePercentages[$key])" :error="$errors->first($key)" />
                @endforeach
            </div>
        </fieldset>
        <fieldset class="fc-surface-elevated grid gap-3 p-3.5">
            <legend class="px-1 text-sm font-semibold">{{ __('Escrow release milestones') }}</legend>
            <p class="text-xs text-ink-secondary">{{ __('The three percentages must total 100%.') }}</p>
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                @foreach (['escrow_milestone_1_percent' => __('Hub receipt (%)'), 'escrow_milestone_2_percent' => __('Linehaul departure (%)'), 'escrow_milestone_3_percent' => __('Delivery confirmation (%)')] as $key => $label)
                    <x-ui.input :name="$key" type="number" min="0" max="100" step="0.01" required
                        :label="$label" :value="old($key, $milestonePercentages[$key])" :error="$errors->first($key)" />
                @endforeach
            </div>
        </fieldset>
        <x-ui.input name="operator_vpn_whitelist" type="textarea" rows="3" :label="__('Operator VPN allowlist')"
            :value="old('operator_vpn_whitelist', $settings->get('operator_vpn_whitelist')?->value ?? '[]')"
            :hint="__('Enter a JSON array of valid IP addresses or CIDR ranges.')"
            :error="$errors->first('operator_vpn_whitelist')" />

        <div class="pt-1">
            <button type="submit" class="fc-btn min-h-[44px] px-5 bg-[#047857] hover:bg-[#065F46] text-white border border-emerald-glow/40">
                <i class="fas fa-save" aria-hidden="true"></i>
                <span>{{ __('Save Settings') }}</span>
            </button>
        </div>
    </form>
</x-ui.card>
