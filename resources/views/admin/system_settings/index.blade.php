@extends('layouts.dashboard')

@section('title', 'Platform Settings & System Integrations')

@section('content')
    <div class="space-y-5 min-w-0">
        <x-layout.page-header
            title="Platform Settings &amp; System Integrations"
            subtitle="Manage AI / LLM Engines, WhatsApp Gateway pairing, Direct QRIS Gateway, and SMTP Mail Delivery."
            badge="System Config"
            badgeTone="cyan"
        >
            @php($operatorDomain = (string) config('app.domains.operator'))
            @if($operatorDomain !== '' && !preg_match('/(^|\.)(local|localhost|test)$/i', rtrim($operatorDomain, '.')))
            <x-slot:actions>
                <span class="fc-badge fc-badge-slate px-3 py-1.5 text-xs">
                    <x-icon name="globe" :size="14" class="text-cyan-glow" />
                    <span>Operator:</span>
                    <strong class="font-mono text-ink-primary">{{ $operatorDomain }}</strong>
                </span>
            </x-slot:actions>
            @endif
        </x-layout.page-header>

        @if ($errors->any())
            <x-ui.alert type="danger" title="Validation failed">
                {{ $errors->first() }}
            </x-ui.alert>
        @endif

        <div class="grid grid-cols-1 xl:grid-cols-2 gap-5 items-start min-w-0">
            @include('admin.system_settings.partials.llm-card')
            @include('admin.system_settings.partials.ai-quota')
            @include('admin.system_settings.partials.whatsapp-card')
            @include('admin.system_settings.partials.payment-card')
            @include('admin.system_settings.partials.mail-card')
        </div>

        <div class="max-w-xl">
            <x-ui.notification-preferences-card role="admin" :user="auth('admin')->user()" />
        </div>
    </div>

    @include('admin.system_settings.partials.modals')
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
            mailPreset: {
                host: @json((string) config('mail.mailers.smtp.host', '')),
                port: @json((string) config('mail.mailers.smtp.port', '587')),
                encryption: @json((string) config('mail.mailers.smtp.encryption', 'tls')),
                username: @json((string) config('mail.mailers.smtp.username', '')),
                fromAddress: @json((string) config('mail.from.address', 'noreply@example.com')),
                fromName: @json((string) config('mail.from.name', config('app.name', 'FastCargo'))),
            },
        };
    </script>
    <script src="/assets/dashboard/js/jsQR.js"></script>
    <script src="/assets/dashboard/js/qris-decoder.js"></script>
    <script src="/assets/dashboard/js/admin-settings.js"></script>
@endpush
