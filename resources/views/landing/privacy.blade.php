@extends('layouts.landing')

@section('title', __('Privacy Policy'))

@section('content')
    <div class="mx-auto max-w-3xl px-4 py-16">
        <x-ui.card :title="__('Privacy Policy')" :telemetry-code="null">
            <div class="space-y-5 text-sm leading-relaxed text-ink-secondary">
                <p>{{ __('FastCargo uses your contact and address details to manage your account, route shipments, provide delivery updates, and respond to support requests. Payment references, invoices, and escrow entries support billing, dispute resolution, and financial records.') }}</p>
                <p>{{ __('FastCargo shares shipment details with the hubs and operators responsible for transport and uses email and WhatsApp to send service updates. Your account settings control optional notification channels.') }}</p>
                <h2 class="text-base font-semibold text-ink-primary">{{ __('Access, correction, and account closure') }}</h2>
                <p>{{ __('Your account profile lets you update your details and export a copy of your account data in JSON. You can request account closure from the same page after resolving open shipments and unpaid invoices. FastCargo anonymizes account contact data and retains transaction records needed for accounting and dispute resolution.') }}</p>
                <p>{{ __('For privacy requests that require support, contact FastCargo from the Help Center. Additional rights and obligations are set out in Indonesia’s Personal Data Protection Law.') }} <a class="text-cyan-glow underline" href="https://jdih.komdigi.go.id/produk_hukum/view/id/832/t/undangundang%2Bnomor%2B27%2Btahun%2B2022">UU No. 27 Tahun 2022</a></p>
            </div>
        </x-ui.card>
    </div>
@endsection
