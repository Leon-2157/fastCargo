@extends('layouts.dashboard')

@section('title', __('Platform Settings & System Integrations'))

@section('content')
    @php
        $operatorDomain = (string) config('app.domains.operator');
        $showOperatorDomain = $operatorDomain !== '' && !preg_match('/(^|\.)(local|localhost|test)$/i', rtrim($operatorDomain, '.'));

        $errorKeys = $errors->keys();
        $serverTab = null;

        foreach ($errorKeys as $errorKey) {
            if (str_starts_with($errorKey, 'payg_')) {
                $serverTab = 'payment';
                break;
            }
            if (str_starts_with($errorKey, 'mail_')) {
                $serverTab = 'mail';
                break;
            }
            if (str_starts_with($errorKey, 'wa_')) {
                $serverTab = 'whatsapp';
                break;
            }
            if (
                str_starts_with($errorKey, 'ai_') ||
                str_contains($errorKey, 'llm') ||
                str_starts_with($errorKey, 'custom_ai_') ||
                str_starts_with($errorKey, 'rest_llm_') ||
                str_starts_with($errorKey, 'gemini_')
            ) {
                $serverTab = 'ai';
                break;
            }
        }

        if ($serverTab === null) {
            if ($errors->has('queue') || session()->has('health_action') || request()->has('health_page')) {
                $serverTab = 'health';
            } elseif (session()->has('wa_success') || session()->has('wa_error')) {
                $serverTab = 'whatsapp';
            } elseif (session()->has('payg_success') || session()->has('payg_error')) {
                $serverTab = 'payment';
            } elseif (session()->has('mail_success') || session()->has('mail_error')) {
                $serverTab = 'mail';
            } elseif (in_array(request('tab'), ['ai', 'whatsapp', 'payment', 'mail', 'health'], true)) {
                $serverTab = (string) request('tab');
            }
        }

        $hasServerTabOverride = $serverTab !== null;
        $initialTab = $serverTab ?? 'ai';

        $tabs = [
            'ai' => __('AI & Quota'),
            'whatsapp' => __('WhatsApp Gateway'),
            'payment' => __('QRIS Payment'),
            'mail' => __('Email & SMTP'),
            'health' => __('System Health'),
        ];
    @endphp

    <div class="space-y-4 min-w-0">
        <div class="adm-panel p-2 flex flex-wrap items-center justify-between gap-2 min-w-0">
            <div class="flex flex-wrap items-center gap-1.5 min-w-0" role="tablist" aria-label="{{ __('System Integration Tabs') }}">
                @foreach ($tabs as $tabKey => $tabLabel)
                    @php $isActiveTab = $initialTab === $tabKey; @endphp
                    <button
                        type="button"
                        id="settings-tab-btn-{{ $tabKey }}"
                        role="tab"
                        data-settings-tab="{{ $tabKey }}"
                        aria-controls="settings-tab-{{ $tabKey }}"
                        aria-selected="{{ $isActiveTab ? 'true' : 'false' }}"
                        tabindex="{{ $isActiveTab ? '0' : '-1' }}"
                        class="adm-tab-pill min-h-[44px] sm:min-h-[36px] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-cyan-glow {{ $isActiveTab ? 'is-active' : '' }}"
                    >
                        <span>{{ $tabLabel }}</span>
                    </button>
                @endforeach
            </div>

            @if ($showOperatorDomain)
                <span class="fc-badge fc-badge-slate px-3 py-1.5 text-xs shrink-0">
                    <x-icon name="globe" :size="14" class="text-cyan-glow" />
                    <span>{{ __('Operator:') }}</span>
                    <strong class="font-mono text-ink-primary">{{ $operatorDomain }}</strong>
                </span>
            @endif
        </div>

        @if ($errors->any())
            <x-ui.alert type="danger" :title="__('Validation failed')">
                {{ $errors->first() }}
            </x-ui.alert>
        @endif

        <div
            id="settings-tab-ai"
            role="tabpanel"
            aria-labelledby="settings-tab-btn-ai"
            data-settings-panel="ai"
            class="grid grid-cols-1 xl:grid-cols-12 gap-4 items-start min-w-0{{ $initialTab !== 'ai' ? ' hidden' : '' }}"
        >
            <div class="xl:col-span-7 min-w-0">
                @if (\App\Modules\Shared\Services\SettingsMode::locked())
                    <x-ui.card :heading-level="2" :title="__('AI provider status')" padding="p-5">
                        <p>{{ __('Active engine') }} · {{ $aiConfig['active_label'] }}</p>
                        <form method="POST" action="{{ route('admin.settings.ai.test', [], false) }}" class="mt-3 flex flex-wrap gap-2">
                            @csrf
                            <x-ui.button type="submit" name="provider" value="rest_llm">
                                {{ __('Check Gemini') }} · {{ $aiConfig['gemini_key_configured'] ? __('Configured') : __('Not Set') }}
                            </x-ui.button>
                            <x-ui.button type="submit" name="provider" value="custom">
                                {{ __('Check OpenAI-compatible') }} · {{ $aiConfig['custom_ai_key_configured'] ? __('Configured') : __('Not Set') }}
                            </x-ui.button>
                        </form>
                    </x-ui.card>
                @else
                    @include('admin.system_settings.partials.llm-card')
                @endif
            </div>
            <div class="xl:col-span-5 min-w-0">
                @include('admin.system_settings.partials.ai-quota')
            </div>
        </div>

        <div
            id="settings-tab-whatsapp"
            role="tabpanel"
            aria-labelledby="settings-tab-btn-whatsapp"
            data-settings-panel="whatsapp"
            class="min-w-0{{ $initialTab !== 'whatsapp' ? ' hidden' : '' }}"
        >
            @include('admin.system_settings.partials.whatsapp-card')
        </div>

        <div
            id="settings-tab-payment"
            role="tabpanel"
            aria-labelledby="settings-tab-btn-payment"
            data-settings-panel="payment"
            class="min-w-0{{ $initialTab !== 'payment' ? ' hidden' : '' }}"
        >
            @if (\App\Modules\Shared\Services\SettingsMode::locked())
                <x-ui.card :heading-level="2" :title="__('Payment gateway status')" padding="p-5">
                    <dl class="space-y-2">
                        <div><dt>{{ __('Gateway process') }}</dt><dd>{{ ($paygConfig['status']['reachable'] ?? false) ? __('Reachable') : __('Unavailable') }}</dd></div>
                        <div><dt>{{ __('Merchant QRIS') }}</dt><dd>{{ $paygConfig['is_merchant_configured'] ? __('Configured') : __('Not Set') }}</dd></div>
                        <div><dt>{{ __('PayG HMAC Secret') }}</dt><dd>{{ $paygConfig['is_secret_configured'] ? __('Configured') : __('Not Set') }}</dd></div>
                    </dl>
                </x-ui.card>
            @else
                @include('admin.system_settings.partials.payment-card')
            @endif
        </div>

        <div
            id="settings-tab-mail"
            role="tabpanel"
            aria-labelledby="settings-tab-btn-mail"
            data-settings-panel="mail"
            class="min-w-0{{ $initialTab !== 'mail' ? ' hidden' : '' }}"
        >
            @include('admin.system_settings.partials.mail-card')
        </div>

        <div
            id="settings-tab-health"
            role="tabpanel"
            aria-labelledby="settings-tab-btn-health"
            data-settings-panel="health"
            class="min-w-0{{ $initialTab !== 'health' ? ' hidden' : '' }}"
        >
            @include('admin.system_settings.partials.health-tab')
        </div>
    </div>

    @unless(\App\Modules\Shared\Services\SettingsMode::locked())
        @include('admin.system_settings.partials.modals')
    @endunless
@endsection

@push('scripts')
    <script>
        window.FastCargoAdminSettingsConfig = {
            csrfToken: @json(csrf_token()),
            updateUrl: @json(route('admin.settings.update', [], false)),
            aiTestUrl: @json(route('admin.settings.ai.test', [], false)),
            aiModelsAddUrl: @json(route('admin.settings.ai.models.add', [], false)),
            aiModelsDeleteUrl: @json(route('admin.settings.ai.models.delete', [], false)),
            wagStatusUrl: @json(route('admin.wa.status', [], false)),
            qrPreviewUrl: @json(route('admin.settings.payment.qr-preview', [], false)),
            revealSecretUrl: @json(route('admin.settings.payment.reveal-secret', [], false)),
            webhookTestUrl: @json(route('admin.settings.payment.webhook-test', [], false)),
            @unless(\App\Modules\Shared\Services\SettingsMode::locked())
            mailPreset: {
                host: @json((string) config('mail.mailers.smtp.host', '')),
                port: @json((string) config('mail.mailers.smtp.port', '587')),
                encryption: @json((string) config('mail.mailers.smtp.encryption', 'tls')),
                username: @json((string) config('mail.mailers.smtp.username', '')),
                fromAddress: @json((string) config('mail.from.address', 'noreply@example.com')),
                fromName: @json((string) config('mail.from.name', config('app.name', 'FastCargo'))),
            },
            @endunless
        };
    </script>
    <script>
        (function () {
            const STORAGE_KEY = 'fc_admin_settings_tab';
            const validTabs = ['ai', 'whatsapp', 'payment', 'mail', 'health'];
            const serverTab = @json($initialTab);
            const hasServerOverride = @json($hasServerTabOverride);
            const tabButtons = Array.from(document.querySelectorAll('[data-settings-tab]'));
            const tabPanels = Array.from(document.querySelectorAll('[data-settings-panel]'));

            if (!tabButtons.length || !tabPanels.length) {
                return;
            }

            const activateTab = (tabKey, persist = true) => {
                const resolved = validTabs.includes(tabKey) ? tabKey : 'ai';

                tabButtons.forEach((btn) => {
                    const isActive = btn.dataset.settingsTab === resolved;
                    btn.classList.toggle('is-active', isActive);
                    btn.setAttribute('aria-selected', isActive ? 'true' : 'false');
                    btn.setAttribute('tabindex', isActive ? '0' : '-1');
                });

                tabPanels.forEach((panel) => {
                    const isActive = panel.dataset.settingsPanel === resolved;
                    panel.classList.toggle('hidden', !isActive);
                });

                if (resolved === 'health') {
                    window.dispatchEvent(new CustomEvent('fastcargo:health-tab-shown'));
                }
                window.dispatchEvent(new CustomEvent('fastcargo:settings-tab-changed', { detail: { tab: resolved } }));

                if (persist) {
                    const url = new URL(window.location.href);
                    url.searchParams.set('tab', resolved);
                    history.replaceState(null, '', url);
                    try {
                        window.sessionStorage.setItem(STORAGE_KEY, resolved);
                    } catch {}
                }
            };

            let initial = serverTab;
            if (hasServerOverride) {
                try {
                    window.sessionStorage.setItem(STORAGE_KEY, serverTab);
                } catch {}
            } else {
                try {
                    const stored = window.sessionStorage.getItem(STORAGE_KEY);
                    if (stored && validTabs.includes(stored)) {
                        initial = stored;
                    }
                } catch {}
            }

            activateTab(initial, false);

            tabButtons.forEach((btn, idx) => {
                btn.addEventListener('click', () => {
                    activateTab(btn.dataset.settingsTab, true);
                });

                btn.addEventListener('keydown', (e) => {
                    let nextIdx = null;
                    if (e.key === 'ArrowRight') nextIdx = (idx + 1) % tabButtons.length;
                    else if (e.key === 'ArrowLeft') nextIdx = (idx - 1 + tabButtons.length) % tabButtons.length;
                    else if (e.key === 'Home') nextIdx = 0;
                    else if (e.key === 'End') nextIdx = tabButtons.length - 1;

                    if (nextIdx !== null) {
                        e.preventDefault();
                        const target = tabButtons[nextIdx];
                        activateTab(target.dataset.settingsTab, true);
                        target.focus();
                    }
                });
            });
        })();
    </script>
    <script src="/assets/dashboard/js/jsQR.js"></script>
@endpush
